<?php

namespace App\Http\Requests\Api\V1;

use App\Models\EsAnswer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateEntrySheetRequest extends FormRequest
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
        return [
            'title' => ['required', 'string', 'max:50'],
            'questions' => ['required', 'array', 'min:1', 'max:30'],
            'questions.*.id' => ['present', 'nullable', 'uuid'],
            'questions.*.type' => ['required', 'string', 'in:'.implode(',', array_keys(EsAnswer::ITEM_TYPES))],
            'questions.*.question_text' => ['required', 'string', 'max:500'],
            'questions.*.answer' => ['nullable', 'string'],
            'questions.*.ai_draft' => ['nullable', 'string'],
            'questions.*.max_chars' => ['required', 'integer', 'min:1', 'max:2000'],
            'questions.*.order' => ['required', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $questions = $this->input('questions');

            if (! is_array($questions)) {
                return;
            }

            $orders = collect($questions)->pluck('order');

            if ($orders->count() !== $orders->unique()->count()) {
                $validator->errors()->add('questions', '設問の順序（order）が重複しています');
            }

            $ids = collect($questions)
                ->pluck('id')
                ->filter(fn (mixed $id): bool => $id !== null);

            if ($ids->count() !== $ids->unique()->count()) {
                $validator->errors()->add('questions', '設問IDが重複しています');
            }
        });
    }
}
