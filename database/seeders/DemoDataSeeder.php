<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * 体験用データ（CR-05（仮）・決定29）。
 *
 * 体験用アカウント（is_demo = true）のデータを初期状態へ戻す。
 * 企業を消すと ES・予定・タスク・採用サイトログイン情報・選考ステータスの履歴は
 * 外部キーの連鎖削除で一緒に消える。企業に紐づかない予定・タスクとマイページは
 * 利用者単位で消す。AI の利用記録（ai_usage_logs）は消さない。
 * 日付は実行日からの相対で入れるため、開場の前でも予定と締切が新しく見える。
 * 単独で実行しても同じ初期状態になる（入れ直し）。
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now('Asia/Tokyo');

        User::query()->where('is_demo', true)->each(function (User $user) use ($now): void {
            $this->resetUser($user);
            $this->seedUser($user, $now);
        });
    }

    private function resetUser(User $user): void
    {
        Event::query()->where('user_id', $user->id)->delete();
        Task::query()->where('user_id', $user->id)->delete();
        Company::query()->where('user_id', $user->id)->delete();
        UserProfile::query()->where('user_id', $user->id)->delete();
    }

    private function seedUser(User $user, CarbonImmutable $now): void
    {
        UserProfile::create([
            'user_id' => $user->id,
            'academic_background' => [
                [
                    'school_name' => 'サンプル大学',
                    'department' => '経済学部 経済学科',
                    'enrollment_ym' => '2023-04',
                    'graduation_ym' => '2027-03',
                ],
            ],
            'self_pr' => 'ゼミでは地域の商店街と協力した販売促進の企画を担当し、売上前年比120%を達成しました。',
            'gakuchika' => '飲食店のアルバイトで新人教育を任され、接客マニュアルを整備して教育期間を短縮しました。',
            'strengths' => '計画を立てて最後までやり切ること',
            'weaknesses' => '慎重になりすぎて初動が遅れること',
        ]);

        $aoi = Company::create([
            'user_id' => $user->id,
            'company_name' => 'アオイ商事株式会社',
            'normalized_company_name' => Company::normalizeName('アオイ商事株式会社'),
            'industry' => '商社',
            'selection_status' => '一次面接',
        ]);

        $nextDesign = Company::create([
            'user_id' => $user->id,
            'company_name' => 'ネクストデザイン株式会社',
            'normalized_company_name' => Company::normalizeName('ネクストデザイン株式会社'),
            'industry' => 'IT・ソフトウェア・通信',
            'selection_status' => '検討中',
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $aoi->id,
            'company_name' => $aoi->company_name,
            'title' => '一次面接',
            'event_type' => '面接',
            'start_at' => $now->addDays(3)->setTime(13, 0),
            'end_at' => $now->addDays(3)->setTime(14, 0),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $aoi->id,
            'company_name' => $aoi->company_name,
            'title' => 'ES締切',
            'event_type' => 'ES締切',
            'start_at' => $now->addDays(5)->setTime(23, 59, 59),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $nextDesign->id,
            'company_name' => $nextDesign->company_name,
            'title' => '会社説明会',
            'event_type' => '説明会',
            'start_at' => $now->addDays(7)->setTime(10, 0),
            'end_at' => $now->addDays(7)->setTime(11, 30),
        ]);

        Task::create([
            'user_id' => $user->id,
            'company_id' => $aoi->id,
            'title' => 'ESを提出する',
            'due_date' => $now->addDays(5)->format('Y-m-d'),
            'is_done' => false,
        ]);

        Task::create([
            'user_id' => $user->id,
            'company_id' => null,
            'title' => 'ネクストデザインの企業研究をする',
            'due_date' => $now->addDays(2)->format('Y-m-d'),
            'is_done' => false,
        ]);
    }
}
