<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use Infrastructure\Notifications\Dues\DuesReminderNotification;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;

final class SendDuesRemindersHandler
{
    public function __invoke(SendDuesReminders $command): int
    {
        $sent = 0;

        DuesInvoiceRecord::query()
            ->with('user')
            ->where('status', 'issued')
            ->where('due_date', '<=', now()->addDays($command->daysAhead)->format('Y-m-d'))
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<', now()->subDays($command->everyDays)))
            ->lazyById(200)
            ->each(function (DuesInvoiceRecord $invoice) use (&$sent): void {
                if ($invoice->user === null) {
                    return;
                }
                $invoice->user->notify(new DuesReminderNotification($invoice));
                $invoice->forceFill(['last_reminded_at' => now()])->save();
                $sent++;
            });

        return $sent;
    }
}
