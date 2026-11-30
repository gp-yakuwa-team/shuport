<?php

namespace App\Support\Ai;

use App\Models\Company;
use App\Models\User;
use App\Support\AiUsageGate;
use App\Support\ErrorRecorder;

/**
 * API-17 業界の候補（P-04）。同期で AI を1回呼び、17区分のいずれか、または null を返す。
 * 上限・休止・失敗のときも画面を妨げないよう、呼び出し側は 200 で industry=null を返す。
 */
class IndustrySuggestion
{
    public function __construct(
        private readonly AiGateway $gateway,
    ) {}

    /**
     * @return string|null 17区分の文字列。分類できない・AI を使えないときは null
     */
    public function suggest(User $user, string $companyName): ?string
    {
        if (! $this->withinLimit($user) || ! $this->gateway->isAvailable()) {
            return null;
        }

        // AI を呼ぶ時点で数える（AI設計書 V5 3.2.4・API定義書 v18 第5章）。
        $log = AiUsageGate::record(
            $user->id,
            (string) config('ai.gemini.model'),
            '業界の候補',
        );

        try {
            // 総期限15秒のうち、Gemini に12秒、切り替え先の Workers AI に残り3秒を割り当てる。
            $result = $this->gateway->generateResult(
                '業界の候補',
                Prompt::render('P-04', 'industry_suggestion', [
                    'company_name' => $companyName,
                ]),
                12,
                3,
            );
        } catch (AiServiceException $e) {
            ErrorRecorder::record($e, '外部サービス');

            return null;
        }

        // 切り替え後のモデルと、応答があったときのトークン数で上書きする。
        $log->update([
            'model_name' => $result->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
        ]);

        $industry = $result->data['industry'] ?? null;

        if (! is_string($industry) || ! in_array($industry, Company::INDUSTRIES, true)) {
            return null;
        }

        return $industry;
    }

    private function withinLimit(User $user): bool
    {
        if ($user->is_demo) {
            return AiUsageGate::demoAllowed();
        }

        return AiUsageGate::generationAllowed($user->id);
    }
}
