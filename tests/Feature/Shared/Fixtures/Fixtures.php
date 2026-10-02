<?php

declare(strict_types=1);

namespace Tests\Feature\Shared\Fixtures;

use Illuminate\Support\Facades\DB;
use Shared\Events\BaseDomainEvent;
use Shared\Outbox\Outbox;

final class Ping
{
    public function __construct(public readonly string $word = 'ping') {}
}

final class PingHandler
{
    public function __invoke(Ping $query): string
    {
        return strtoupper($query->word);
    }
}

final class Orphan {}

final class Create
{
    public static int $ran = 0;

    public function __construct(public readonly string $name, public readonly bool $fail = false) {}
}

final class CreateHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(Create $command): string
    {
        Create::$ran++;
        $this->outbox->record(new Thing($command->name));

        if ($command->fail) {
            throw new \RuntimeException('boom');
        }

        return 'id-'.$command->name.'-'.DB::transactionLevel();
    }
}

final class Thing extends BaseDomainEvent
{
    public function type(): string
    {
        return 'test.thing.created.v1';
    }

    public function aggregateType(): string
    {
        return 'thing';
    }
}
