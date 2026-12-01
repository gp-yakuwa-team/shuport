<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * API-15 マイページ取得: マイページ（No.4）の内容を返す。
     */
    public function show(Request $request): JsonResponse
    {
        $profile = UserProfile::query()->find($request->user()->id);

        return response()->json(['data' => ($profile ?? new UserProfile)->toApiArray()]);
    }

    /**
     * API-16 マイページ保存: 学歴、必須・任意項目、資格、補足項目を保存する。
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $hasQualifications = $validated['has_qualifications'] ?? null;
        if ($hasQualifications !== null) {
            $hasQualifications = (bool) $hasQualifications;
        }

        $data = [
            'academic_background' => $validated['academic_background'] ?? null,
            'has_qualifications' => $hasQualifications,
            'qualifications' => $validated['qualifications'] ?? null,
            'self_pr' => $validated['self_pr'] ?? null,
            'gakuchika' => $validated['gakuchika'] ?? null,
            'strengths' => $validated['strengths'] ?? null,
            'weaknesses' => $validated['weaknesses'] ?? null,
            'extracurricular' => $validated['extracurricular'] ?? null,
            'club_circle' => $validated['club_circle'] ?? null,
            'hobbies_skills' => $validated['hobbies_skills'] ?? null,
            'links' => $validated['links'] ?? null,
            'free_entries' => $validated['free_entries'] ?? null,
        ];

        if ($hasQualifications === false) {
            $data['qualifications'] = [];
        }

        $profile = UserProfile::query()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $data
        );

        return response()->json(['data' => $profile->toApiArray()]);
    }
}
