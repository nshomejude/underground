<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

/** Links companies to the existing `sectors` catalogue (read-only use of that table). */
final class CompanySectors
{
    public const MAX = 10;

    /** @return array<string, string> slug => name, for forms */
    public function options(): array
    {
        return DB::table('sectors')->orderBy('position')->orderBy('name')->pluck('name', 'slug')->all();
    }

    /**
     * Sector slugs to ids. Unknown slugs are a validation error.
     *
     * @param  list<string>  $slugs
     * @return list<int>
     */
    public function idsFor(array $slugs): array
    {
        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs))));

        if (count($slugs) > self::MAX) {
            throw RuleViolation::invalid('Choose at most '.self::MAX.' sectors.', 'sectors');
        }

        $ids = DB::table('sectors')->whereIn('slug', $slugs)->pluck('id', 'slug')->all();

        if (count($ids) !== count($slugs)) {
            throw RuleViolation::invalid('Unknown sector: '.implode(', ', array_diff($slugs, array_keys($ids))).'.', 'sectors');
        }

        return array_map('intval', array_values(array_replace(array_flip($slugs), $ids)));
    }

    /**
     * Replaces the company's sectors; the first one is primary.
     *
     * @param  list<string>  $slugs
     */
    public function sync(int $companyId, array $slugs): void
    {
        $ids = $this->idsFor($slugs);

        DB::table('company_sector')->where('company_id', $companyId)->delete();
        DB::table('company_sector')->insert(array_map(
            static fn (int $id, int $i): array => ['company_id' => $companyId, 'sector_id' => $id, 'is_primary' => $i === 0],
            $ids,
            array_keys($ids),
        ));
    }

    /** @return list<string> */
    public function slugsOf(int $companyId): array
    {
        return DB::table('company_sector')->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
            ->where('company_sector.company_id', $companyId)
            ->orderByDesc('company_sector.is_primary')->orderBy('sectors.slug')
            ->pluck('sectors.slug')->map(fn ($s): string => (string) $s)->all();
    }

    /**
     * Free-text legacy values (names or slugs, any case) split into known slugs and the leftovers.
     *
     * @param  list<mixed>  $values
     * @return array{0: list<string>, 1: list<string>}
     */
    public function match(array $values): array
    {
        $catalogue = DB::table('sectors')->get(['slug', 'name']);
        $known = [];
        $unknown = [];

        foreach ($values as $value) {
            $needle = mb_strtolower(trim((string) (is_array($value) ? ($value['slug'] ?? $value['name'] ?? '') : $value)));
            if ($needle === '') {
                continue;
            }

            $hit = $catalogue->first(fn (object $s): bool => mb_strtolower((string) $s->slug) === $needle
                || mb_strtolower((string) $s->name) === $needle
                || str_replace(['-', '_'], ' ', mb_strtolower((string) $s->slug)) === str_replace(['-', '_'], ' ', $needle));

            if ($hit !== null) {
                $known[] = (string) $hit->slug;
            } else {
                $unknown[] = trim((string) (is_array($value) ? json_encode($value) : $value));
            }
        }

        return [array_values(array_unique($known)), array_values(array_unique($unknown))];
    }
}
