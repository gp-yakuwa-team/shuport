<?php

namespace Tests\Unit;

use App\Models\UserProfile;
use App\Support\EsPdfProfileLines;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ES の PDF に出すマイページの学歴・資格の行（画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1）。
 */
class EsPdfProfileLinesTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function profile(array $attributes): UserProfile
    {
        return (new UserProfile)->forceFill($attributes);
    }

    public function test_graduation_before_output_month_is_graduated_and_same_or_later_is_expected(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $profile = $this->profile(['academic_background' => [
            ['school_name' => 'A大学', 'graduation_ym' => '2026-11'],
            ['school_name' => 'B大学', 'graduation_ym' => '2026-12'],
            ['school_name' => 'C大学', 'graduation_ym' => '2027-03'],
        ]]);

        $this->assertSame([
            '2026年11月　A大学 卒業',
            '2026年12月　B大学 卒業見込',
            '2027年3月　C大学 卒業見込',
        ], (new EsPdfProfileLines)->education($profile));
    }

    public function test_education_skips_empty_items(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $profile = $this->profile(['academic_background' => [
            'not-an-array',
            ['school_name' => '  ', 'department' => '', 'graduation_ym' => '2020-03'],
            ['school_name' => 'テスト大学', 'department' => '  ', 'enrollment_ym' => '2022-04', 'graduation_ym' => ''],
            ['school_name' => 'テスト大学', 'department' => '文学部', 'enrollment_ym' => 'abc', 'graduation_ym' => '2020-03'],
        ]]);

        // 学校名・学部学科が空の件は出さない。卒業年月が空なら卒業の行を出さない。年月が読めないときは年月を付けない
        $this->assertSame([
            '2022年4月　テスト大学 入学',
            'テスト大学 文学部 入学',
            '2020年3月　テスト大学 文学部 卒業',
        ], (new EsPdfProfileLines)->education($profile));
    }

    public function test_qualifications_are_shown_only_when_has_qualifications_is_true(): void
    {
        $entries = [
            ['name' => '普通自動車第一種運転免許', 'acquired_ym' => '2023-08'],
            ['name' => '', 'acquired_ym' => '2024-01'],
            ['name' => '秘書検定2級', 'acquired_ym' => null],
        ];
        $lines = new EsPdfProfileLines;

        $this->assertSame([
            '2023年8月　普通自動車第一種運転免許',
            '秘書検定2級',
        ], $lines->qualifications($this->profile(['has_qualifications' => true, 'qualifications' => $entries])));
        $this->assertSame([], $lines->qualifications($this->profile(['has_qualifications' => false, 'qualifications' => $entries])));
        $this->assertSame([], $lines->qualifications($this->profile(['has_qualifications' => null, 'qualifications' => $entries])));
    }

    public function test_no_profile_returns_no_lines(): void
    {
        $lines = new EsPdfProfileLines;

        $this->assertSame([], $lines->education(null));
        $this->assertSame([], $lines->qualifications(null));
        $this->assertSame([], $lines->education($this->profile(['academic_background' => null])));
    }
}
