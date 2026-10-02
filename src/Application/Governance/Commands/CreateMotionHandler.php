<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionPublisher;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\Services\MotionAttributes;
use Domain\Governance\ValueObjects\MotionStatus;

final readonly class CreateMotionHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
        private MotionPublisher $publisher,
    ) {}

    public function __invoke(CreateMotion $command): int
    {
        $actor = $this->standings->for($command->actorId);
        $this->policy->assertCanCreate($actor);

        $id = $this->motions->insert(MotionAttributes::from($command->data) + [
            'created_by' => $actor->userId,
            'status' => MotionStatus::DRAFT,
        ]);
        $this->motions->log($id, 'created', $actor->userId);

        if ($command->publish) {
            $this->publisher->publish($this->motions->snapshot($id), $actor);
        }

        return $id;
    }
}
