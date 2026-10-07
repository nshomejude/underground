<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Models\User;
use Application\Payments\Commands\InitiatePayment;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Infrastructure\Persistence\Eloquent\Models\ProjectRecord;
use Infrastructure\Projects\Listeners\ConfirmProjectContributionOnPayment;
use Infrastructure\Projects\Models\FundedProject;
use Shared\Bus\CommandBus;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;
use Tests\Feature\Network\NetworkTestCase;

/**
 * Helpers for the Projects tests. InitiatePayment is faked on the bus (the Payments core
 * handler is built in parallel by agent 1): it returns a deterministic intent id per key.
 */
abstract class ProjectsTestCase extends NetworkTestCase
{
    /** @var list<InitiatePayment> */
    protected array $initiated = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->app->extend(CommandBus::class, fn (CommandBus $inner): CommandBus => new class($inner, $test) implements CommandBus
        {
            public function __construct(private readonly CommandBus $inner, private readonly ProjectsTestCase $test) {}

            public function dispatch(object $command): mixed
            {
                if ($command instanceof InitiatePayment) {
                    return $this->test->fakeInitiate($command);
                }

                return $this->inner->dispatch($command);
            }
        });
    }

    public function fakeInitiate(InitiatePayment $command): string
    {
        $this->initiated[] = $command;

        return strtoupper(substr(hash('sha256', $command->idempotencyKey), 0, 26));
    }

    /** @param array<string, mixed> $attributes */
    protected function project(array $attributes = []): FundedProject
    {
        $record = ProjectRecord::factory()->create();
        $project = FundedProject::query()->findOrFail($record->id);
        $project->forceFill($attributes + [
            'status' => 'fundraising',
            'funding_goal_minor' => 1_000_000,
            'currency' => 'XAF',
            'is_public' => true,
        ])->save();

        return $project->fresh();
    }

    protected function admin(string $name = 'Ada Admin'): User
    {
        $user = $this->listed($name);
        $user->forceFill(['is_admin' => true, 'is_finance' => true])->save();

        return $user->fresh();
    }

    /** Deliver a payments.payment.succeeded.v1 to our listener (what outbox:relay does). */
    protected function paymentSucceeded(string $intentId, int $projectId, int $amount, ?int $memberId = null, ?string $uuid = null, string $type = 'payments.payment.succeeded.v1'): void
    {
        $event = new StoredEvent($uuid ?? (string) Str::uuid(), $type, 1, 'payment_intent', $intentId, null, [
            'intent_id' => $intentId,
            'purpose' => 'project_contribution',
            'payable_type' => 'project',
            'payable_id' => (string) $projectId,
            'member_id' => $memberId,
            'amount_minor' => $amount,
            'currency' => 'XAF',
            'channel' => 'mtn_momo',
            'provider' => 'mtn_momo',
            'provider_transaction_id' => 'tx-'.$intentId,
            'succeeded_at' => '2026-10-07T10:00:00+00:00',
        ], new DateTimeImmutable);

        $this->app->make(ConfirmProjectContributionOnPayment::class)->handle(new OutboxEventPublished($event));
    }

    /** @return list<array<string, mixed>> */
    protected function outbox(string $type): array
    {
        return DB::table('outbox_events')->where('type', $type)->orderBy('occurred_at')->get()
            ->map(fn ($r) => json_decode($r->payload, true))->all();
    }
}
