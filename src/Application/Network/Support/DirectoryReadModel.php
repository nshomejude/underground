<?php

declare(strict_types=1);

namespace Application\Network\Support;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Shared\Persistence\CaseInsensitiveLike;

/**
 * Read-side query building for the member directory. "Listed" mirrors
 * NetworkAccessPolicy::canBeListed() but runs in SQL so it scales: verified
 * email, an approved membership, an approved unexpired identity verification
 * and a profile that is not hidden.
 */
final class DirectoryReadModel
{
    private const COUNTRIES_TTL_SECONDS = 600;

    /** @return Builder<MemberProfile> */
    public function listed(): Builder
    {
        return MemberProfile::query()
            ->whereNotNull('member_profiles.slug')
            ->where('member_profiles.visibility', '!=', 'hidden')
            ->whereHas('user', function (Builder $user): void {
                $user->whereNotNull('users.email_verified_at')
                    ->whereExists(fn ($q) => $this->approvedApplication($q))
                    ->whereExists(function ($q): void {
                        $q->select(DB::raw(1))->from('identity_verifications as iv')
                            ->whereColumn('iv.user_id', 'users.id')
                            ->where('iv.status', 'approved')
                            ->where(fn ($w) => $w->whereNull('iv.expires_at')->orWhere('iv.expires_at', '>', now()));
                    });
            });
    }

    /**
     * Listed members as seen by the viewer: not themselves, no blocked pairs.
     *
     * @return Builder<MemberProfile>
     */
    public function listedFor(int $viewerId): Builder
    {
        return $this->listed()
            ->where('member_profiles.user_id', '!=', $viewerId)
            ->whereNotExists(function ($q) use ($viewerId): void {
                $q->select(DB::raw(1))->from('connections as bc')
                    ->where('bc.status', 'blocked')
                    ->where(function ($w) use ($viewerId): void {
                        $w->where(fn ($x) => $x->where('bc.requester_id', $viewerId)->whereColumn('bc.addressee_id', 'member_profiles.user_id'))
                            ->orWhere(fn ($x) => $x->where('bc.addressee_id', $viewerId)->whereColumn('bc.requester_id', 'member_profiles.user_id'));
                    });
            });
    }

    /**
     * @param  Builder<MemberProfile>  $query
     * @param  array<string, mixed>  $f
     * @return Builder<MemberProfile>
     */
    public function applyFilters(Builder $query, array $f): Builder
    {
        if (($f['q'] ?? '') !== '') {
            $like = CaseInsensitiveLike::contains((string) $f['q']);
            $op = CaseInsensitiveLike::operator();
            // One trigram-indexed column (display name, user name, headline, organisation;
            // see MemberProfile::searchTextFor) instead of an OR the planner could not index.
            $query->where('member_profiles.search_text', $op, $like);
        }

        if (! empty($f['sector'])) {
            $query->where(function (Builder $w) use ($f): void {
                foreach ((array) $f['sector'] as $slug) {
                    $w->orWhereJsonContains('member_profiles.sectors', $slug);
                }
            });
        }

        if (($f['role'] ?? '') !== '') {
            $query->whereJsonContains('member_profiles.supply_chain_roles', $f['role']);
        }

        if (($f['country'] ?? '') !== '') {
            $query->where('member_profiles.country', $f['country']);
        }

        if (! empty($f['open'])) {
            $query->where('member_profiles.open_to_collaboration', true);
        }

        if (($f['tier'] ?? '') !== '') {
            $query->whereHas('user', fn (Builder $u) => $u->whereExists(fn ($q) => $this->approvedApplication($q, (string) $f['tier'])));
        }

        if (! empty($f['company'])) {
            $query->whereHas('user', fn (Builder $u) => $u->whereExists(function ($q): void {
                $q->select(DB::raw(1))->from('company_verifications as cv')
                    ->whereColumn('cv.user_id', 'users.id')
                    ->where('cv.status', 'approved')
                    ->where(fn ($w) => $w->whereNull('cv.expires_at')->orWhere('cv.expires_at', '>', now()));
            }));
        }

        return $query;
    }

    /** Correlated "has an approved membership (optionally of this tier)" subquery on users. */
    private function approvedApplication($q, ?string $tierSlug = null): void
    {
        $q->select(DB::raw(1))->from('membership_applications as ma')
            ->whereColumn('ma.email', 'users.email')
            ->where('ma.status', 'approved');

        if ($tierSlug !== null) {
            $q->whereExists(fn ($t) => $t->select(DB::raw(1))->from('membership_tiers as mt')
                ->whereColumn('mt.id', 'ma.tier_id')->where('mt.slug', $tierSlug));
        }
    }

    /**
     * Tier slug per user id (latest approved application wins), one query.
     *
     * @param  iterable<int, User>  $users
     * @return array<int, string>
     */
    public function tierSlugs(iterable $users): array
    {
        $emails = [];
        foreach ($users as $u) {
            $emails[$u->id] = mb_strtolower($u->email);
        }
        if ($emails === []) {
            return [];
        }

        $rows = DB::table('membership_applications as ma')
            ->join('membership_tiers as mt', 'mt.id', '=', 'ma.tier_id')
            ->where('ma.status', 'approved')
            ->whereIn('ma.email', array_values($emails))
            ->orderBy('ma.submitted_at')
            ->get(['ma.email', 'mt.slug']);

        $byEmail = [];
        foreach ($rows as $r) {
            $byEmail[$r->email] = $r->slug;
        }

        $out = [];
        foreach ($emails as $id => $email) {
            if (isset($byEmail[$email])) {
                $out[$id] = $byEmail[$email];
            }
        }

        return $out;
    }

    /** @return array<string, string> slug => display name */
    public function tierNames(): array
    {
        return DB::table('membership_tiers')->pluck('name', 'slug')->all();
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, true>
     */
    public function companyVerified(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('company_verifications')
            ->whereIn('user_id', $userIds)->where('status', 'approved')
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('user_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** @return list<string> distinct countries of listed members, for the filter. */
    public function countries(): array
    {
        // A full scan of the listed set (0.3-0.7 s at 200k) for a filter list that rarely changes.
        return Cache::remember('directory.countries', self::COUNTRIES_TTL_SECONDS, fn (): array => $this->listed()->whereNotNull('member_profiles.country')->where('member_profiles.country', '!=', '')
            ->distinct()->orderBy('member_profiles.country')->pluck('member_profiles.country')->all());
    }
}
