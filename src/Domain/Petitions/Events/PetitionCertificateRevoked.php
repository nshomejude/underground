<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.certificate.revoked.v1: certificate_id, petition_id, reason */
final class PetitionCertificateRevoked extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.certificate.revoked.v1';
    }

    public function aggregateType(): string
    {
        return 'petition_certificate';
    }
}
