<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MemberProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

final class MemberProfile extends Model
{
    /** @use HasFactory<MemberProfileFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'slug',
        'display_name',
        'headline',
        'bio',
        'avatar_path',
        'cover_path',
        'city',
        'country',
        'timezone',
        'languages',
        'sectors',
        'supply_chain_roles',
        'seeking_kinds',
        'seeking_summary',
        'offering_summary',
        'services',
        'portfolio',
        'website',
        'linkedin_url',
        'public_email',
        'organisation_name',
        'organisation_role',
        'organisation_size',
        'organisation_website',
        'visibility',
        'open_to_collaboration',
        'completeness',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'sectors' => 'array',
            'supply_chain_roles' => 'array',
            'seeking_kinds' => 'array',
            'services' => 'array',
            'portfolio' => 'array',
            'open_to_collaboration' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Directory search keeps one trigram-indexed column (member_profiles.search_text) so that
     * `search_text ILIKE '%q%'` can use a single GIN index. Fields are newline-separated so a
     * term never matches across two fields, exactly like the former per-column OR.
     */
    public const SEARCH_SEPARATOR = "\n";

    protected static function booted(): void
    {
        self::saving(function (self $profile): void {
            $profile->search_text = self::searchTextFor($profile, $profile->user?->name);
        });
    }

    public static function searchTextFor(self $profile, ?string $userName): string
    {
        return implode(self::SEARCH_SEPARATOR, [
            (string) $profile->display_name,
            (string) $userName,
            (string) $profile->headline,
            (string) $profile->organisation_name,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path !== null && $this->avatar_path !== ''
            ? Storage::disk((string) config('filesystems.avatars_disk', 'public'))->url($this->avatar_path)
            : null;
    }
}
