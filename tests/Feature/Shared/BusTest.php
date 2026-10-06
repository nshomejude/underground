<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;
use Shared\Bus\HandlerNotFound;
use Shared\Bus\HandlerResolver;
use Shared\Bus\IdempotencyConflict;
use Shared\Bus\LaravelCommandBus;
use Shared\Bus\Middleware\AuditLogMiddleware;
use Shared\Bus\Middleware\CommandMiddleware;
use Shared\Bus\Middleware\IdempotencyMiddleware;
use Shared\Bus\Middleware\TransactionMiddleware;
use Shared\Bus\QueryBus;
use Tests\Feature\Shared\Fixtures\Create;
use Tests\Feature\Shared\Fixtures\Orphan;
use Tests\Feature\Shared\Fixtures\Ping;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/Fixtures.php';

final class BusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Create::$ran = 0;
    }

    public function test_query_bus_resolves_handler_by_naming_convention(): void
    {
        $this->assertSame('HELLO', $this->app->make(QueryBus::class)->ask(new Ping('hello')));
    }

    public function test_command_bus_resolves_handler_and_returns_its_result(): void
    {
        $result = $this->app->make(CommandBus::class)->dispatch(new Create('a'));

        $this->assertStringStartsWith('id-a-', $result);
        $this->assertSame(1, Create::$ran);
    }

    public function test_missing_handler_is_reported(): void
    {
        $this->expectException(HandlerNotFound::class);

        $this->app->make(CommandBus::class)->dispatch(new Orphan);
    }

    public function test_default_middleware_order_is_audit_idempotency_transaction(): void
    {
        $bus = $this->app->make(CommandBus::class);

        $this->assertInstanceOf(LaravelCommandBus::class, $bus);
        $this->assertSame(
            [AuditLogMiddleware::class, IdempotencyMiddleware::class, TransactionMiddleware::class],
            $bus->middlewareClasses(),
        );
    }

    public function test_pipeline_runs_first_listed_middleware_outermost(): void
    {
        $log = new \ArrayObject;
        $make = fn (string $name): CommandMiddleware => new class($name, $log) implements CommandMiddleware
        {
            public function __construct(private string $name, private \ArrayObject $log) {}

            public function handle(object $command, Closure $next): mixed
            {
                $this->log[] = 'in:'.$this->name;
                $r = $next($command);
                $this->log[] = 'out:'.$this->name;

                return $r;
            }
        };

        $bus = new LaravelCommandBus($this->app->make(HandlerResolver::class), [$make('a'), $make('b')]);
        $bus->dispatch(new Create('ordered'));

        $this->assertSame(['in:a', 'in:b', 'out:b', 'out:a'], $log->getArrayCopy());
    }

    public function test_handler_runs_in_a_transaction_and_rolls_back_on_exception(): void
    {
        $bus = $this->app->make(CommandBus::class);
        $outerLevel = DB::transactionLevel();

        $this->assertSame('id-ok-'.($outerLevel + 1), $bus->dispatch(new Create('ok')));
        $this->assertSame(1, DB::table('outbox_events')->count());

        try {
            $bus->dispatch(new Create('bad', fail: true));
            $this->fail('exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(1, DB::table('outbox_events')->count(), 'failed command left no outbox row');
        $this->assertSame($outerLevel, DB::transactionLevel());
    }

    public function test_audit_log_records_success_and_failure_even_after_rollback(): void
    {
        $bus = $this->app->make(CommandBus::class);

        $bus->dispatch(new Create('ok'));
        try {
            $bus->dispatch(new Create('bad', fail: true));
        } catch (\RuntimeException) {
        }

        $rows = DB::table('audit_logs')->orderBy('id')->get();
        $this->assertSame(['succeeded', 'failed'], $rows->pluck('outcome')->all());
        $this->assertSame(Create::class, $rows[0]->command);
        $this->assertStringContainsString('boom', $rows[1]->error);
    }

    public function test_idempotency_key_replays_the_stored_result(): void
    {
        $this->withIdempotencyKey('key-1');
        $bus = $this->app->make(CommandBus::class);

        $first = $bus->dispatch(new Create('once'));
        $second = $bus->dispatch(new Create('once'));

        $this->assertSame($first, $second);
        $this->assertSame(1, Create::$ran);
        $this->assertSame(1, DB::table('outbox_events')->count());
    }

    public function test_idempotency_key_reuse_with_different_payload_conflicts(): void
    {
        $this->withIdempotencyKey('key-2');
        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new Create('one'));

        $this->expectException(IdempotencyConflict::class);
        $bus->dispatch(new Create('two'));
    }

    public function test_failed_command_does_not_burn_its_idempotency_key(): void
    {
        $this->withIdempotencyKey('key-3');
        $bus = $this->app->make(CommandBus::class);

        try {
            $bus->dispatch(new Create('same', fail: true));
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, DB::table('idempotency_keys')->count());
    }

    public function test_without_a_key_commands_always_run(): void
    {
        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new Create('x'));
        $bus->dispatch(new Create('x'));

        $this->assertSame(2, Create::$ran);
    }

    public function test_a_stale_in_progress_key_is_taken_over(): void
    {
        $this->withIdempotencyKey('key-4');
        $command = new Create('stuck');
        $this->inProgressKey('key-4', $command, now()->subMinutes(10));

        $result = $this->app->make(CommandBus::class)->dispatch($command);

        $this->assertStringStartsWith('id-stuck-', $result);
        $this->assertSame(1, Create::$ran);
        $this->assertTrue((bool) DB::table('idempotency_keys')->where('key', 'key-4')->value('completed'));
    }

    public function test_a_fresh_in_progress_key_still_conflicts(): void
    {
        $this->withIdempotencyKey('key-5');
        $command = new Create('busy');
        $this->inProgressKey('key-5', $command, now()->subMinute());

        $this->expectException(IdempotencyConflict::class);
        $this->app->make(CommandBus::class)->dispatch($command);
    }

    public function test_prune_deletes_old_keys_and_keeps_fresh_ones(): void
    {
        $this->inProgressKey('old', new Create('a'), now()->subDays(2));
        $this->inProgressKey('new', new Create('b'), now()->subHour());

        $this->artisan('idempotency:prune')->assertSuccessful();

        $this->assertSame(['new'], DB::table('idempotency_keys')->pluck('key')->all());
    }

    private function inProgressKey(string $key, object $command, \DateTimeInterface $at): void
    {
        DB::table('idempotency_keys')->insert([
            'scope' => 'guest|'.$command::class, 'key' => $key,
            'request_hash' => hash('sha256', serialize($command)),
            'completed' => false, 'created_at' => $at,
        ]);
    }

    private function withIdempotencyKey(string $key): void
    {
        $this->app->instance('request', Request::create('/api/v1/x', 'POST', server: ['HTTP_IDEMPOTENCY_KEY' => $key]));
    }
}
