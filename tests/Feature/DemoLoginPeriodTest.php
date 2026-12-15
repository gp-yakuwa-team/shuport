<?php

namespace Tests\Feature;

use App\Support\DemoLoginPeriod;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * 体験用ログインを使える期間の判定（詳細設計書 v6 付録A API-39：
 * 開始以上・終了以下、どちらかが未設定なら期間の外）。
 */
class DemoLoginPeriodTest extends TestCase
{
    private function setPeriod(?string $start, ?string $end): void
    {
        config([
            'shuport.demo_login.start_at' => $start,
            'shuport.demo_login.end_at' => $end,
        ]);
    }

    private function travelToJst(string $datetime): void
    {
        $this->travelTo(CarbonImmutable::parse($datetime, 'Asia/Tokyo'));
    }

    public function test_closed_when_both_are_unset(): void
    {
        $this->setPeriod(null, null);

        $this->assertFalse(DemoLoginPeriod::isOpen());
    }

    public function test_closed_when_either_is_unset(): void
    {
        $this->travelToJst('2026-12-05 12:00:00');

        $this->setPeriod('2026-12-01 00:00:00', null);
        $this->assertFalse(DemoLoginPeriod::isOpen());

        $this->setPeriod(null, '2026-12-31 23:59:59');
        $this->assertFalse(DemoLoginPeriod::isOpen());

        $this->setPeriod('', '2026-12-31 23:59:59');
        $this->assertFalse(DemoLoginPeriod::isOpen());
    }

    public function test_open_within_the_period(): void
    {
        $this->setPeriod('2026-12-01 09:00:00', '2026-12-03 18:00:00');
        $this->travelToJst('2026-12-02 12:00:00');

        $this->assertTrue(DemoLoginPeriod::isOpen());
    }

    public function test_start_and_end_are_inclusive(): void
    {
        $this->setPeriod('2026-12-01 09:00:00', '2026-12-03 18:00:00');

        $this->travelToJst('2026-12-01 09:00:00');
        $this->assertTrue(DemoLoginPeriod::isOpen());

        $this->travelToJst('2026-12-03 18:00:00');
        $this->assertTrue(DemoLoginPeriod::isOpen());
    }

    public function test_closed_before_start_and_after_end(): void
    {
        $this->setPeriod('2026-12-01 09:00:00', '2026-12-03 18:00:00');

        $this->travelToJst('2026-12-01 08:59:59');
        $this->assertFalse(DemoLoginPeriod::isOpen());

        $this->travelToJst('2026-12-03 18:00:01');
        $this->assertFalse(DemoLoginPeriod::isOpen());
    }

    /**
     * オフセットのない日時は日本時間として読む（決定20）。
     * UTC で 00:00 は JST の 09:00 なので、開始ちょうどになる。
     */
    public function test_datetime_without_offset_is_read_as_jst(): void
    {
        $this->setPeriod('2026-12-01 09:00:00', '2026-12-01 10:00:00');

        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC'));
        $this->assertTrue(DemoLoginPeriod::isOpen());

        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:59:59', 'UTC'));
        $this->assertFalse(DemoLoginPeriod::isOpen());
    }

    /**
     * 終了の値が日付だけのときは、その日の終わりまで期間の中とする。
     * 開始の値が日付だけのときは、その日の 0:00 からとする。
     */
    public function test_date_only_end_covers_the_whole_last_day(): void
    {
        $this->setPeriod('2026-12-02', '2026-12-18');

        $this->travelToJst('2026-12-02 00:00:00');
        $this->assertTrue(DemoLoginPeriod::isOpen());

        $this->travelToJst('2026-12-18 12:00:00');
        $this->assertTrue(DemoLoginPeriod::isOpen());

        $this->travelToJst('2026-12-18 23:59:59');
        $this->assertTrue(DemoLoginPeriod::isOpen());

        $this->travelToJst('2026-12-19 00:00:00');
        $this->assertFalse(DemoLoginPeriod::isOpen());
    }

    public function test_closed_when_value_cannot_be_read(): void
    {
        $this->travelToJst('2026-12-02 12:00:00');
        $this->setPeriod('not-a-date', '2026-12-31 23:59:59');

        $this->assertFalse(DemoLoginPeriod::isOpen());
    }
}
