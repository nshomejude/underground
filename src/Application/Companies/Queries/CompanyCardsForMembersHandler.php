<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class CompanyCardsForMembersHandler
{
    /** @return array<int, array<string, mixed>> */
    public function __invoke(CompanyCardsForMembers $query): array
    {
        $ids = array_values(array_unique(array_map('intval', $query->userIds)));
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('company_members')
            ->join('companies', 'companies.id', '=', 'company_members.company_id')
            ->whereIn('company_members.user_id', $ids)
            ->where('companies.status', 'active')->whereNull('companies.deleted_at')
            ->get(['company_members.user_id', 'company_members.role', 'companies.id', 'companies.slug', 'companies.legal_name',
                'companies.trade_name', 'companies.region', 'companies.logo_path']);

        $sectors = DB::table('company_sector')->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
            ->whereIn('company_sector.company_id', $rows->pluck('id')->unique()->all())
            ->orderByDesc('company_sector.is_primary')->orderBy('sectors.slug')
            ->get(['company_sector.company_id', 'sectors.slug'])
            ->groupBy('company_id');

        $regions = (array) config('companies.regions');
        $disk = Storage::disk((string) config('companies.logos_disk', 'public'));
        $cards = [];

        foreach ($rows as $r) {
            $cards[(int) $r->user_id] = [
                'company_id' => (int) $r->id,
                'slug' => (string) $r->slug,
                'name' => (string) ($r->trade_name ?: $r->legal_name),
                'role' => (string) $r->role,
                'region' => $r->region,
                'region_name' => $r->region === null ? null : ($regions[$r->region] ?? $r->region),
                'sector_slugs' => ($sectors[$r->id] ?? collect())->pluck('slug')->map(fn ($s): string => (string) $s)->values()->all(),
                'logo_url' => $r->logo_path === null ? null : $disk->url((string) $r->logo_path),
            ];
        }

        return $cards;
    }
}
