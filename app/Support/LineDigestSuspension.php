<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * LINE 通知（ダイジェスト）の停止状態（詳細設計書 v6 付録A API-14・35）。
 * app_states の line_digest_suspension 行から判定する。値は
 * {"suspended": bool, "resume_on": "YYYY-MM-01"|null} の形（DB定義書 v8）。
 * 停止中で、再開日がある場合は今日が再開日より前の間だけ停止扱いにする。
 * 行が無い・値が壊れている場合は停止していないものとして扱う。
 */
class LineDigestSuspension
{
    public static function isSuspended(): bool
    {
        $row = DB::table('app_states')
            ->where('key', 'line_digest_suspension')
            ->first();

        if ($row === null) {
            return false;
        }

        $value = is_string($row->value) ? json_decode($row->value, true) : $row->value;

        if (! is_array($value) || empty($value['suspended'])) {
            return false;
        }

        $resumeOn = $value['resume_on'] ?? null;

        if (! is_string($resumeOn) || $resumeOn === '') {
            return true;
        }

        $today = CarbonImmutable::now('Asia/Tokyo')->format('Y-m-d');

        return $today < $resumeOn;
    }
}
