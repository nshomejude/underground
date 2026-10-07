<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

/**
 * Staff create (partnerId null) or edit a benefit partner. $attributes: name, slug, website,
 * contact_email, description, operator_email (the account allowed to redeem), is_active. Returns the id.
 */
final readonly class SavePartner
{
    /** @param array<string, mixed> $attributes */
    public function __construct(public ?int $partnerId, public int $actorId, public array $attributes) {}
}
