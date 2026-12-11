<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\CompanyLoginInfo;
use App\Models\EntrySheet;
use App\Models\EsAnswer;
use App\Models\UserProfile;
use App\Support\Ai\AiGenerationSuspension;
use App\Support\Ai\AiJsonText;
use App\Support\Ai\AiServiceException;
use App\Support\Ai\EsDraftValidator;
use App\Support\Ai\GeminiApiService;
use App\Support\Ai\GeminiResponse;
use App\Support\Ai\InvalidAiResponseException;
use App\Support\Ai\PiiLeakBlockedException;
use App\Support\Ai\PiiMasker;
use App\Support\Ai\Prompt;
use App\Support\Ai\WorkersAiApiService;
use App\Support\Ai\WorkersAiResponse;
use App\Support\ErrorRecorder;
use App\Support\LoginInfoCipher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * BG-03 ES設問の一括生成（4.10 3.3、4.11 3.3 の P-03）。
 * ES1通分の設問（資格を除く）を1回で Gemini に送り、だめなら Workers AI に1回切り替える。
 * 保存するのは es_answers.ai_draft だけで、回答欄（answer）は書き換えない（R-P03-14）。
 */
class GenerateEsDraftJob extends AiJobBase
{
    /**
     * ジョブを止める上限（4.10）。処理の総期限は DEADLINE_SECONDS。
     */
    public int $timeout = 25;

    /**
     * 企業研究を待つときに release(3) で並び直すため、試行の回数を多めに持つ（4.10 2.5.1。35秒÷3秒）。
     * 2回目以降に「生成中」の行を見つけたときは、条件付き更新で何もせずに終わる。
     */
    public int $tries = 15;

    private const DEADLINE_SECONDS = 15;

    /** Gemini に使う時間（再試行・修復を含む）と、Workers AI 1回の時間（決定19。仮） */
    private const GEMINI_SECONDS = 8;

    private const WORKERS_AI_SECONDS = 7;

    /** 再試行・修復をするのに最低限ほしい残り時間 */
    private const MIN_CALL_SECONDS = 2;

    /** 企業研究を待つ上限と、並び直す間隔（4.10 2.5.1。仮） */
    private const RESEARCH_WAIT_SECONDS = 35;

    private const RESEARCH_RELEASE_SECONDS = 3;

    /** 研究結果を使う期間（4.10 2.5 のパターン A） */
    private const RESEARCH_REUSE_DAYS = 30;

    /** 生成パラメータ（4.11 2.6.2 の P-03） */
    private const PARAMETERS = [
        'temperature' => 0.6,
        'top_p' => 0.95,
        'max_output_tokens' => 8192,
        'thinking_budget' => null,
    ];

    /** 入力に入れてよいキー（4.11 3.3.3、2.4.4 の C-03）。free_entries は「自由」の設問があるときだけ */
    private const INPUT_KEYS = ['es_group_id', 'es_name', 'company', 'profile', 'free_entries', 'questions'];

    /** 設問の種類ごとの1行の指示（4.11 3.3.4。questions の各要素の instruction に入れる） */
    private const INSTRUCTIONS = [
        'self_pr' => '自己PR：強み→経験→活かし方の順で。',
        'gakuchika' => 'ガクチカ：課題→行動→結果の順で。数値はプロフィールにあるものだけ。',
        'strength_weakness' => '長所・短所：設問が問う側だけを書く。短所には工夫を添える。',
        'motivation' => '志望動機：研究結果がある場合は事業概要・強みと接続。ない場合は企業名・業界・募集要項の範囲のみ。',
        'extra_activity' => '学業以外：記載がある場合のみ。ない場合は insufficient_information。',
        'club_circle' => 'クラブ・サークル：記載がある場合のみ。',
        'hobby_skill' => '趣味・特技：記載がある場合のみ。設問文に合わせて整える。',
        'free' => '自由：free_entries から設問文に最も合うものを選んで使う。',
    ];

    private float $deadline = 0.0;

    private ?int $inputTokens = null;

    private ?int $outputTokens = null;

    /**
     * 入力は 4.10 BG-03 の「2. 入力」のとおり（ai_job_id・entry_sheet_id・user_id・usage_log_id・tone）。
     * tone は API-13 で指定があればその値、なければ formal（SV 回答 2026-12-04）。
     */
    public function __construct(
        string $aiJobId,
        public string $entrySheetId,
        public string $userId,
        public string $usageLogId,
        public string $tone = 'formal',
    ) {
        parent::__construct($aiJobId);
    }

    public function handle(GeminiApiService $gemini, WorkersAiApiService $workersAi, PiiMasker $masker, EsDraftValidator $validator, LoginInfoCipher $cipher): void
    {
        // 企業研究がまだ未処理・生成中なら、progress_step を 2 にして3秒後に並び直す（4.10 2.5.1 の予備の動き）。
        // 並び直した後も「未処理」から始められるよう、「生成中」にする前に確かめる
        if ($this->waitForResearch()) {
            return;
        }

        // 1. 「未処理」の行だけを「生成中」にする。できなければ終える
        if (! $this->claimStarted()) {
            return;
        }

        $this->deadline = microtime(true) + self::DEADLINE_SECONDS;

        try {
            // 2. ES・設問を本人のデータとして読み直す。ES が削除されていれば、失敗にせずに終える
            $entrySheet = $this->entrySheet();

            if ($entrySheet === null) {
                return;
            }

            /** @var Company $company */
            $company = $entrySheet->company;
            $questions = $entrySheet->answers()->orderBy('sort_order')->get();
            $profile = UserProfile::query()->whereKey($this->userId)->first();
            $targets = $questions->filter(fn (EsAnswer $answer): bool => $answer->item_type !== EsAnswer::ITEM_TYPES['qualification'])->values();

            // 3. 送る内容を作る。資格の設問と学歴とリンクは入れない
            $this->markProgress(3);

            if ($targets->isEmpty()) {
                // 資格の設問だけなら AI を呼ばない
                $this->save($questions, [], $profile, null);

                return;
            }

            $loginSecrets = $this->loginSecrets($cipher);
            $envelope = $this->buildInput($entrySheet, $company, $profile, $targets, $masker, $loginSecrets);
            $questionIds = $targets->map(fn (EsAnswer $answer): string => (string) $answer->id)->all();
            $maxChars = $targets->mapWithKeys(fn (EsAnswer $answer): array => [(string) $answer->id => (int) $answer->max_chars])->all();

            // 4. Gemini（修復は1回）→ だめなら Workers AI に1回切り替える
            [$validated, $model] = $this->generate($gemini, $workersAi, $validator, $envelope, $questionIds, $maxChars, $loginSecrets);

            // 5. 1つのトランザクションで保存する
            $this->save($questions, $validated['answers'], $profile, $model);

            if ($validated['excluded'] !== []) {
                ErrorRecorder::record(
                    new RuntimeException('es_answers_excluded: '.implode('; ', $validated['excluded'])),
                    'バックグラウンド処理',
                    $this->location(),
                );
            }
        } catch (AiServiceException $e) {
            $this->failWithReason($e->getMessage(), '外部サービス');
        } catch (InvalidAiResponseException $e) {
            // 検証エラーの詳細（パスと理由）も理由コードに続けて error_logs に残す。
            // 理由コードだけでは切り分けられない失敗の原因を特定するため（API-11 の応答は変えない）
            $this->failWithReason($e->reason.($e->errors !== [] ? ': '.implode('; ', $e->errors) : ''), '外部サービス');
        } catch (PiiLeakBlockedException $e) {
            $this->failWithReason($e->getMessage(), 'バックグラウンド処理');
        } catch (Throwable $e) {
            $this->markFailed();
            ErrorRecorder::record($e, $e instanceof QueryException ? 'データベース' : 'バックグラウンド処理', $this->location());
        }
    }

    /**
     * その企業の最新の企業研究の行が未処理・生成中で、作られてから35秒以内なら、並び直す。
     */
    private function waitForResearch(): bool
    {
        $job = AiJob::query()->whereKey($this->aiJobId)->where('status', '未処理')->first();
        $entrySheet = $this->entrySheet();

        if ($job === null || $entrySheet === null) {
            return false;
        }

        $research = AiJob::query()
            ->where('company_id', $entrySheet->company_id)
            ->where('job_type', '企業研究')
            ->latest('created_at')
            ->first();

        if ($research === null || ! in_array($research->status, ['未処理', '生成中'], true)) {
            return false;
        }

        $waiting = AiJob::query()
            ->whereKey($research->id)
            ->where('created_at', '>=', now()->subSeconds(self::RESEARCH_WAIT_SECONDS))
            ->exists();

        if (! $waiting) {
            return false;
        }

        $job->update(['progress_step' => 2]);
        $this->release(self::RESEARCH_RELEASE_SECONDS);

        return true;
    }

    private function entrySheet(): ?EntrySheet
    {
        return EntrySheet::query()
            ->whereKey($this->entrySheetId)
            ->whereHas('company', fn ($query) => $query->where('user_id', $this->userId))
            ->with('company')
            ->first();
    }

    /**
     * 送る入力（4.11 3.3.3）の封筒を作り、送る直前の残存検査（2.4.4）をする。
     *
     * @param  Collection<int, EsAnswer>  $targets
     * @param  list<string>  $loginSecrets
     *
     * @throws PiiLeakBlockedException
     */
    private function buildInput(EntrySheet $entrySheet, Company $company, ?UserProfile $profile, Collection $targets, PiiMasker $masker, array $loginSecrets): string
    {
        $schoolNames = $this->schoolNames($profile);
        $mask = fn (mixed $value): string => is_string($value) && $value !== '' ? $masker->mask($value, $schoolNames) : '';
        $types = array_flip(EsAnswer::ITEM_TYPES);
        $research = $this->hasUsableResearch($company);

        $input = [
            'es_group_id' => (string) $entrySheet->id,
            'es_name' => $mask($entrySheet->title),
            'company' => [
                'name' => $mask($company->company_name),
                'industry' => $mask($company->industry),
                // 研究結果がなければ空文字と空配列で、キーは省略しない（3.3.6）
                'business_overview' => $research ? $mask($company->research_business_overview) : '',
                'strengths' => $research ? array_map($mask, $this->strengths($company->research_strengths)) : [],
                'job_info_masked' => $mask($company->job_info_text),
            ],
            'profile' => [
                'self_pr' => $mask($profile?->self_pr),
                'gakuchika' => $mask($profile?->gakuchika),
                'strength' => $mask($profile?->strengths),
                'weakness' => $mask($profile?->weaknesses),
                'extra_activity' => $mask($profile?->extracurricular),
                'club_circle' => $mask($profile?->club_circle),
                'hobby_skill' => $mask($profile?->hobbies_skills),
            ],
        ];

        // 自由記述は「自由」の設問があるときだけ送る（2.3.2、UT-P03-06・07）
        if ($targets->contains(fn (EsAnswer $answer): bool => $answer->item_type === EsAnswer::ITEM_TYPES['free'])) {
            $input['free_entries'] = array_map(
                fn (array $entry): array => ['title' => $mask($entry['title'] ?? null), 'body' => $mask($entry['content'] ?? null)],
                array_slice(array_values(array_filter(
                    is_array($profile?->free_entries) ? $profile->free_entries : [],
                    fn (mixed $entry): bool => is_array($entry),
                )), 0, 5),
            );
        }

        $input['questions'] = $targets->map(function (EsAnswer $answer) use ($mask, $types): array {
            $type = $types[$answer->item_type] ?? '';

            return [
                'instruction' => self::INSTRUCTIONS[$type] ?? '',
                'question_id' => (string) $answer->id,
                'type' => $type,
                'question_text' => $mask($answer->question),
                'max_chars' => (int) $answer->max_chars,
                // 最低字数の実数（max_chars の80%）。モデルの割合の見積もりが弱いため、実数を添える
                'min_chars' => self::minChars((int) $answer->max_chars),
                'tone' => $this->tone,
            ];
        })->all();

        // C-03：決めたキーのほかに何も入っていないこと
        if (array_diff(array_keys($input), self::INPUT_KEYS) !== []) {
            throw new PiiLeakBlockedException('C-03');
        }

        $envelope = Prompt::envelope('generate_es_draft', $input);

        // サーバーが振った ID（es_group_id・question_id の UUID）は利用者のデータではなく、
        // 数字の並びが電話番号・郵便番号の形に当たることがあるため、その欄だけを空にして確かめる。
        // 利用者の入力は書き換えず、すべて検査する（SV 回答 2026-12-04）
        $checked = $input;
        $checked['es_group_id'] = '';
        $checked['questions'] = array_map(fn (array $question): array => ['question_id' => ''] + $question, $input['questions']);
        $masker->assertSafe(Prompt::envelope('generate_es_draft', $checked), $schoolNames, $loginSecrets);

        return $envelope;
    }

    /**
     * @param  list<string>  $questionIds
     * @param  array<string, int>  $maxChars  question_id => max_chars
     * @param  list<string>  $loginSecrets
     * @return array{0: array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}, 1: string}
     *
     * @throws AiServiceException
     * @throws InvalidAiResponseException
     */
    private function generate(GeminiApiService $gemini, WorkersAiApiService $workersAi, EsDraftValidator $validator, string $envelope, array $questionIds, array $maxChars, array $loginSecrets): array
    {
        $system = Prompt::system('P-03', 'system.txt', 'schema.json');
        $schema = Prompt::schema('P-03');
        $geminiDeadline = microtime(true) + self::GEMINI_SECONDS;
        $userText = $envelope;
        // Gemini が使えない（キーが無い・課金の確認前）ときは、Gemini を呼ばずに切り替える
        $reason = 'gemini_configuration_error';
        // 膨らまし修復の土台にした検証済みの結果。修復が失敗したり時間が足りなかったりしても、こちらを受け入れて終える
        $accepted = null;

        if ($gemini->isAvailable()) {
            for ($attempt = 0; $attempt < 2; $attempt++) {
                if ($attempt > 0 && $this->secondsLeftUntil($geminiDeadline) < self::MIN_CALL_SECONDS) {
                    break;
                }

                try {
                    $response = $this->callGemini(fn (int $timeout): GeminiResponse => $gemini->generateContent(
                        $system,
                        $userText,
                        ['timeout' => $timeout, 'json_schema' => $schema] + self::PARAMETERS,
                    ), $geminiDeadline);
                } catch (AiServiceException $e) {
                    $reason = $this->geminiFailureCode($e);

                    // 認証・権限などは fail-closed で、切り替えない（4.11 2.7.2）
                    if ($reason === 'gemini_configuration_error') {
                        throw new AiServiceException($reason, $e->getCode());
                    }

                    break;
                }

                try {
                    if ($response->finishReason !== 'STOP') {
                        throw new InvalidAiResponseException(
                            $response->finishReason === 'MAX_TOKENS' ? 'output_truncated' : 'gemini_invalid_response',
                            ['finish_reason: '.($response->finishReason ?? 'missing')],
                        );
                    }

                    $validated = $this->validate($validator, $response->text, $questionIds, $loginSecrets, 'gemini_invalid_response');
                } catch (InvalidAiResponseException $e) {
                    // 膨らまし修復の応答が使えなくても、土台の検証済みの結果は受け入れる
                    if ($accepted !== null) {
                        return $accepted;
                    }

                    $reason = $e->reason;

                    // 修復は1回だけ。検証のエラー（パスと理由）を添えて、同じ誤りを繰り返さないよう頼む
                    $userText = $envelope
                        ."\n\n# 前回の出力の誤り（同じ誤りを繰り返さない。簡潔に収める）\n- ".implode("\n- ", $e->errors !== [] ? $e->errors : [$e->reason]);

                    continue;
                }

                $shortfalls = $this->shortfalls($validated, $maxChars);

                if ($shortfalls === [] || $accepted !== null) {
                    return [$validated, $response->model];
                }

                // 検証は通ったが文字数が足りない。修復（1回）で膨らませる。修復の後も届かなければ、そのまま受け入れる
                $accepted = [$validated, $response->model];
                $userText = $this->expansionText($envelope, $validated, $shortfalls);
            }

            if ($accepted !== null) {
                return $accepted;
            }
        }

        return $this->generateWithWorkersAi($workersAi, $validator, $system, $schema, $envelope, $questionIds, $loginSecrets, $reason);
    }

    /** 最低字数（max_chars の80%。切り上げ） */
    private static function minChars(int $maxChars): int
    {
        return (int) ceil($maxChars * 0.8);
    }

    /**
     * 検証を通った回答のうち、文字数が最低字数に満たないものの一覧。
     * 材料不足（insufficient_information）と、検証で捨てた回答（answer が null）は対象にしない。
     * 字数は検証でサーバーが数え直した count を使う（モデルの自己申告は当てにしない）。
     *
     * @param  array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}  $validated
     * @param  array<string, int>  $maxChars  question_id => max_chars
     * @return array<string, array{count: int, min: int, target_min: int, max: int}> question_id => 今の字数と実数
     */
    private function shortfalls(array $validated, array $maxChars): array
    {
        $short = [];

        foreach ($validated['answers'] as $questionId => $answer) {
            $max = $maxChars[$questionId] ?? 0;

            if ($max <= 0 || $answer['status'] !== 'draft' || $answer['answer'] === null) {
                continue;
            }

            $min = self::minChars($max);

            if ($answer['count'] < $min) {
                $short[$questionId] = [
                    'count' => $answer['count'],
                    'min' => $min,
                    'target_min' => (int) ceil($max * 0.9),
                    'max' => $max,
                ];
            }
        }

        return $short;
    }

    /**
     * 膨らまし修復の依頼文。元の封筒に、前回の回答と、足りない設問ごとの実数（今の字数・最低字数・目安）を添える。
     *
     * @param  array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}  $validated
     * @param  array<string, array{count: int, min: int, target_min: int, max: int}>  $shortfalls
     */
    private function expansionText(string $envelope, array $validated, array $shortfalls): string
    {
        $lines = [
            '# 前回の出力の不足（文字数が足りない設問を膨らます）',
            '次の設問は、最低字数（max_chars の80%）に届いていません。入力の材料（企業研究・プロフィール・自由記入）にある内容の範囲で、具体的な行動・工夫・理由・結果を足して膨らましてください。材料に無い事実・数値・経験・役職・受賞・資格・期間は作らないでください。',
        ];

        foreach ($shortfalls as $questionId => $short) {
            $lines[] = "- question_id: {$questionId}（今の字数：{$short['count']}字／最低字数：{$short['min']}字／目安：{$short['target_min']}〜{$short['max']}字）";
        }

        $lines[] = '対象でない設問の回答と status は、前回の出力のまま変えないでください。出力は、前回と同じ JSON Schema の全体（すべての設問分）です。';
        $lines[] = '## 前回の出力';
        $lines[] = (string) json_encode([
            'answers' => array_map(
                fn (string $questionId, array $answer): array => [
                    'question_id' => $questionId,
                    'answer' => $answer['answer'] ?? '',
                    'status' => $answer['status'],
                ],
                array_keys($validated['answers']),
                $validated['answers'],
            ),
        ], JSON_UNESCAPED_UNICODE);

        return $envelope."\n\n".implode("\n", $lines);
    }

    /**
     * Workers AI に1回だけ切り替える（修復はしない）。時間は7秒と総期限の残りの短いほう。
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $questionIds
     * @param  list<string>  $loginSecrets
     * @return array{0: array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}, 1: string}
     *
     * @throws AiServiceException
     * @throws InvalidAiResponseException
     */
    private function generateWithWorkersAi(WorkersAiApiService $workersAi, EsDraftValidator $validator, string $system, array $schema, string $envelope, array $questionIds, array $loginSecrets, string $geminiReason): array
    {
        $timeout = (int) floor(min(self::WORKERS_AI_SECONDS, $this->remainingSeconds()));

        if (! $workersAi->isAvailable() || $timeout < 1) {
            throw new AiServiceException($geminiReason);
        }

        try {
            $response = $workersAi->generateContent($system, $envelope, [
                'timeout' => $timeout,
                'json_schema' => $schema,
                'temperature' => self::PARAMETERS['temperature'],
                'top_p' => self::PARAMETERS['top_p'],
                'max_tokens' => self::PARAMETERS['max_output_tokens'],
            ]);
        } catch (AiServiceException $e) {
            if ($e->getCode() === 429) {
                // 1日の上限に達した。AI生成の休止中の印を付ける（4.10 3.3 の 8）
                AiGenerationSuspension::suspend();

                throw new AiServiceException('sub_ai_daily_limit_exceeded', 429);
            }

            throw new AiServiceException('workers_ai_failure (after '.$geminiReason.')', $e->getCode());
        }

        $this->addTokens($response);

        if ($response->finishReason === 'length') {
            throw new InvalidAiResponseException('output_truncated');
        }

        return [$this->validate($validator, $response->text, $questionIds, $loginSecrets, 'workers_ai_invalid_response'), $response->model];
    }

    /**
     * @param  list<string>  $questionIds
     * @param  list<string>  $loginSecrets
     * @return array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}
     *
     * @throws InvalidAiResponseException
     */
    private function validate(EsDraftValidator $validator, string $text, array $questionIds, array $loginSecrets, string $reason): array
    {
        $data = AiJsonText::decode($text);

        if ($data === null) {
            throw new InvalidAiResponseException($reason, ['/: not a JSON object']);
        }

        try {
            return $validator->validate($data, $questionIds, $loginSecrets);
        } catch (InvalidAiResponseException $e) {
            throw new InvalidAiResponseException($reason, $e->errors);
        }
    }

    /**
     * Gemini を呼ぶ。一時的な失敗（5xx・接続・時間切れ）は、Gemini の時間の中で1回だけ再試行する（4.10 BG-03 の6）。
     *
     * @param  callable(int): GeminiResponse  $call
     *
     * @throws AiServiceException
     */
    private function callGemini(callable $call, float $geminiDeadline): GeminiResponse
    {
        for ($attempt = 0; ; $attempt++) {
            $timeout = (int) floor(min($this->secondsLeftUntil($geminiDeadline), $this->remainingSeconds()));

            if ($timeout < 1) {
                throw new AiServiceException('Gemini time budget exceeded.', 0);
            }

            try {
                $response = $call($timeout);
                $this->addTokens($response);

                return $response;
            } catch (AiServiceException $e) {
                $transient = $e->getCode() === 0 || $e->getCode() >= 500;

                if ($attempt > 0 || ! $transient || $this->secondsLeftUntil($geminiDeadline) < self::MIN_CALL_SECONDS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * 全設問の ai_draft・ai_jobs・ai_usage_logs を1つのトランザクションで書く。answer は更新しない（R-P03-14）。
     *
     * @param  Collection<int, EsAnswer>  $questions
     * @param  array<string, array{answer: ?string, count: int, status: string}>  $answers
     */
    private function save(Collection $questions, array $answers, ?UserProfile $profile, ?string $model): void
    {
        $qualifications = $this->qualificationText($profile);

        DB::transaction(function () use ($questions, $answers, $qualifications, $model): void {
            foreach ($questions as $question) {
                if ($question->item_type === EsAnswer::ITEM_TYPES['qualification']) {
                    // R-P03-10：資格はマイページから写す（status は transcribed_by_application）
                    $draft = $qualifications;
                } else {
                    $draft = $answers[(string) $question->id]['answer'] ?? null;
                }

                EsAnswer::query()->whereKey($question->id)->update(['ai_draft' => $draft]);
            }

            AiJob::query()->whereKey($this->aiJobId)->update([
                'status' => '完了',
                'progress_step' => 4,
                'finished_at' => now(),
            ]);

            $usage = ['input_tokens' => $this->inputTokens, 'output_tokens' => $this->outputTokens];

            // Workers AI に切り替えたときは、最後に使った AI で上書きする（4.10 2.6.2 の5）
            if ($model !== null) {
                $usage['model_name'] = $model;
            }

            AiUsageLog::query()->whereKey($this->usageLogId)->update($usage);
        });
    }

    /**
     * 資格の転記：1件1行で「資格名（YYYY年M月取得）」。「なし」のときは空（SV 回答 2026-12-04）。
     */
    private function qualificationText(?UserProfile $profile): ?string
    {
        if ($profile === null || $profile->has_qualifications !== true || ! is_array($profile->qualifications)) {
            return null;
        }

        $lines = [];

        foreach ($profile->qualifications as $item) {
            $name = is_array($item) && is_string($item['name'] ?? null) ? trim($item['name']) : '';

            if ($name === '') {
                continue;
            }

            $ym = $item['acquired_ym'] ?? null;

            $lines[] = is_string($ym) && preg_match('/^(\d{4})-(\d{2})$/', $ym, $m) === 1
                ? $name.'（'.$m[1].'年'.(int) $m[2].'月取得）'
                : $name;
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * 30日以内に完了した研究があるか（4.10 2.5 のパターン A）。
     */
    private function hasUsableResearch(Company $company): bool
    {
        return $company->research_generated_at !== null
            && $company->research_generated_at->greaterThanOrEqualTo(now()->subDays(self::RESEARCH_REUSE_DAYS));
    }

    /**
     * 保存した強み（「・」で始まる1行ずつ）を、最大5件の配列にする。
     *
     * @return list<string>
     */
    private function strengths(?string $text): array
    {
        $items = [];

        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            if (str_starts_with($line, '・') && trim(mb_substr($line, 1)) !== '') {
                $items[] = trim(mb_substr($line, 1));
            }
        }

        return array_slice($items, 0, 5);
    }

    /**
     * ai_jobs を「失敗」にし、理由コードを error_logs に記録する（4.10 2.2.3。決定27）。ai_draft は変えない。
     */
    private function failWithReason(string $reason, string $errorType): void
    {
        $this->markFailed();
        ErrorRecorder::record(new RuntimeException($reason), $errorType, $this->location());
    }

    private function location(): string
    {
        return 'GenerateEsDraftJob ai_job_id='.$this->aiJobId;
    }

    /**
     * Gemini の失敗の理由コード（4.11 2.7.2）。
     */
    private function geminiFailureCode(AiServiceException $e): string
    {
        return match (true) {
            $e->getCode() === 429 => 'gemini_quota_or_cost_cap',
            $e->getCode() === 0, $e->getCode() >= 500 => 'gemini_transient_failure',
            default => 'gemini_configuration_error',
        };
    }

    private function remainingSeconds(): float
    {
        return $this->deadline - microtime(true);
    }

    private function secondsLeftUntil(float $time): float
    {
        return $time - microtime(true);
    }

    private function addTokens(GeminiResponse|WorkersAiResponse $response): void
    {
        if ($response->inputTokens !== null) {
            $this->inputTokens = ($this->inputTokens ?? 0) + $response->inputTokens;
        }

        if ($response->outputTokens !== null) {
            $this->outputTokens = ($this->outputTokens ?? 0) + $response->outputTokens;
        }
    }

    /**
     * 登録済みの学校名（複数校すべて。4.11 2.4.2 の M-05）。
     *
     * @return list<string>
     */
    private function schoolNames(?UserProfile $profile): array
    {
        $names = [];

        foreach (is_array($profile?->academic_background) ? $profile->academic_background : [] as $item) {
            if (is_array($item) && is_string($item['school_name'] ?? null) && trim($item['school_name']) !== '') {
                $names[] = $item['school_name'];
            }
        }

        return $names;
    }

    /**
     * 採用サイトの URL・ID・パスワード（復号した値。4.11 2.4.4 の C-02）。
     * 復号できないときは確かめられないので、送らない（fail-closed）。
     *
     * @return list<string>
     *
     * @throws PiiLeakBlockedException
     */
    private function loginSecrets(LoginInfoCipher $cipher): array
    {
        $rows = CompanyLoginInfo::query()
            ->whereIn('company_id', Company::query()->select('id')->where('user_id', $this->userId))
            ->get(['login_url', 'login_id_encrypted', 'password_encrypted']);

        $secrets = [];

        try {
            foreach ($rows as $row) {
                foreach (['login_url' => false, 'login_id_encrypted' => true, 'password_encrypted' => true] as $column => $encrypted) {
                    $value = $row->getAttribute($column);

                    if (is_string($value) && $value !== '') {
                        $secrets[] = $encrypted ? $cipher->decrypt($value) : $value;
                    }
                }
            }
        } catch (Throwable) {
            throw new PiiLeakBlockedException('C-02');
        }

        return $secrets;
    }
}
