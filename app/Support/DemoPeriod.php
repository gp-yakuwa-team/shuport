<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * 体験用ログインの期間（API-39・CR-05）。
 * DEMO_LOGIN_START_AT の日から DEMO_LOGIN_END_AT の日まで（Asia/Tokyo・両端を含む）。
 * 期間が未設定なら期間外として扱う。
 */
class DemoPeriod
{
    public static function coversToday(?CarbonImmutable $today = null): bool
    {
        $start = config('shuport.demo_login.start_at');
        $end = config('shuport.demo_login.end_at');

        if (! is_string($start) || $start === '' || ! is_string($end) || $end === '') {
            return false;
        }

        $today ??= CarbonImmutable::now('Asia/Tokyo');
        $todayDay = $today->format('Y-m-d');
        $startDay = CarbonImmutable::parse($start, 'Asia/Tokyo')->format('Y-m-d');
        $endDay = CarbonImmutable::parse($end, 'Asia/Tokyo')->format('Y-m-d');

        return $todayDay >= $startDay && $todayDay <= $endDay;
    }
}
