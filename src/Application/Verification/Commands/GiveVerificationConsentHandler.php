<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Application\Verification\Support\SubmissionGuard;
use Domain\Verification\Repositories\SubmissionRepository;

final class GiveVerificationConsentHandler
{
    public function __construct(private readonly SubmissionRepository $repository, private readonly SubmissionGuard $guard) {}

    public function __invoke(GiveVerificationConsent $command): void
    {
        $row = $this->guard->editable($command->userId, $command->kind);
        $version = (string) config('verification.consent_version');

        $this->repository->update($row, [
            'consent_at' => now(),
            'consent_version' => $version,
            'last_step' => max((int) $row->last_step, 2),
        ]);
        $this->repository->recordEvent($row, 'consent_given', $command->userId, null, ['version' => $version]);
    }
}
