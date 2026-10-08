<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Repositories;

use Domain\Companies\ValueObjects\CompanyStatus;
use Domain\Content\PublicStatistics\PublicStatisticRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class EloquentPublicStatisticRepository implements PublicStatisticRepository
{
    public function settings(): array
    {
        try {
            $rows = DB::table('public_statistics')->get();
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row->key] = [
                'mode' => (string) $row->mode,
                'value' => $row->value !== null ? (string) $row->value : null,
                'as_of' => $row->as_of !== null ? substr((string) $row->as_of, 0, 10) : null,
            ];
        }

        return $out;
    }

    public function save(string $key, string $mode, ?string $value, ?string $asOf): void
    {
        $values = ['mode' => $mode, 'value' => $value, 'as_of' => $asOf, 'updated_at' => now()];

        if (DB::table('public_statistics')->where('key', $key)->exists()) {
            DB::table('public_statistics')->where('key', $key)->update($values);
        } else {
            DB::table('public_statistics')->insert(['key' => $key, 'created_at' => now()] + $values);
        }
    }

    public function liveCount(string $key): ?int
    {
        try {
            return match ($key) {
                'members' => DB::table('companies')->whereNull('deleted_at')->where('status', CompanyStatus::Active->value)->count(),
                'regions' => DB::table('companies')->whereNull('deleted_at')->where('status', CompanyStatus::Active->value)
                    ->whereNotNull('region')->where('region', '!=', '')->distinct()->count('region'),
                'sectors' => DB::table('sectors')->count(),
                'programmes' => DB::table('projects')->count(),
                'partnerships' => Schema::hasTable('benefit_partners') ? DB::table('benefit_partners')->where('is_active', true)->count() : null,
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }
}
