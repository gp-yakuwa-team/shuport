<?php

namespace App\Models;

use App\Models\Concerns\FormatsDatesForApi;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * タスク（DB定義書 v7 tasks）。
 * 企業名は持たず、紐づく企業から出す（詳細設計書 v6 付録A API-32）。
 */
class Task extends Model
{
    use FormatsDatesForApi;
    use HasUuids;

    protected $guarded = [];

    /**
     * DB の既定値（is_done = false）と同じ値を、作った直後のモデルでも持つ。
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_done' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'is_done' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * API-32 の要素の形。
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $attrs = $this->toArray();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'due_date' => $attrs['due_date'],
            'is_done' => $this->is_done,
            'company_id' => $this->company_id,
            'company_name' => $this->company?->company_name,
        ];
    }
}
