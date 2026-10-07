<?php

declare(strict_types=1);

namespace Tests\Feature\Fees;

use App\Models\User;
use Application\Payments\Commands\RecordRefund;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;
use Tests\Feature\Dues\DuesTestCase;

abstract class FeesTestCase extends DuesTestCase
{
    /** @var list<RecordRefund> */
    protected array $refunds = [];

    protected function registrationFee(string $tier, int $amount): void
    {
        DB::table('tier_fees')->updateOrInsert(['tier_slug' => $tier], ['registration_fee_minor' => $amount, 'currency' => 'XAF', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function admin(bool $finance = true): User
    {
        return User::factory()->create(['is_admin' => true, 'is_finance' => $finance])->fresh();
    }

    /** Record refunds instead of touching a real payment intent (Payments owns that). */
    protected function fakeRefunds(): void
    {
        $handler = function (RecordRefund $command): null {
            $this->refunds[] = $command;

            return null;
        };
        $this->app->extend(CommandBus::class, static fn (CommandBus $bus): CommandBus => new class($bus, $handler) implements CommandBus
        {
            public function __construct(private readonly CommandBus $inner, private readonly \Closure $handler) {}

            public function dispatch(object $command): mixed
            {
                return $command instanceof RecordRefund ? ($this->handler)($command) : $this->inner->dispatch($command);
            }
        });
    }
}
