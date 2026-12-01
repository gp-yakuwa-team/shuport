<?php

namespace App\Models;

use App\Models\Concerns\FormatsDatesForApi;
use Illuminate\Database\Eloquent\Model;

/**
 * マイページ（DB定義書 v7 user_profiles）。
 * jsonb の列は配列として扱う。
 */
class UserProfile extends Model
{
    use FormatsDatesForApi;

    /** @var list<string> */
    public const LINK_KINDS = [
        'GitHub',
        'ポートフォリオ',
        'Qiita',
        'X',
        'その他',
    ];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_background' => 'array',
            'has_qualifications' => 'boolean',
            'qualifications' => 'array',
            'links' => 'array',
            'free_entries' => 'array',
        ];
    }

    /**
     * API-15 の data の形に整える。未入力は null、配列は空配列で返す。
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $academicBackground = is_array($this->academic_background) ? $this->academic_background : [];
        $qualifications = $this->has_qualifications === false
            ? []
            : (is_array($this->qualifications) ? $this->qualifications : []);
        $links = is_array($this->links) ? $this->links : [];
        $freeEntries = is_array($this->free_entries) ? $this->free_entries : [];

        return [
            'academic_background' => array_map(
                static fn (mixed $item): array => [
                    'school_name' => is_array($item) ? ($item['school_name'] ?? null) : null,
                    'department' => is_array($item) ? ($item['department'] ?? null) : null,
                    'enrollment_ym' => is_array($item) ? ($item['enrollment_ym'] ?? null) : null,
                    'graduation_ym' => is_array($item) ? ($item['graduation_ym'] ?? null) : null,
                ],
                $academicBackground
            ),
            'has_qualifications' => $this->has_qualifications,
            'qualifications' => array_map(
                static fn (mixed $item): array => [
                    'name' => is_array($item) ? ($item['name'] ?? null) : null,
                    'acquired_ym' => is_array($item) ? ($item['acquired_ym'] ?? null) : null,
                ],
                $qualifications
            ),
            'self_pr' => $this->self_pr,
            'gakuchika' => $this->gakuchika,
            'strengths' => $this->strengths,
            'weaknesses' => $this->weaknesses,
            'extracurricular' => $this->extracurricular,
            'club_circle' => $this->club_circle,
            'hobbies_skills' => $this->hobbies_skills,
            'links' => array_map(
                static fn (mixed $item): array => [
                    'kind' => is_array($item) ? ($item['kind'] ?? null) : null,
                    'url' => is_array($item) ? ($item['url'] ?? null) : null,
                ],
                $links
            ),
            'free_entries' => array_map(
                static fn (mixed $item): array => [
                    'title' => is_array($item) ? ($item['title'] ?? null) : null,
                    'content' => is_array($item) ? ($item['content'] ?? null) : null,
                ],
                $freeEntries
            ),
        ];
    }
}
