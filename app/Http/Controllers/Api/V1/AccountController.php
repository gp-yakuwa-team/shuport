<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiJob;
use App\Models\Company;
use App\Support\ErrorRecorder;
use App\Support\ProblemDetails;
use App\Support\Supabase\AdminClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    /**
     * API-38 退会: セッションの追加確認（API-22・23 と同じ）の対象。deleted_accounts を作り、ジョブを消し、Supabase の管理用 API で利用者を物理削除する。成功時は 204 No Content。体験用アカウントは 403。
     * deleted_accounts には利用者 ID のハッシュだけを残す（詳細設計書 v6 付録A）。
     * 利用者に紐づくデータは、auth.users の削除に連鎖して消える（ON DELETE CASCADE）。
     * 管理用 API で削除できなかった場合は、退会が完了していないため 500 を返し、
     * 先に作った削除の記録は取り消す。
     */
    public function destroy(Request $request, AdminClient $admin): JsonResponse
    {
        $user = $request->user();
        $userIdHash = hash('sha256', $user->id);

        DB::transaction(function () use ($user, $userIdHash) {
            DB::table('deleted_accounts')->insert([
                'user_id_hash' => $userIdHash,
                'deleted_at' => now(),
            ]);

            $companyIds = Company::query()
                ->where('user_id', $user->id)
                ->pluck('id');

            AiJob::query()
                ->whereIn('company_id', $companyIds)
                ->delete();
        });

        if (! $admin->deleteUser($user->id)) {
            DB::table('deleted_accounts')->where('user_id_hash', $userIdHash)->delete();

            ErrorRecorder::record(new \RuntimeException('supabase_admin_delete_failed'), '外部サービス', 'api.account.destroy');

            return ProblemDetails::response(500, 'サーバーエラーが発生しました。時間をおいて再度お試しください。', $request);
        }

        return response()->json(null, 204);
    }
}
