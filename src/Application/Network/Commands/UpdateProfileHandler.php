<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Application\Network\Support\ProfileProvisioner;
use DateTimeImmutable;
use Domain\Network\Repositories\ProfileRepository;
use Shared\Outbox\Outbox;

final class UpdateProfileHandler
{
    public function __construct(
        private readonly ProfileProvisioner $provisioner,
        private readonly ProfileRepository $profiles,
        private readonly Outbox $outbox,
    ) {}

    /** @return int the profile's completeness score after the change */
    public function __invoke(UpdateProfile $command): int
    {
        $profile = $this->provisioner->ensure($command->userId);

        $profile->update($command->data, new DateTimeImmutable, $command->userId);
        $this->profiles->save($profile);
        $this->outbox->record(...$profile->releaseEvents());

        return $profile->completeness();
    }
}
