<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Company;
use App\Support\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait ResolvesOwnCompany
{
    /**
     * company_id が指す自分の企業を返す。指定が無ければ null、
     * 他人の企業・存在しない企業は 404 の problem+json。
     */
    private function resolveCompany(Request $request, ?string $companyId): Company|JsonResponse|null
    {
        if ($companyId === null) {
            return null;
        }

        $company = Company::query()
            ->where('user_id', $request->user()->id)
            ->find($companyId);

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        return $company;
    }
}
