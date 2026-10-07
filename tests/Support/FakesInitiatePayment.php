<?php

declare(strict_types=1);

namespace Tests\Support;

use Application\Payments\Commands\InitiatePayment;
use Illuminate\Support\Str;
use Shared\Bus\CommandBus;

/**
 * Until the Payments core handler is merged: answer InitiatePayment on the bus with a
 * closure that records the command and returns a stable intent id per idempotency key.
 */
trait FakesInitiatePayment
{
    /** @var list<InitiatePayment> */
    protected array $initiatedPayments = [];

    protected function fakeInitiatePayment(): void
    {
        $intents = [];
        $handler = function (InitiatePayment $command) use (&$intents): string {
            $this->initiatedPayments[] = $command;

            return $intents[$command->idempotencyKey] ??= (string) Str::ulid();
        };

        $this->app->extend(CommandBus::class, static fn (CommandBus $bus): CommandBus => new class($bus, $handler) implements CommandBus
        {
            public function __construct(private readonly CommandBus $inner, private readonly \Closure $handler) {}

            public function dispatch(object $command): mixed
            {
                return $command instanceof InitiatePayment ? ($this->handler)($command) : $this->inner->dispatch($command);
            }
        });
    }
}
