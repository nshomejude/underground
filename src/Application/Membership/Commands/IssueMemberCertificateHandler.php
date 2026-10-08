<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use App\Services\CertificateService;
use Domain\Membership\Events\MemberAdministered;
use Domain\Membership\Repositories\MembershipApplicationRepository;
use Domain\Membership\ValueObjects\MembershipReference;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

/** Returns the certificate serial (idempotent: an existing certificate is returned as is). */
final class IssueMemberCertificateHandler
{
    public const EVENT = 'membership.member.certificate_generated.v1';

    public function __construct(
        private readonly MembershipApplicationRepository $applications,
        private readonly CertificateService $certificates,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(IssueMemberCertificate $command): ?string
    {
        $row = MemberRow::lock($command->reference);

        if (($row->standing ?? 'active') !== 'active') {
            throw RuleViolation::conflict('Only an active member can receive a certificate.');
        }

        $application = $this->applications->findByReference(MembershipReference::fromString($command->reference))
            ?? throw RuleViolation::notFound('Member not found.');

        $certificate = $this->certificates->ensureFor($application);

        $this->outbox->record(new MemberAdministered(self::EVENT, $command->reference, (string) $command->adminId, ['serial' => $certificate?->serial]));

        return $certificate?->serial;
    }
}
