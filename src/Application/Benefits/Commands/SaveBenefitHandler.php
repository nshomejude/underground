<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

use Application\Benefits\Support\BenefitAudit;
use Domain\Benefits\BenefitStatus;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;

final class SaveBenefitHandler
{
    private const FIELDS = [
        'partner_id', 'title', 'slug', 'category', 'summary', 'description', 'terms', 'kind', 'value', 'currency',
        'min_tier_rank', 'requires_good_standing', 'per_member_limit', 'total_limit', 'starts_at', 'ends_at',
    ];

    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly BenefitAudit $audit,
    ) {}

    public function __invoke(SaveBenefit $command): int
    {
        if (! $this->tiers->isAdmin($command->actorId)) {
            throw RuleViolation::forbidden('Only staff may manage benefits.');
        }

        $data = array_intersect_key($command->attributes, array_flip(self::FIELDS));

        if (isset($data['partner_id']) && ! BenefitPartner::query()->whereKey($data['partner_id'])->exists()) {
            throw RuleViolation::invalid('Choose an existing partner.', 'partner_id');
        }
        if (isset($data['slug']) && Benefit::query()->where('slug', $data['slug'])->when($command->benefitId, fn ($q, $id) => $q->whereKeyNot($id))->exists()) {
            throw RuleViolation::invalid('That slug is already used.', 'slug');
        }
        if (isset($data['starts_at'], $data['ends_at']) && strtotime((string) $data['ends_at']) <= strtotime((string) $data['starts_at'])) {
            throw RuleViolation::invalid('The end must be after the start.', 'ends_at');
        }

        if ($command->benefitId === null) {
            $benefit = Benefit::query()->create($data + ['status' => BenefitStatus::Draft]);
            $this->audit->record('benefit', 'created', $benefit->id, $command->actorId, $data);

            return $benefit->id;
        }

        $benefit = Benefit::query()->lockForUpdate()->find($command->benefitId)
            ?? throw RuleViolation::notFound('Benefit not found.');

        if (isset($data['total_limit']) && $data['total_limit'] !== null && (int) $data['total_limit'] < $benefit->claimed_count) {
            throw RuleViolation::invalid('The total cap cannot be below the vouchers already claimed.', 'total_limit');
        }

        $benefit->fill($data);
        $changes = $benefit->getDirty();
        $benefit->save();

        if ($changes !== []) {
            $this->audit->record('benefit', 'updated', $benefit->id, $command->actorId, array_map(
                static fn (mixed $v): mixed => $v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v, $changes,
            ));
        }

        return $benefit->id;
    }
}
