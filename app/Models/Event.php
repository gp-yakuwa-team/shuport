<?php

namespace App\Models;

use App\Models\Concerns\FormatsDatesForApi;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 予定（DB定義書 v7 events）。
 * 種別は確定4種（DB のチェック制約と同じ）。company_name は企業未選択時の
 * 自由入力の控えで、企業が紐づく場合は企業の現在の名前を優先して返す。
 */
class Event extends Model
{
    use FormatsDatesForApi;
    use HasUuids;

    /** @var list<string> */
    public const TYPES = [
        '面接',
        'ES締切',
        '説明会',
        'その他',
    ];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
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
     * 表示用の企業名。紐づく企業があればその名前、なければ自由入力の控え。
     */
    public function displayCompanyName(): ?string
    {
        return $this->company?->company_name ?? $this->company_name;
    }

    /**
     * API-28 の要素の形（日時・日付は FormatsDatesForApi の形）。
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $attrs = $this->toArray();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'event_type' => $this->event_type,
            'start_at' => $attrs['start_at'],
            'end_at' => $attrs['end_at'],
            'company_id' => $this->company_id,
            'company_name' => $this->displayCompanyName(),
            'meeting_url' => $this->meeting_url,
            'memo' => $this->memo,
        ];
    }
}
