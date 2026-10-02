<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Application\Network\Support\ProfileProvisioner;
use DateTimeImmutable;
use Domain\Network\Repositories\ProfileRepository;
use Domain\Network\Services\AvatarStore;
use Shared\Outbox\Outbox;

final class ChangeAvatarHandler
{
    public function __construct(
        private readonly ProfileProvisioner $provisioner,
        private readonly ProfileRepository $profiles,
        private readonly AvatarStore $avatars,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeAvatar $command): void
    {
        $profile = $this->provisioner->ensure($command->userId);
        $old = $profile->avatarPath();

        $profile->changeAvatar($this->avatars->store($command->localPath, $command->extension), new DateTimeImmutable, $command->userId);
        $this->profiles->save($profile);
        $this->avatars->delete($old);
        $this->outbox->record(...$profile->releaseEvents());
    }
}
