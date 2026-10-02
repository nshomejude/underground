<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Listeners;

use App\Models\Motion;
use App\Models\User;
use Domain\Governance\Policies\VotingPolicy;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Infrastructure\Governance\MemberAccessStandingProvider;
use Throwable;

/** Shared plumbing for the listeners that email members about a motion. Listeners are idempotent per event uuid. */
abstract class MotionNotificationListener
{
    public function __construct(
        protected readonly MemberAccessStandingProvider $standings,
        protected readonly VotingPolicy $voting,
    ) {}

    /** @param array<string, mixed> $payload */
    abstract public function __invoke(string $eventUuid, array $payload): void;

    /**
     * Verified members who may vote on the motion (network access + eligibility), by id.
     *
     * @return \Generator<int, User>
     */
    protected function eligibleMembers(Motion $motion): \Generator
    {
        $rank = (int) $motion->min_tier_rank;

        foreach (User::query()->whereNotNull('email_verified_at')->orderBy('id')->lazyById(200) as $user) {
            if ($this->voting->canVoteOnMotion($this->standings->forUser($user), $rank)) {
                yield $user;
            }
        }
    }

    protected function notifyOnce(string $eventUuid, User $user, Notification $notification): void
    {
        try {
            Delivery::once(static::class, $eventUuid, $user->id, fn () => $user->notify($notification));
        } catch (Throwable $e) {
            Log::warning('Motion notification failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
