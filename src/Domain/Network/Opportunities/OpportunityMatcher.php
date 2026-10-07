<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities;

use Domain\Network\Matching\MatchProfile;

/**
 * Explainable fit between a posted opportunity and a company profile. Pure:
 * every point comes with a sentence in `reasons`, so members see why they
 * were matched. Weights come from config('matchmaking.opportunity_weights').
 */
final class OpportunityMatcher
{
    public const DEFAULT_WEIGHTS = [
        'per_shared_sector' => 20,
        'max_sector' => 40,
        'wanted_role' => 25,
        'type_fit' => 15,
        'same_region' => 12,
        'open_to_collaboration' => 8,
    ];

    /** @var array<string, int> */
    private readonly array $weights;

    /**
     * @param  array<string, string>  $sectorNames  slug => label
     * @param  array<string, string>  $roleNames  slug => label
     * @param  array<string, int>  $weights
     */
    public function __construct(
        private readonly array $sectorNames = [],
        private readonly array $roleNames = [],
        array $weights = [],
    ) {
        $this->weights = array_map(intval(...), $weights + self::DEFAULT_WEIGHTS);
    }

    /** @return array<string, int> */
    public function weights(): array
    {
        return $this->weights;
    }

    /**
     * @param  list<string>  $sectors  the opportunity's sectors
     * @param  list<string>  $wantedRoles  supply-chain roles the poster asked for (may be empty)
     * @return array{score: int, reasons: list<string>}
     */
    public function score(OpportunityType $type, array $sectors, array $wantedRoles, ?string $region, MatchProfile $company): array
    {
        $score = 0;
        $reasons = [];

        $shared = array_values(array_intersect($sectors, $company->sectors));
        if ($shared !== []) {
            $score += min($this->weights['max_sector'], $this->weights['per_shared_sector'] * count($shared));
            $reasons[] = 'Works in '.$this->join(array_map(fn (string $s) => $this->sectorNames[$s] ?? $s, $shared));
        }

        $roles = array_values(array_intersect($wantedRoles, $company->supplyChainRoles));
        if ($roles !== []) {
            $score += $this->weights['wanted_role'];
            $reasons[] = 'Holds a role you asked for: '.$this->join(array_map(fn (string $r) => $this->roleNames[$r] ?? $r, $roles));
        }

        $fits = $type === OpportunityType::Partner
            ? $company->openToCollaboration || in_array('partner', $company->seekingKinds, true)
            : array_intersect($type->answeringRoles(), $company->supplyChainRoles) !== [];
        if ($fits) {
            $score += $this->weights['type_fit'];
            $reasons[] = match ($type) {
                OpportunityType::Buy => 'Can supply what you want to buy',
                OpportunityType::Sell => 'Buys or distributes what you sell',
                OpportunityType::Partner => 'Is looking for partners',
                OpportunityType::Tender => 'Can bid on this kind of tender',
            };
        }

        if ($region !== null && trim($region) !== '' && ($this->same($region, $company->country) || $this->same($region, $company->city))) {
            $score += $this->weights['same_region'];
            $reasons[] = 'Based in '.trim($region);
        }

        if ($score > 0 && $company->openToCollaboration && $type !== OpportunityType::Partner) {
            $score += $this->weights['open_to_collaboration'];
            $reasons[] = 'Open to collaboration';
        }

        return ['score' => max(0, min(100, $score)), 'reasons' => $reasons];
    }

    private function same(string $x, ?string $y): bool
    {
        return $y !== null && $y !== '' && mb_strtolower(trim($x)) === mb_strtolower(trim($y));
    }

    /** @param  list<string>  $items */
    private function join(array $items): string
    {
        if (count($items) <= 2) {
            return implode(' and ', $items);
        }

        return implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }
}
