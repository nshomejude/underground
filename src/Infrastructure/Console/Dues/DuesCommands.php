<?php

declare(strict_types=1);

namespace Infrastructure\Console\Dues;

use Application\Dues\Commands\IssueDuesInvoices;
use Application\Dues\Commands\SendDuesReminders;
use Application\Plans\Commands\ExpirePlanSubscriptions;
use Illuminate\Support\Facades\Artisan;
use Shared\Bus\CommandBus;

/** Artisan entry points for the scheduled dues and subscription jobs. */
final class DuesCommands
{
    public static function register(): void
    {
        Artisan::command('dues:issue {year? : defaults to the current year} {--tier= : only this tier}', function (CommandBus $bus): int {
            $year = (int) ($this->argument('year') ?? now()->year);
            $tier = $this->option('tier');
            $count = (int) $bus->dispatch(new IssueDuesInvoices($year, is_string($tier) && $tier !== '' ? $tier : null));
            $this->info("Issued {$count} dues invoice(s) for {$year}.");

            return 0;
        })->purpose('Issue the yearly dues invoices (safe to re-run)');

        Artisan::command('dues:remind', function (CommandBus $bus): int {
            $this->info('Queued '.(int) $bus->dispatch(new SendDuesReminders).' dues reminder(s).');

            return 0;
        })->purpose('Queue reminders for dues due soon or overdue');

        Artisan::command('plans:expire-subscriptions', function (CommandBus $bus): int {
            $this->info('Expired '.(int) $bus->dispatch(new ExpirePlanSubscriptions).' subscription(s).');

            return 0;
        })->purpose('Expire plan subscriptions whose period ended');
    }
}
