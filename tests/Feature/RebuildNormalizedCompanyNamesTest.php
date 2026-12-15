<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * shuport:rebuild-normalized-company-names の検証。
 * 旧方式（trim のみ）で保存された normalized_company_name を、
 * 今の Company::normalizeName（DB定義書 v8 の方式）で作り直す。
 * 表は SQLite に必要最小限だけ作る（既存テストと同じ作法）。
 */
class RebuildNormalizedCompanyNamesTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('company_name');
            $table->string('normalized_company_name');
            $table->string('industry');
            $table->text('job_info_text')->nullable();
            $table->string('selection_status')->default('検討中');
            $table->timestamps();
            $table->unique(['user_id', 'normalized_company_name']);
        });

        $this->userId = (string) Str::uuid();
        $this->otherUserId = (string) Str::uuid();
    }

    private function makeCompany(string $userId, string $companyName, string $normalizedName): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => $companyName,
            'normalized_company_name' => $normalizedName,
            'industry' => 'その他',
            'selection_status' => '検討中',
        ]);
    }

    public function test_rebuilds_old_style_values(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト', '株式会社テスト');
        $alreadyNew = $this->makeCompany($this->userId, 'サンプル商事', 'サンプル商事');

        $this->artisan('shuport:rebuild-normalized-company-names')->assertExitCode(0);

        $this->assertSame('テスト', $company->fresh()->normalized_company_name);
        $this->assertSame('サンプル商事', $alreadyNew->fresh()->normalized_company_name);
    }

    public function test_dry_run_does_not_update(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト', '株式会社テスト');

        $this->artisan('shuport:rebuild-normalized-company-names', ['--dry-run' => true])
            ->expectsOutputToContain('対象: 1件')
            ->assertExitCode(0);

        $this->assertSame('株式会社テスト', $company->fresh()->normalized_company_name);
    }

    public function test_skips_rows_that_would_collide_with_an_existing_name(): void
    {
        $old = $this->makeCompany($this->userId, '株式会社テスト', '株式会社テスト');
        $existing = $this->makeCompany($this->userId, 'テスト', 'テスト');

        $this->artisan('shuport:rebuild-normalized-company-names')
            ->expectsOutputToContain('飛ばした行: 1件')
            ->assertExitCode(0);

        // 既にある行に合わせて飛ばし、保存値は変えない
        $this->assertSame('株式会社テスト', $old->fresh()->normalized_company_name);
        $this->assertSame('テスト', $existing->fresh()->normalized_company_name);
    }

    public function test_skips_later_row_when_two_old_rows_collide_with_each_other(): void
    {
        $first = $this->makeCompany($this->userId, '株式会社テスト', '株式会社テスト');
        $second = $this->makeCompany($this->userId, 'テスト株式会社', 'テスト株式会社');

        $this->artisan('shuport:rebuild-normalized-company-names')
            ->expectsOutputToContain('飛ばした行: 1件')
            ->assertExitCode(0);

        // id の昇順で先に処理した行だけが作り直される
        $ordered = collect([$first, $second])->sortBy('id')->values();
        $this->assertSame('テスト', $ordered[0]->fresh()->normalized_company_name);
        $this->assertSame($ordered[1]->company_name, $ordered[1]->fresh()->normalized_company_name);
    }

    public function test_same_name_for_different_users_does_not_collide(): void
    {
        $mine = $this->makeCompany($this->userId, '株式会社テスト', '株式会社テスト');
        $theirs = $this->makeCompany($this->otherUserId, '株式会社テスト', '株式会社テスト');

        $this->artisan('shuport:rebuild-normalized-company-names')->assertExitCode(0);

        $this->assertSame('テスト', $mine->fresh()->normalized_company_name);
        $this->assertSame('テスト', $theirs->fresh()->normalized_company_name);
    }
}
