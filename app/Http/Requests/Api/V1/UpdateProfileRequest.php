<?php

namespace App\Http\Requests\Api\V1;

use App\Models\UserProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $yearMonth = 'regex:/^\d{4}-(0[1-9]|1[0-2])$/';

        return [
            'academic_background' => ['nullable', 'array'],
            'academic_background.*' => ['array'],
            'academic_background.*.school_name' => ['nullable', 'string', 'max:50'],
            'academic_background.*.department' => ['nullable', 'string', 'max:50'],
            'academic_background.*.enrollment_ym' => ['nullable', 'string', $yearMonth],
            'academic_background.*.graduation_ym' => ['nullable', 'string', $yearMonth],

            'has_qualifications' => ['nullable', 'boolean'],
            'qualifications' => ['nullable', 'array'],
            'qualifications.*' => ['array'],
            'qualifications.*.name' => ['nullable', 'string', 'max:40'],
            'qualifications.*.acquired_ym' => ['nullable', 'string', $yearMonth],

            'self_pr' => ['nullable', 'string', 'max:1000'],
            'gakuchika' => ['nullable', 'string', 'max:1000'],
            'strengths' => ['nullable', 'string', 'max:1000'],
            'weaknesses' => ['nullable', 'string', 'max:1000'],
            'extracurricular' => ['nullable', 'string', 'max:1000'],
            'club_circle' => ['nullable', 'string', 'max:1000'],
            'hobbies_skills' => ['nullable', 'string', 'max:200'],

            'links' => ['nullable', 'array', 'max:5'],
            'links.*' => ['array'],
            'links.*.kind' => ['nullable', 'string', Rule::in(UserProfile::LINK_KINDS)],
            'links.*.url' => ['nullable', 'string', 'regex:/^https?:\/\//'],

            'free_entries' => ['nullable', 'array', 'max:5'],
            'free_entries.*' => ['array'],
            'free_entries.*.title' => ['nullable', 'string', 'max:50'],
            'free_entries.*.content' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
