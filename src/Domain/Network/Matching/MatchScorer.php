<?php

declare(strict_types=1);

namespace Domain\Network\Matching;

/**
 * Matchmaking between member profiles: pure rules over the profile data. A
 * score is 0-100 with human readable reasons.
 */
final class MatchScorer
{
    /** Which supply-chain roles satisfy each thing a member can say they are seeking. */
    private const SEEKING_ROLES = [
        'supplier' => ['producer', 'manufacturer', 'distributor'],
        'buyer' => ['buyer', 'distributor'],
        'investor' => ['financier'],
        'advisor' => ['advisor', 'regulator'],
        'introductions' => ['regulator', 'buyer', 'financier', 'operator'],
        'partner' => [],
    ];

    /**
     * @param  array<string, string>  $sectorNames  slug => label
     * @param  array<string, string>  $roleNames  slug => label
     * @param  array<string, string>  $kindNames  slug => label
     * @param  array<string, list<string>>  $complementaryRoles  role => roles that complement it
     */
    public function __construct(
        private readonly array $sectorNames,
        private readonly array $roleNames,
        private readonly array $kindNames,
        private readonly array $complementaryRoles,
    ) {}

    /**
     * @return array{score: int, reasons: list<string>}
     */
    public function score(MatchProfile $a, MatchProfile $b, int $rankA = 0, int $rankB = 0): array
    {
        $score = 0;
        $reasons = [];

        // 1. Shared sectors: the heaviest signal.
        $shared = $this->sharedSectors($a, $b);
        if ($shared !== []) {
            $score += match (count($shared)) {
                1 => 24,
                2 => 34,
                default => 40,
            };
            $labels = array_map(fn (string $s) => $this->sectorNames[$s] ?? $s, $shared);
            $reasons[] = count($labels) === 1
                ? 'You both work in '.$labels[0]
                : 'You share '.count($labels).' sectors: '.$this->join($labels);
        }

        // 2. Complementary supply-chain roles.
        foreach ($a->supplyChainRoles as $ra) {
            foreach ($b->supplyChainRoles as $rb) {
                if ($ra !== $rb && in_array($rb, $this->complementaryRoles[$ra] ?? [], true)) {
                    $score += 20;
                    $reasons[] = sprintf('Complementary roles: your %s fits their %s', $this->short($this->roleNames[$ra] ?? $ra), $this->short($this->roleNames[$rb] ?? $rb));
                    break 2;
                }
            }
        }

        // 3. What I seek versus what they are; and the reverse (a mutual signal).
        $mineWants = $this->satisfies($a->seekingKinds, $b->supplyChainRoles, $b->openToCollaboration);
        $theirsWant = $this->satisfies($b->seekingKinds, $a->supplyChainRoles, $a->openToCollaboration);
        if ($mineWants !== []) {
            $score += 15;
            $reasons[] = 'They supply what you are seeking: '.$this->join(array_map(fn ($k) => $this->kindNames[$k] ?? $k, $mineWants));
        }
        if ($theirsWant !== []) {
            $score += 8;
            $reasons[] = 'You offer what they are seeking: '.$this->join(array_map(fn ($k) => $this->kindNames[$k] ?? $k, $theirsWant));
        }
        if ($mineWants !== [] && $theirsWant !== []) {
            $score += 4;
            $reasons[] = 'The fit is mutual';
        }

        // 4. Same place.
        if ($this->same($a->country, $b->country)) {
            $score += 8;
            $reasons[] = 'You are both based in '.$b->country;
            if ($this->same($a->city, $b->city)) {
                $score += 3;
            }
        }

        // 5. Both open to collaboration.
        if ($a->openToCollaboration && $b->openToCollaboration) {
            $score += 7;
            $reasons[] = 'You are both open to collaboration';
        }

        // 6. Tier adjacency: a small bonus for neighbouring tiers, never a penalty.
        if ($rankA > 0 && $rankB > 0 && abs($rankA - $rankB) <= 1) {
            $score += 5;
            if ($rankA === $rankB) {
                $reasons[] = 'You hold the same membership tier';
            }
        }

        return ['score' => min(100, $score), 'reasons' => $reasons];
    }

    /** Sectors both profiles list. @return list<string> */
    public function sharedSectors(MatchProfile $a, MatchProfile $b): array
    {
        return array_values(array_intersect($a->sectors, $b->sectors));
    }

    /**
     * Roles that complement any of the given roles (used to pre-filter candidates).
     *
     * @param  list<string>  $roles
     * @return list<string>
     */
    public function complementaryTo(array $roles): array
    {
        $out = [];
        foreach ($roles as $r) {
            $out = array_merge($out, $this->complementaryRoles[$r] ?? []);
        }

        return array_values(array_unique($out));
    }

    /**
     * Seeking kinds of the seeker that `$roles` satisfy.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function satisfies(array $kinds, array $roles, bool $open): array
    {
        $hits = [];
        foreach ($kinds as $kind) {
            $wanted = self::SEEKING_ROLES[$kind] ?? [];
            if ($wanted === [] ? ($kind === 'partner' && $open) : array_intersect($wanted, $roles) !== []) {
                $hits[] = $kind;
            }
        }

        return $hits;
    }

    private function same(?string $x, ?string $y): bool
    {
        return $x !== null && $y !== null && $x !== '' && mb_strtolower(trim($x)) === mb_strtolower(trim($y));
    }

    /** "Producer / Supplier" -> "Producer", for compact sentences. */
    private function short(string $label): string
    {
        return trim(explode('/', $label)[0]);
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
