<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Governance\Policies\VotingPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Messaging\Repositories\ConversationRepository;
use Domain\Messaging\Repositories\MessageRepository;
use Domain\Messaging\Services\UnreadDigestNotifier;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Governance\EloquentMotionRepository;
use Infrastructure\Governance\MemberAccessStandingProvider;
use Infrastructure\Messaging\EloquentConversationRepository;
use Infrastructure\Messaging\EloquentMessageRepository;
use Infrastructure\Messaging\LaravelUnreadDigestNotifier;
use Shared\Events\OutboxEventPublished;
use Shared\StandIn\StandInServiceProvider;

/** Wires the Messaging and Governance contexts: repositories, policies and outbox listeners. */
final class GovernanceMessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ConversationRepository::class, EloquentConversationRepository::class);
        $this->app->bind(MessageRepository::class, EloquentMessageRepository::class);
        $this->app->bind(UnreadDigestNotifier::class, LaravelUnreadDigestNotifier::class);
        $this->app->bind(MotionRepository::class, EloquentMotionRepository::class);
        $this->app->bind(MemberStandingProvider::class, MemberAccessStandingProvider::class);

        $this->app->singleton(VotingPolicy::class, fn () => new VotingPolicy((int) config('network.motion_creator_min_rank', 3)));

        // STAND-IN: delete with src/Shared/StandIn when the shared core merges.
        $this->app->register(StandInServiceProvider::class);
    }

    public function boot(): void
    {
        Event::listen(OutboxEventPublished::class, [OutboxSubscriber::class, 'handle']);
    }
}
