<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Infrastructure\ApiProduct\Webhooks\DeliverWebhook;
use Infrastructure\ApiProduct\Webhooks\FanOutWebhooks;
use Infrastructure\Listeners\Network\NotifyAddresseeOfConnectionRequest;
use Infrastructure\Listeners\Network\NotifyRequesterOfAcceptedConnection;
use Infrastructure\Listeners\Plans\NotifyMemberOfPlanDecision;
use Infrastructure\Listeners\Plans\SendPlanChangeReceipts;
use Tests\TestCase;

final class QueueRoutingTest extends TestCase
{
    public function test_outbox_listeners_run_on_the_outbox_queue(): void
    {
        foreach ([
            FanOutWebhooks::class,
            NotifyAddresseeOfConnectionRequest::class,
            NotifyRequesterOfAcceptedConnection::class,
            NotifyMemberOfPlanDecision::class,
            SendPlanChangeReceipts::class,
        ] as $listener) {
            $this->assertSame('outbox', app($listener)->queue, $listener);
        }
    }

    public function test_webhook_deliveries_run_on_the_webhooks_queue(): void
    {
        $this->assertSame('webhooks', (new DeliverWebhook(1))->queue);
    }

    public function test_queued_jobs_wait_for_the_transaction_to_commit(): void
    {
        $this->assertTrue(config('queue.connections.redis.after_commit'));
        $this->assertTrue(config('queue.connections.database.after_commit'));
    }

    public function test_horizon_has_default_outbox_and_webhooks_supervisors(): void
    {
        $supervisors = config('horizon.defaults');

        $this->assertSame(['default'], $supervisors['default']['queue']);
        $this->assertSame(['outbox'], $supervisors['outbox']['queue']);
        $this->assertSame(['webhooks'], $supervisors['webhooks']['queue']);
    }
}
