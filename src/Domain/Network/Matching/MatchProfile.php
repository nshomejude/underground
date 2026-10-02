<?php

declare(strict_types=1);

namespace Domain\Network\Matching;

/** The slice of a member profile that matchmaking looks at. */
final readonly class MatchProfile
{
    /**
     * @param  list<string>  $sectors
     * @param  list<string>  $supplyChainRoles
     * @param  list<string>  $seekingKinds
     */
    public function __construct(
        public array $sectors = [],
        public array $supplyChainRoles = [],
        public array $seekingKinds = [],
        public ?string $country = null,
        public ?string $city = null,
        public bool $openToCollaboration = false,
    ) {}

    /** @param  array<string, mixed>  $attributes  member profile attributes (casts applied) */
    public static function fromArray(array $attributes): self
    {
        $list = static fn (mixed $v): array => array_values(array_filter((array) ($v ?? []), 'is_string'));

        return new self(
            sectors: $list($attributes['sectors'] ?? null),
            supplyChainRoles: $list($attributes['supply_chain_roles'] ?? null),
            seekingKinds: $list($attributes['seeking_kinds'] ?? null),
            country: isset($attributes['country']) ? (string) $attributes['country'] : null,
            city: isset($attributes['city']) ? (string) $attributes['city'] : null,
            openToCollaboration: (bool) ($attributes['open_to_collaboration'] ?? false),
        );
    }
}
