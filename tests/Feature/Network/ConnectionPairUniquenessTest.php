<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection as Record;
use Domain\Network\Connections\Connection;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Shared\Exceptions\RuleViolation;

final class ConnectionPairUniquenessTest extends NetworkTestCase
{
    public function test_a_reverse_request_cannot_create_a_second_row_for_the_pair(): void
    {
        $a = $this->listed('Alice', 'principal-circle');
        $b = $this->listed('Bruno', 'principal-circle');
        $repository = $this->app->make(ConnectionRepository::class);

        $repository->save(Connection::request($a->id, $b->id, 'connect', 'Hello there, let us connect.', null, [], null));

        try {
            $repository->save(Connection::request($b->id, $a->id, 'connect', 'Hello there, let us connect.', null, [], null));
            $this->fail('expected a conflict');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertSame(1, Record::query()->count());
    }
}
