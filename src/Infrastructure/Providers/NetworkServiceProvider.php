<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Matching\MatchScorer;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Network\Repositories\ProfileRepository;
use Domain\Network\Services\AvatarStore;
use Domain\Network\Services\ConnectionRequestLimiter;
use Domain\Network\Services\ConversationOpener;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Plans\Repositories\PlanRepository;
use Domain\Plans\Services\MemberTierUpgrader;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Listeners\Network\NotifyAddresseeOfConnectionRequest;
use Infrastructure\Listeners\Network\NotifyRequesterOfAcceptedConnection;
use Infrastructure\Listeners\Plans\NotifyMemberOfPlanDecision;
use Infrastructure\Listeners\Plans\SendPlanChangeReceipts;
use Infrastructure\Persistence\Eloquent\Network\EloquentConnectionRepository;
use Infrastructure\Persistence\Eloquent\Network\EloquentMemberStandingReader;
use Infrastructure\Persistence\Eloquent\Network\EloquentProfileRepository;
use Infrastructure\Persistence\Eloquent\Network\LaravelConnectionRequestLimiter;
use Infrastructure\Persistence\Eloquent\Network\MessagingConversationOpener;
use Infrastructure\Persistence\Eloquent\Network\PublicDiskAvatarStore;
use Infrastructure\Persistence\Eloquent\Plans\EloquentMemberTierUpgrader;
use Infrastructure\Persistence\Eloquent\Plans\EloquentPlanChangeRequestRepository;
use Infrastructure\Persistence\Eloquent\Plans\EloquentPlanRepository;
use Interfaces\Http\Api\V1\Network\OpenApiOperations;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Wires the Plans and Network contexts: repository and port bindings, the
 * outbox listeners that replaced the direct notifications, and the OpenAPI
 * operations this context contributes.
 */
final class NetworkServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    private const BINDINGS = [
        MemberStandingReader::class => EloquentMemberStandingReader::class,
        ConnectionRepository::class => EloquentConnectionRepository::class,
        ProfileRepository::class => EloquentProfileRepository::class,
        ConnectionRequestLimiter::class => LaravelConnectionRequestLimiter::class,
        ConversationOpener::class => MessagingConversationOpener::class,
        AvatarStore::class => PublicDiskAvatarStore::class,
        PlanRepository::class => EloquentPlanRepository::class,
        PlanChangeRequestRepository::class => EloquentPlanChangeRequestRepository::class,
        MemberTierUpgrader::class => EloquentMemberTierUpgrader::class,
    ];

    /** @var list<class-string> queued outbox listeners (each filters on event type and is idempotent on the event uuid) */
    private const LISTENERS = [
        NotifyAddresseeOfConnectionRequest::class,
        NotifyRequesterOfAcceptedConnection::class,
        SendPlanChangeReceipts::class,
        NotifyMemberOfPlanDecision::class,
    ];

    public function register(): void
    {
        foreach (self::BINDINGS as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }

        $this->app->singleton(MatchScorer::class, static fn (): MatchScorer => new MatchScorer(
            sectorNames: (array) config('network.sectors'),
            roleNames: (array) config('network.supply_chain_roles'),
            kindNames: (array) config('network.seeking_kinds'),
            complementaryRoles: (array) config('network.complementary_roles'),
        ));
    }

    public function boot(): void
    {
        foreach (self::LISTENERS as $listener) {
            Event::listen(OutboxEventPublished::class, $listener);
        }

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        // On the web, a rule violation nobody caught is an HTTP error page with the violation's status
        // (API requests are left to the shared problem+json renderer).
        $handler = $this->app->make(ExceptionHandler::class);
        $handler->renderable(
            fn (RuleViolation $violation, Request $request) => $request->is('api/*') || $request->expectsJson()
                ? null
                : $handler->render($request, new HttpException($violation->status(), $violation->getMessage())),
        );
    }
}
