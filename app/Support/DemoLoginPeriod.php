<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * 体験用ログインを使える期間（DEMO_LOGIN_START_AT〜DEMO_LOGIN_END_AT、JST）の判定。
 * ログイン画面（No.1）の体験用ログイン枠と API-39 の受付判定は isOpen()、
 * 日ごとの体験用データ初期化（CR-05）の判定は coversToday() を使う。期間の値は
 * config('shuport.demo_login') を読む。
 * 今の時刻が開始以上・終了以下なら期間の中とする。どちらかが未設定のときは
 * 期間の外とする（詳細設計書 v6 付録A API-39）。日時として読めない値も期間の外とする。
 * オフセットのない日時は日本時間として読む（決定20）。
 * 終了の値が日付だけのときは、その日の終わり（23:59:59）として読む。
 */
class DemoLoginPeriod
{
    public static function isOpen(): bool
    {
        $start = self::parse(config('shuport.demo_login.start_at'));
        $end = self::parse(config('shuport.demo_login.end_at'), true);

        if ($start === null || $end === null) {
            return false;
        }

        $now = CarbonImmutable::now('Asia/Tokyo');

        return $now->greaterThanOrEqualTo($start) && $now->lessThanOrEqualTo($end);
    }

    /**
     * 今日（日本時間）が期間の内側かどうかを、日単位で返す。
     * 体験用データの初期化（CR-05）のように、日ごとに動く処理の判定に使う。
     * どちらかが未設定のとき・日時として読めないときは期間の外とする。
     */
    public static function coversToday(?CarbonImmutable $today = null): bool
    {
        $start = self::parse(config('shuport.demo_login.start_at'));
        $end = self::parse(config('shuport.demo_login.end_at'), true);

        if ($start === null || $end === null) {
            return false;
        }

        $today ??= CarbonImmutable::now('Asia/Tokyo');
        $todayDay = $today->format('Y-m-d');

        return $todayDay >= $start->format('Y-m-d') && $todayDay <= $end->format('Y-m-d');
    }

    private static function parse(mixed $value, bool $dateOnlyAsEndOfDay = false): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $parsed = CarbonImmutable::parse($value, 'Asia/Tokyo');
        } catch (InvalidFormatException) {
            return null;
        }

        if ($dateOnlyAsEndOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1) {
            return $parsed->endOfDay();
        }

        return $parsed;
    }
}
