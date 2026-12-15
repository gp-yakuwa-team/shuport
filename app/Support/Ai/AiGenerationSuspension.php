<?php

namespace App\Support\Ai;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * AI生成の休止中の印（サブAI の Workers AI も1日の上限に達したとき。4.10 3.3 の 8、2.3.2）。
 * この PR では印を付けるだけで、残量の管理と、印を読む側（受付時の判定）は別の作業で行う（SV 回答 2026-12-04）。
 * キーの名前と期限は文書に定めが無いため、SV に確認して決めた（2026-12-04。Workers AI の無料枠は UTC 0:00〔日本時間 9:00〕に戻る）。
 */
final class AiGenerationSuspension
{
    public const CACHE_KEY = 'ai:generation:suspended';

    /**
     * 印を付ける。期限は次の日本時間 9:00。
     */
    public static function suspend(): void
    {
        $now = CarbonImmutable::now('Asia/Tokyo');
        $resume = $now->setTime(9, 0);

        if ($resume->lessThanOrEqualTo($now)) {
            $resume = $resume->addDay();
        }

        Cache::put(self::CACHE_KEY, true, $resume);
    }

    public static function isSuspended(): bool
    {
        return Cache::get(self::CACHE_KEY) === true;
    }
}
