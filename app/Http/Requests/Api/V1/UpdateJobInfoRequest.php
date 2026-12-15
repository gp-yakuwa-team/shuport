<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJobInfoRequest extends FormRequest
{
    /**
     * 認証は B3・B4 の認証基盤で確かめる。
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * API-43 募集要項保存（2026年12月8日 決定B。詳細設計書 付録A への追記待ち）。
     * 募集要項は任意・5,000字以内（No.6 の StoreCompanyRequest と同じ上限）。
     * 空文字・null・項目なしは、コントローラで null にして保存する（削除）。
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'job_info_text' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
