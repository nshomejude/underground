<?php

declare(strict_types=1);

namespace Application\Network\Commands;

use Application\Network\Support\ProfileProvisioner;

final class EnsureProfileHandler
{
    public function __construct(private readonly ProfileProvisioner $provisioner) {}

    public function __invoke(EnsureProfile $command): int
    {
        return (int) $this->provisioner->ensure($command->userId)->id();
    }
}
