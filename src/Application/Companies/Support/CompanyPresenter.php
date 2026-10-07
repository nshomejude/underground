<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyBranch;
use Infrastructure\Companies\Models\CompanyDocument;
use Infrastructure\Companies\Models\CompanyOffering;
use Infrastructure\Companies\Models\CompanyPerson;

/** Array shapes for the API and pages. `public` never carries private data (tax id, contacts, documents, users). */
final class CompanyPresenter
{
    /** @return array<string, mixed> */
    public static function public(Company $c): array
    {
        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'legal_name' => $c->legal_name,
            'trade_name' => $c->trade_name,
            'name' => $c->displayName(),
            'registration_number' => $c->registration_number,
            'legal_form' => $c->legal_form,
            'size_band' => $c->size_band,
            'employees_count' => $c->employees_count,
            'founded_year' => $c->founded_year,
            'region' => $c->region,
            'region_name' => $c->regionName(),
            'city' => $c->city,
            'website' => $c->website,
            'logo_url' => $c->logoUrl(),
            'description' => $c->description,
            'status' => $c->status,
            'sectors' => array_map(static fn (array $s): array => ['slug' => $s['slug'], 'name' => $s['name'], 'is_primary' => $s['is_primary']], $c->sectorList()),
        ];
    }

    /**
     * Everything, for the company's own users and staff admins.
     *
     * @return array<string, mixed>
     */
    public static function private(Company $c, ?string $role): array
    {
        return self::public($c) + [
            'tax_id_last4' => $c->tax_id_last4,
            'address' => $c->address,
            'phone' => $c->phone,
            'email' => $c->email,
            'your_role' => $role,
            'plan' => self::plan($c),
            'created_at' => $c->created_at?->toIso8601String(),
            'updated_at' => $c->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function offering(CompanyOffering $o): array
    {
        return [
            'id' => $o->id, 'kind' => $o->kind, 'name' => $o->name, 'description' => $o->description,
            'category' => $o->category, 'hs_code' => $o->hs_code, 'unit' => $o->unit,
            'price_from_minor' => $o->price_from_minor, 'currency' => $o->currency,
            'is_export' => $o->is_export, 'is_published' => $o->is_published, 'position' => $o->position,
        ];
    }

    /** @return array<string, mixed> */
    public static function person(CompanyPerson $p, bool $private): array
    {
        return ['id' => $p->id, 'full_name' => $p->full_name, 'role' => $p->role, 'title' => $p->title]
            + ($private ? ['email' => $p->email, 'phone' => $p->phone, 'is_public' => $p->is_public, 'position' => $p->position] : []);
    }

    /** @return array<string, mixed> */
    public static function branch(CompanyBranch $b): array
    {
        return [
            'id' => $b->id, 'name' => $b->name, 'region' => $b->region, 'city' => $b->city,
            'address' => $b->address, 'phone' => $b->phone, 'is_headquarters' => $b->is_headquarters,
        ];
    }

    /** @return array<string, mixed> */
    public static function document(CompanyDocument $d): array
    {
        return [
            'id' => $d->id, 'type' => $d->type, 'original_name' => $d->original_name, 'mime' => $d->mime, 'size' => $d->size,
            'issued_at' => $d->issued_at?->toDateString(), 'expires_at' => $d->expires_at?->toDateString(),
            'status' => $d->status, 'review_note' => $d->review_note, 'created_at' => $d->created_at?->toIso8601String(),
        ];
    }

    /**
     * Display only: the membership tier the owner holds. Dues and subscriptions live in the Dues context.
     *
     * @return array{tier: ?string, tier_name: ?string}
     */
    public static function plan(Company $c): array
    {
        $row = DB::table('company_members')
            ->join('users', 'users.id', '=', 'company_members.user_id')
            ->join('membership_applications', 'membership_applications.email', '=', 'users.email')
            ->join('membership_tiers', 'membership_tiers.id', '=', 'membership_applications.tier_id')
            ->where('company_members.company_id', $c->id)->where('company_members.role', 'owner')
            ->where('membership_applications.status', 'approved')
            ->orderByDesc('membership_applications.id')
            ->first(['membership_tiers.slug', 'membership_tiers.name']);

        return ['tier' => $row?->slug, 'tier_name' => $row?->name];
    }
}
