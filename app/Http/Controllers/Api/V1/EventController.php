<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Event;
use App\Support\ProblemDetails;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    /**
     * API-28 予定一覧取得: 期間を指定して予定の一覧を返す（カレンダー No.8）。
     * start・end は必須（日本時間の暦日）。指定期間と重なる予定を、
     * start_at 昇順で返す（詳細設計書 v9 付録A）。
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        $from = CarbonImmutable::parse($validated['start'], 'Asia/Tokyo')->startOfDay();
        $to = CarbonImmutable::parse($validated['end'], 'Asia/Tokyo')->endOfDay();

        $events = Event::query()
            ->where('user_id', $request->user()->id)
            ->where(function ($query) use ($from, $to) {
                $query
                    ->where(function ($overlap) use ($from, $to) {
                        $overlap
                            ->whereNotNull('end_at')
                            ->where('start_at', '<=', $to)
                            ->where('end_at', '>=', $from);
                    })
                    ->orWhere(function ($single) use ($from, $to) {
                        $single
                            ->whereNull('end_at')
                            ->whereBetween('start_at', [$from, $to]);
                    });
            })
            ->with('company:id,company_name')
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Event $event) => $event->toApiArray())
            ->values();

        return response()->json(['data' => $events]);
    }

    /**
     * API-29 予定登録: 予定を登録する（M2）。時間帯が1分でも重なれば警告し、警告後も保存できる（同刻は重複ではない）。
     * 他人の企業を company_id に指定したら 404。重なりは保存したうえで warnings に "overlap" を入れて知らせる。
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateEvent($request);

        $company = $this->resolveCompany($request, $validated['company_id'] ?? null);
        if ($company instanceof JsonResponse) {
            return $company;
        }

        $event = Event::create([
            'user_id' => $request->user()->id,
            'company_id' => $validated['company_id'] ?? null,
            'company_name' => $validated['company_name'] ?? null,
            'title' => $validated['title'],
            'event_type' => $validated['event_type'],
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'] ?? null,
            'meeting_url' => $validated['meeting_url'] ?? null,
            'memo' => $validated['memo'] ?? null,
        ]);
        $event->setRelation('company', $company);

        return response()->json(['data' => [
            'event' => $event->toApiArray(),
            'warnings' => $this->overlapWarnings($request->user()->id, $event),
        ]], 201);
    }

    /**
     * API-30 予定変更: 予定を変える（M2）。全項目の置き換え。
     * 他人の予定・存在しない予定は 404、他人の企業を company_id に指定しても 404。
     */
    public function update(Request $request, string $eventId): JsonResponse
    {
        $event = $this->ownEvent($request, $eventId);
        if ($event instanceof JsonResponse) {
            return $event;
        }

        $validated = $this->validateEvent($request);

        $company = $this->resolveCompany($request, $validated['company_id'] ?? null);
        if ($company instanceof JsonResponse) {
            return $company;
        }

        $event->update([
            'company_id' => $validated['company_id'] ?? null,
            'company_name' => $validated['company_name'] ?? null,
            'title' => $validated['title'],
            'event_type' => $validated['event_type'],
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'] ?? null,
            'meeting_url' => $validated['meeting_url'] ?? null,
            'memo' => $validated['memo'] ?? null,
        ]);
        $event->setRelation('company', $company);

        return response()->json(['data' => [
            'event' => $event->toApiArray(),
            'warnings' => $this->overlapWarnings($request->user()->id, $event),
        ]]);
    }

    /**
     * API-31 予定削除: 予定を消す。成功時は 204 No Content。
     * 他人の予定・存在しない予定は 404。
     */
    public function destroy(Request $request, string $eventId): JsonResponse
    {
        $event = $this->ownEvent($request, $eventId);
        if ($event instanceof JsonResponse) {
            return $event;
        }

        $event->delete();

        return response()->json(null, 204);
    }

    /**
     * 予定の入力項目の検証（API-29・30 共通。詳細設計書 v6 付録A）。
     *
     * @return array<string, mixed>
     */
    private function validateEvent(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:50'],
            'event_type' => ['required', Rule::in(Event::TYPES)],
            'start_at' => ['required', 'date'],
            'end_at' => ['nullable', 'date', 'after:start_at'],
            'company_id' => ['nullable', 'uuid'],
            'company_name' => ['nullable', 'string', 'max:100'],
            'meeting_url' => ['nullable', 'url'],
            'memo' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    /**
     * 自分の予定を返す。他人の予定・存在しない予定は 404 の problem+json。
     */
    private function ownEvent(Request $request, string $eventId): Event|JsonResponse
    {
        $event = Event::query()
            ->where('user_id', $request->user()->id)
            ->find($eventId);

        if ($event === null) {
            return ProblemDetails::response(404, '予定が見つかりません', $request);
        }

        return $event;
    }

    /**
     * company_id が指す自分の企業を返す。指定が無ければ null、
     * 他人の企業・存在しない企業は 404 の problem+json。
     */
    private function resolveCompany(Request $request, ?string $companyId): Company|JsonResponse|null
    {
        if ($companyId === null) {
            return null;
        }

        $company = Company::query()
            ->where('user_id', $request->user()->id)
            ->find($companyId);

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        return $company;
    }

    /**
     * 自分の他の予定と1分以上重なっていれば ["overlap"]、なければ [] を返す。
     * end_at が無い予定は開始時刻の点として扱う（長さを持たないため重ならない）。
     * 端点が接するだけのものは重なりに数えない。
     *
     * @return list<string>
     */
    private function overlapWarnings(string $userId, Event $event): array
    {
        $start = CarbonImmutable::instance($event->start_at);
        $end = $event->end_at === null ? $start : CarbonImmutable::instance($event->end_at);

        $candidates = Event::query()
            ->where('user_id', $userId)
            ->whereKeyNot($event->id)
            ->where('start_at', '<', $end)
            ->get(['id', 'start_at', 'end_at']);

        foreach ($candidates as $other) {
            $otherStart = CarbonImmutable::instance($other->start_at);
            $otherEnd = $other->end_at === null ? $otherStart : CarbonImmutable::instance($other->end_at);

            $overlapSeconds = min($end, $otherEnd)->getTimestamp() - max($start, $otherStart)->getTimestamp();

            if ($overlapSeconds >= 60) {
                return ['overlap'];
            }
        }

        return [];
    }
}
