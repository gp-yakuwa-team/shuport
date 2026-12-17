<?php

namespace App\Support;

use App\Jobs\SuggestTodayPrioritiesJob;
use App\Models\AiUsageLog;
use App\Models\Event;
use App\Models\Task;
use App\Models\UserProfile;
use App\Support\Ai\AiGateway;
use App\Support\Ai\AiServiceException;
use App\Support\Ai\PiiLeakBlockedException;
use App\Support\Ai\PiiMasker;
use App\Support\Ai\Prompt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 「今日やること」AI 優先付け（設計追記案 4.13 v0.1 機能⑨。API-45 は仮採番）。
 *
 * - AI 提案は 1 利用者 1 日 1 回（再作成含め 2 回）生成し、cache に置く（決定 D-30・D-31 案）。
 * - cache のキーは today:priorities:{user_id}、日本時間の翌日 0:00 で無効化（AI-N-026 と同じ日替わり）。
 * - AI が失敗・休止中でも fallback（期限順の一覧）は必ず返す（基本設計書 v16 7.3・11.2②）。
 * - purpose「優先度提案」は AI 生成の回数枠（1時間20回・1日20回）に含めない。
 *   体験用アカウントの1日100回の上限には数える（AiUsageGate::demoAllowed と同じ考え方）。
 * - 4.11 に無い新プロンプト（P-06）のため、正式導入には 4.11 の改訂と決定の登録が前提。
 */
class TodayPrioritiesSuggester
{
    public const CACHE_KEY_PREFIX = 'today:priorities:';

    private const RECREATE_KEY_PREFIX = 'today:priorities:recreate:';

    private const LOCK_KEY_PREFIX = 'today:priorities:lock:';

    /** ai_usage_logs の purpose（決定 D-30 案。AiUsageGate の回数枠には含めない） */
    public const PURPOSE = '優先度提案';

    public const MAX_RECREATE_PER_DAY = 2;

    public const FALLBACK_LIMIT = 5;

    public const SUGGESTION_LIMIT = 3;

    public const REASON_MAX_CHARS = 80;

    /** メインAI 1回の呼び出しの時間切れ（秒）。決定19 は既存機能のみが対象のため仮の値（SV 確認事項） */
    public const GEMINI_TIMEOUT_SECONDS = 15;

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly PiiMasker $masker,
    ) {}

    /**
     * API-45（仮）GET /api/v1/today-priorities の応答本文。
     * cache がなければ生成ジョブを1回だけ投入し、fallback とともに 202 として返す。
     *
     * @return array{status: string, generated_at: ?string, suggestions: list<array<string, mixed>>, fallback_list: list<array<string, mixed>>}
     */
    public function snapshot(string $userId, bool $dispatch = true): array
    {
        $cached = Cache::get(self::CACHE_KEY_PREFIX.$userId);
        $fallback = $this->fallbackList($userId);

        if (! is_array($cached)) {
            if ($fallback !== [] && $dispatch) {
                $this->dispatchGeneration($userId);
            }

            return [
                'status' => $fallback === [] ? 'empty' : 'generating',
                'generated_at' => null,
                'suggestions' => [],
                'fallback_list' => $fallback,
            ];
        }

        // 4.13 1.3 の応答のとおり title も返す（画面が対象名を出すため）。cache には持たせず、保存値から引く
        $taskTitles = Task::query()->where('user_id', $userId)->pluck('title', 'id');
        $eventTitles = Event::query()->where('user_id', $userId)->pluck('title', 'id');
        $suggestions = [];

        foreach ($this->filterSuggestions($userId, is_array($cached['suggestions'] ?? null) ? $cached['suggestions'] : []) as $suggestion) {
            $titles = $suggestion['ref_type'] === 'task' ? $taskTitles : $eventTitles;

            $suggestions[] = [
                'ref_type' => $suggestion['ref_type'],
                'ref_id' => $suggestion['ref_id'],
                'title' => $titles[$suggestion['ref_id']] ?? null,
                'priority' => $suggestion['priority'],
                'reason' => $suggestion['reason'],
            ];
        }

        return [
            'status' => 'ready',
            'generated_at' => is_string($cached['generated_at'] ?? null) ? $cached['generated_at'] : null,
            'suggestions' => $suggestions,
            'fallback_list' => $fallback,
        ];
    }

    /**
     * AI 提案を生成して cache に置く。失敗したときは cache を作らずに終え、
     * API は引き続き fallback を返す（カードは消えない）。
     *
     * AI には no（input の連番）だけを渡し、ref_id（UUID）は送らない。
     * UUID は 16進の連続数字が郵便番号・電話番号のパターンに誤検知するため
     * （PiiMasker の残存検査 C-01 が失敗する）。応答の no は、こちら側で ref に復元する。
     *
     * @throws AiServiceException AI が使えない・呼び出しに失敗したとき（呼び出し側で記録する）
     * @throws PiiLeakBlockedException マスキング後も個人情報が残っているとき
     * @throws RuntimeException プロンプトの版・ファイルの設定が不正なとき
     */
    public function generate(string $userId): void
    {
        $input = $this->buildInput($userId);

        if ($input === []) {
            return; // 対象 0 件では AI を呼ばない（4.13 1.2）
        }

        // no（連番）だけを AI に送る。ref_id（UUID）は送らない（上のとおり）。
        // 送る項目はホワイトリストで作る（UUID・ref_type は含めない）
        $numbered = [];

        foreach ($input as $index => $item) {
            $aiItem = ['no' => $index + 1, 'title' => $item['title']];

            if ($item['ref_type'] === 'task') {
                $aiItem['due_date'] = $item['due_date'];
                $aiItem['overdue'] = $item['overdue'];
            } else {
                $aiItem['event_type'] = $item['event_type'];
                $aiItem['start_at'] = $item['start_at'];
                $aiItem['es_deadline'] = $item['es_deadline'];
            }

            $numbered[] = $aiItem;
        }

        $schoolNames = $this->schoolNames($userId);
        $masked = $this->maskInput($numbered, $schoolNames);
        $envelope = Prompt::envelope('today_priorities', $masked);
        $this->masker->assertSafe($envelope, $schoolNames, []);

        $prompt = Prompt::render('P-06', 'today_priorities', $masked);

        // 出力スキーマの検証。違反は修復リトライ 1 回（4.11 の修復ルールと同じ）
        $suggestions = null;
        $result = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $result = $this->gateway->generateResult(self::PURPOSE, $prompt, self::GEMINI_TIMEOUT_SECONDS);
            $suggestions = $this->validate($result->data, $numbered);

            if ($suggestions !== null) {
                break;
            }
        }

        if ($suggestions === null || $result === null) {
            return; // 修復リトライ後も違反なら提案を作らず fallback のみ（4.13 1.6）
        }

        // 応答の no を ref（ref_type・ref_id）に復元する。no が外れた提案は破棄する
        $byNumber = [];
        foreach ($input as $index => $item) {
            $byNumber[$index + 1] = $item;
        }

        $restored = [];

        foreach ($suggestions as $s) {
            $item = $byNumber[$s['no']] ?? null;

            if ($item !== null) {
                $restored[] = [
                    'ref_type' => $item['ref_type'],
                    'ref_id' => $item['ref_id'],
                    'priority' => $s['priority'],
                    'reason' => $s['reason'],
                ];
            }
        }

        if ($restored === []) {
            return;
        }

        Cache::put(self::CACHE_KEY_PREFIX.$userId, [
            'generated_at' => CarbonImmutable::now('Asia/Tokyo')->format('Y-m-d\TH:i:sP'),
            'suggestions' => $restored,
        ], $this->expiresAt());

        AiUsageLog::create([
            'user_id' => $userId,
            'model_name' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'used_at' => CarbonImmutable::now('Asia/Tokyo'),
            'purpose' => self::PURPOSE,
        ]);
    }

    /**
     * API-45（仮）POST /api/v1/today-priorities/recreate。1 日 2 回まで（MSG-DASH-004 案）。
     */
    public function recreate(string $userId): bool
    {
        $key = self::RECREATE_KEY_PREFIX.$userId.':'.CarbonImmutable::now('Asia/Tokyo')->format('Ymd');
        $count = (int) Cache::get($key, 0);

        if ($count >= self::MAX_RECREATE_PER_DAY) {
            return false;
        }

        Cache::put($key, $count + 1, $this->expiresAt());
        Cache::forget(self::CACHE_KEY_PREFIX.$userId);

        // 利用者の明示的な操作のため、生成中のロックを待たずに投入する
        SuggestTodayPrioritiesJob::dispatch($userId);

        return true;
    }

    /**
     * fallback（期限順の一覧）。確定ロジックで、AI を使わない。
     * ①期限切れタスク（期限の古い順）②ES締切（近い順）③面接（近い順）④そのほかのタスク・予定（近い順）。最大 5 件。
     *
     * @return list<array<string, mixed>>
     */
    public function fallbackList(string $userId): array
    {
        $today = CarbonImmutable::now('Asia/Tokyo')->startOfDay();
        $threeDaysLater = $today->addDays(3)->endOfDay();

        $overdueTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_done', false)
            ->whereDate('due_date', '<', $today->format('Y-m-d'))
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();

        $esDeadlines = Event::query()
            ->where('user_id', $userId)
            ->where('event_type', 'ES締切')
            ->whereBetween('start_at', [$today, $threeDaysLater])
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->get();

        $interviews = Event::query()
            ->where('user_id', $userId)
            ->where('event_type', '面接')
            ->whereBetween('start_at', [$today, $threeDaysLater])
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->get();

        $upcomingTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_done', false)
            ->whereDate('due_date', '>=', $today->format('Y-m-d'))
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get();

        $otherEvents = Event::query()
            ->where('user_id', $userId)
            ->whereNotIn('event_type', ['ES締切', '面接'])
            ->whereBetween('start_at', [$today, $threeDaysLater])
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->get();

        $items = [
            ...$this->taskItems($overdueTasks, 'overdue'),
            ...$this->eventItems($esDeadlines, 'es_deadline'),
            ...$this->eventItems($interviews, 'interview'),
            ...$this->taskItems($upcomingTasks, 'upcoming'),
            ...$this->eventItems($otherEvents, 'other'),
        ];

        return array_slice($items, 0, self::FALLBACK_LIMIT);
    }

    /**
     * AI に送る input（データの最小化。マイページ本文・ES回答・募集要項は送らない）。
     *
     * @return list<array<string, mixed>>
     */
    public function buildInput(string $userId): array
    {
        $now = CarbonImmutable::now('Asia/Tokyo');
        $today = $now->startOfDay();
        $until = $today->addDays(3)->endOfDay();

        $items = [];

        foreach (Task::query()->where('user_id', $userId)->where('is_done', false)->orderBy('due_date')->get() as $task) {
            $items[] = [
                'ref_type' => 'task',
                'ref_id' => $task->id,
                'title' => $task->title,
                'due_date' => $task->due_date->format('Y-m-d'),
                'overdue' => $task->due_date->isBefore($today),
            ];
        }

        foreach (Event::query()->where('user_id', $userId)->whereBetween('start_at', [$today, $until])->orderBy('start_at')->get() as $event) {
            $items[] = [
                'ref_type' => 'event',
                'ref_id' => $event->id,
                'title' => $event->title,
                'event_type' => $event->event_type,
                'start_at' => $event->start_at->timezone('Asia/Tokyo')->format('Y-m-d H:i'),
                'es_deadline' => $event->event_type === 'ES締切',
            ];
        }

        return $items;
    }

    /**
     * P-06 の出力を検証する（4.13 1.6）。
     * ①no が送った input の中の番号に存在する ②priority は 1〜3 ③reason は 80 字以内で
     * 置換記号を含まない ④同じ no の重複がない。違反のときは null（修復リトライの対象）。
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $input
     * @return list<array<string, mixed>>|null
     */
    public function validate(array $data, array $input): ?array
    {
        $suggestions = $data['suggestions'] ?? null;

        if (! is_array($suggestions)) {
            return null;
        }

        $validNumbers = [];

        foreach ($input as $item) {
            $validNumbers[$item['no']] = true;
        }

        $seen = [];
        $result = [];

        foreach ($suggestions as $s) {
            if (! is_array($s)) {
                return null;
            }

            $no = $s['no'] ?? null;
            $priority = $s['priority'] ?? null;
            $reason = $s['reason'] ?? null;

            if ((! is_int($no) && ! ctype_digit((string) $no))
                || ! isset($validNumbers[(int) $no])
                || ! is_int($priority)
                || $priority < 1
                || $priority > self::SUGGESTION_LIMIT
                || ! is_string($reason)
                || mb_strlen($reason) > self::REASON_MAX_CHARS
                || preg_match('/\[[A-Z_]+\]/u', $reason) === 1
            ) {
                return null;
            }

            $no = (int) $no;

            if (isset($seen[$no])) {
                return null; // 同じ行の重複提案はスキーマ違反
            }

            $seen[$no] = true;
            $result[] = [
                'no' => $no,
                'priority' => $priority,
                'reason' => $reason,
            ];
        }

        usort($result, fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return array_slice($result, 0, self::SUGGESTION_LIMIT);
    }

    /**
     * 生成ジョブの二重投入を Cache::lock で防ぐ（決定25 の処理中判定と同じ考え方）。
     */
    private function dispatchGeneration(string $userId): void
    {
        $lock = Cache::lock(self::LOCK_KEY_PREFIX.$userId, 10);

        if (! $lock->get()) {
            return; // すでに生成中
        }

        SuggestTodayPrioritiesJob::dispatch($userId);
    }

    /**
     * cache に残った提案のうち、退会・削除で消えた行を取り除いてから返す（4.13 1.7）。
     *
     * @param  list<array<string, mixed>>  $suggestions
     * @return list<array<string, mixed>>
     */
    private function filterSuggestions(string $userId, array $suggestions): array
    {
        $validRefs = [];

        foreach (DB::table('tasks')->where('user_id', $userId)->pluck('id') as $id) {
            $validRefs['task:'.$id] = true;
        }

        foreach (DB::table('events')->where('user_id', $userId)->pluck('id') as $id) {
            $validRefs['event:'.$id] = true;
        }

        $result = [];

        foreach ($suggestions as $s) {
            if (is_array($s) && is_string($s['ref_type'] ?? null) && is_string($s['ref_id'] ?? null)
                && isset($validRefs[$s['ref_type'].':'.$s['ref_id']])
            ) {
                $result[] = $s;
            }
        }

        return $result;
    }

    /**
     * タイトルを AI に送る前に個人情報を置換する（受入㉑と同じ処理。4.13 1.6）。
     *
     * @param  list<array<string, mixed>>  $input
     * @param  list<string>  $schoolNames
     * @return list<array<string, mixed>>
     */
    private function maskInput(array $input, array $schoolNames): array
    {
        $masked = [];

        foreach ($input as $item) {
            $item['title'] = $this->masker->mask((string) $item['title'], $schoolNames);
            $masked[] = $item;
        }

        return $masked;
    }

    /**
     * 登録済みの学校名（複数校すべて。4.11 2.4.2 の M-05。ResearchCompanyJob と同じ考え方）。
     *
     * @return list<string>
     */
    private function schoolNames(string $userId): array
    {
        $background = UserProfile::query()->whereKey($userId)->value('academic_background');

        if (is_string($background)) {
            $background = json_decode($background, true);
        }

        $names = [];

        foreach (is_array($background) ? $background : [] as $item) {
            if (is_array($item) && is_string($item['school_name'] ?? null) && trim($item['school_name']) !== '') {
                $names[] = $item['school_name'];
            }
        }

        return $names;
    }

    /**
     * 日本時間の翌日 0:00 で無効化（AI-N-026 と同じ日替わり）。
     */
    private function expiresAt(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tokyo')->addDay()->startOfDay();
    }

    /**
     * @param  iterable<Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private function taskItems(iterable $tasks, string $group): array
    {
        $items = [];

        foreach ($tasks as $task) {
            $items[] = [
                'kind' => 'task',
                'id' => $task->id,
                'title' => $task->title,
                'group' => $group,
                'due' => $task->due_date->format('Y-m-d'),
            ];
        }

        return $items;
    }

    /**
     * @param  iterable<Event>  $events
     * @return list<array<string, mixed>>
     */
    private function eventItems(iterable $events, string $group): array
    {
        $items = [];

        foreach ($events as $event) {
            $items[] = [
                'kind' => 'event',
                'id' => $event->id,
                'title' => $event->title,
                'group' => $group,
                'due' => $event->start_at->timezone('Asia/Tokyo')->format('Y-m-d H:i'),
            ];
        }

        return $items;
    }
}
