<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/**
 * Queue reminders for open invoices due within `daysAhead` days or already overdue,
 * at most once every `everyDays` days per invoice. Handler returns the number queued.
 */
final readonly class SendDuesReminders
{
    public function __construct(public int $daysAhead = 14, public int $everyDays = 7) {}
}
