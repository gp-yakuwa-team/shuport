<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * 体験用ログインを使える期間（DEMO_LOGIN_START_AT〜DEMO_LOGIN_END_AT、JST）の判定。
 * ログイン画面（No.1）の体験用ログイン枠を出すかどうかに使う。期間の値は API-39 と同じ
 * config('shuport.demo_login') を読む。
 * 今の時刻が開始以上・終了以下なら期間の中とする。どちらかが未設定のときは
 * 期間の外とする（詳細設計書 v6 付録A API-39）。日時として読めない値も期間の外とする。
 * オフセットのない日時は日本時間として読む（決定20）。
 */
class DemoLoginPeriod
{
    public static function isOpen(): bool
    {
        $start = self::parse(config('shuport.demo_login.start_at'));
        $end = self::parse(config('shuport.demo_login.end_at'));

        if ($start === null || $end === null) {
            return false;
        }

        $now = CarbonImmutable::now('Asia/Tokyo');

        return $now->greaterThanOrEqualTo($start) && $now->lessThanOrEqualTo($end);
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Asia/Tokyo');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
