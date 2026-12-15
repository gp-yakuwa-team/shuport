<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/**
 * 既存企業の名寄せ（normalized_company_name）を作り直す。
 *
 * Company::normalizeName が DB定義書 v8 の方式に変わったため（PR #180）、
 * それより前に登録された企業の保存値を新しい方式にそろえる。
 * 作り直すと一意制約 (user_id, normalized_company_name) にぶつかる行は、
 * 落とさずに飛ばして、最後に件数と該当 id を知らせる。
 */
class RebuildNormalizedCompanyNamesCommand extends Command
{
    protected $signature = 'shuport:rebuild-normalized-company-names {--dry-run : 更新せず、対象の表示だけを行う}';

    protected $description = '既存企業の名寄せ（normalized_company_name）を今の方式で作り直す';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $companies = Company::query()->orderBy('id')->get();

        $planned = [];
        $skipped = [];
        $occupied = [];

        // 先に、新しい値が今の保存値と変わらない行のキーを占有済みにしておく
        foreach ($companies as $company) {
            $newName = Company::normalizeName($company->company_name);

            if ($newName === $company->normalized_company_name) {
                $occupied[$company->user_id.'|'.$newName] = true;
            }
        }

        foreach ($companies as $company) {
            $newName = Company::normalizeName($company->company_name);

            if ($newName === $company->normalized_company_name) {
                continue;
            }

            $key = $company->user_id.'|'.$newName;

            if (isset($occupied[$key])) {
                $skipped[] = $company;

                continue;
            }

            $occupied[$key] = true;
            $planned[] = [$company, $newName];
        }

        foreach ($planned as [$company, $newName]) {
            $this->line("id: {$company->id} / {$company->company_name} / {$company->normalized_company_name} → {$newName}");
        }

        $updated = 0;

        if (! $dryRun) {
            foreach ($planned as [$company, $newName]) {
                try {
                    $company->normalized_company_name = $newName;
                    $company->save();
                    $updated++;
                } catch (QueryException) {
                    $skipped[] = $company;
                }
            }
        }

        $this->info('対象: '.count($planned).'件');

        if ($dryRun) {
            $this->info('dry-run のため、更新はしていません。');
        } else {
            $this->info("更新: {$updated}件");
        }

        if ($skipped !== []) {
            $ids = implode(', ', array_map(static fn (Company $company): string => $company->id, $skipped));
            $this->warn('作り直すと重なるため飛ばした行: '.count($skipped)."件（id: {$ids}）");
        }

        return self::SUCCESS;
    }
}
