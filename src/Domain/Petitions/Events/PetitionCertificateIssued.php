<?php

declare(strict_types=1);

namespace Domain\Petitions\Events;

use Shared\Events\BaseDomainEvent;

/** petitions.certificate.issued.v1: certificate_id, petition_id, verify_token */
final class PetitionCertificateIssued extends BaseDomainEvent
{
    public function type(): string
    {
        return 'petitions.certificate.issued.v1';
    }

    public function aggregateType(): string
    {
        return 'petition_certificate';
    }
}
