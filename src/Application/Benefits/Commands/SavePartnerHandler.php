<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

use App\Models\User;
use Application\Benefits\Support\BenefitAudit;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Benefits\Models\BenefitPartner;

final class SavePartnerHandler
{
    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly BenefitAudit $audit,
    ) {}

    public function __invoke(SavePartner $command): int
    {
        if (! $this->tiers->isAdmin($command->actorId)) {
            throw RuleViolation::forbidden('Only staff may manage benefit partners.');
        }

        $data = array_intersect_key($command->attributes, array_flip(['name', 'slug', 'website', 'contact_email', 'description', 'is_active']));

        if (array_key_exists('operator_email', $command->attributes)) {
            $email = $command->attributes['operator_email'];
            $data['user_id'] = null;
            if ($email !== null && $email !== '') {
                $data['user_id'] = User::query()->where('email', mb_strtolower((string) $email))->value('id')
                    ?? throw RuleViolation::invalid('No account uses that email.', 'operator_email');
            }
        }

        if (isset($data['slug']) && BenefitPartner::query()->where('slug', $data['slug'])->when($command->partnerId, fn ($q, $id) => $q->whereKeyNot($id))->exists()) {
            throw RuleViolation::invalid('That slug is already used.', 'slug');
        }

        if ($command->partnerId === null) {
            $partner = BenefitPartner::query()->create($data);
            $this->audit->record('partner', 'created', $partner->id, $command->actorId, $data);

            return $partner->id;
        }

        $partner = BenefitPartner::query()->lockForUpdate()->find($command->partnerId)
            ?? throw RuleViolation::notFound('Partner not found.');
        $partner->fill($data);
        $changes = $partner->getDirty();
        $partner->save();

        if ($changes !== []) {
            $this->audit->record('partner', 'updated', $partner->id, $command->actorId, $changes);
        }

        return $partner->id;
    }
}
