<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ProblemDetails;
use App\Support\TodayPrioritiesSuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API-45（仮）今日やること AI 優先付け（設計追記案 4.13 v0.1 機能⑨）。
 *
 * GET  /api/v1/today-priorities          … cache あり 200（ready）/ 生成中 202（generating）/ 対象 0 件 200（empty）
 * POST /api/v1/today-priorities/recreate … 再作成。1 日 2 回まで、超過は 429 の problem+json
 *
 * AI が失敗・休止中のときも fallback（期限順の一覧）は必ず返す（基本設計書 v16 7.3・11.2②）。
 */
class TodayPriorityController extends Controller
{
    public function __construct(
        private readonly TodayPrioritiesSuggester $suggester,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $snapshot = $this->suggester->snapshot($request->user()->id);

        // 生成中は処理の受け付けを表す 202 を返す（API-09・API-10 の処理中と同じ）
        return response()->json(['data' => $snapshot], $snapshot['status'] === 'generating' ? 202 : 200);
    }

    public function recreate(Request $request): JsonResponse
    {
        if (! $this->suggester->recreate($request->user()->id)) {
            // MSG-DASH-004 案。RFC 9457 の problem+json で返す
            return ProblemDetails::response(429, '本日の提案の再作成は上限に達しました', $request);
        }

        // 再作成後の状態。二重投入を避けるため、ここではジョブを投入しない
        $snapshot = $this->suggester->snapshot($request->user()->id, dispatch: false);

        return response()->json(['data' => $snapshot], 202);
    }
}
