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
            'selection_status' => '書類選考中',
        ]);

        $others = [];
        foreach ([
            ['さくら食品株式会社', 'メーカー（食品・日用品・医薬品）', '書類選考中'],
            ['大和自動車工業株式会社', 'メーカー（機械・電機・自動車）', 'エントリー済み'],
            ['ひかり銀行', '金融（銀行・証券・保険）', '二次面接'],
            ['みやこ物流株式会社', '運輸・物流', '検討中'],
            ['みらいコンサルティング株式会社', 'コンサルティング', '最終面接'],
            ['グリーンメディカル株式会社', '医療・福祉', 'エントリー済み'],
            ['そら旅トラベル株式会社', 'ホテル・旅行・外食・レジャー', '書類選考中'],
            ['つばさ広告株式会社', '広告・出版・マスコミ', '検討中'],
            ['北辰化学工業株式会社', 'メーカー（素材・化学）', '内定'],
            ['あおぞらリテール株式会社', '小売・流通', '一次面接'],
            ['ひまわり電力株式会社', '電力・ガス・エネルギー', '検討中'],
            ['北斗建設株式会社', '建設・不動産', 'お見送り'],
            ['まなび舎株式会社', '人材・教育', 'エントリー済み'],
        ] as [$name, $industry, $status]) {
            $others[$name] = Company::create([
                'user_id' => $user->id,
                'company_name' => $name,
                'normalized_company_name' => Company::normalizeName($name),
                'industry' => $industry,
                'selection_status' => $status,
            ]);
        }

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

        Event::create([
            'user_id' => $user->id,
            'company_id' => $others['ひかり銀行']->id,
            'company_name' => $others['ひかり銀行']->company_name,
            'title' => '二次面接',
            'event_type' => '面接',
            'start_at' => $now->addDays(2)->setTime(10, 0),
            'end_at' => $now->addDays(2)->setTime(11, 0),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $others['そら旅トラベル株式会社']->id,
            'company_name' => $others['そら旅トラベル株式会社']->company_name,
            'title' => '会社説明会',
            'event_type' => '説明会',
            'start_at' => $now->addDays(4)->setTime(14, 0),
            'end_at' => $now->addDays(4)->setTime(15, 30),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $others['みらいコンサルティング株式会社']->id,
            'company_name' => $others['みらいコンサルティング株式会社']->company_name,
            'title' => '最終面接',
            'event_type' => '面接',
            'start_at' => $now->addDays(6)->setTime(15, 0),
            'end_at' => $now->addDays(6)->setTime(16, 0),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $others['あおぞらリテール株式会社']->id,
            'company_name' => $others['あおぞらリテール株式会社']->company_name,
            'title' => 'ES締切',
            'event_type' => 'ES締切',
            'start_at' => $now->addDays(7)->setTime(23, 59, 59),
        ]);

        Event::create([
            'user_id' => $user->id,
            'company_id' => $others['北辰化学工業株式会社']->id,
            'company_name' => $others['北辰化学工業株式会社']->company_name,
            'title' => '内定者懇談会',
            'event_type' => 'その他',
            'start_at' => $now->addDays(9)->setTime(13, 0),
            'end_at' => $now->addDays(9)->setTime(14, 30),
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

        Task::create([
            'user_id' => $user->id,
            'company_id' => $others['ひかり銀行']->id,
            'title' => '二次面接の準備をする',
            'due_date' => $now->addDays(2)->format('Y-m-d'),
            'is_done' => false,
        ]);

        Task::create([
            'user_id' => $user->id,
            'company_id' => $others['北辰化学工業株式会社']->id,
            'title' => '内定承諾書を提出する',
            'due_date' => $now->addDays(8)->format('Y-m-d'),
            'is_done' => false,
        ]);
    }
}
