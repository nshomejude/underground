<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;

final class DeleteDuesScheduleHandler
{
    public function __invoke(DeleteDuesSchedule $command): void
    {
        $record = DuesScheduleRecord::query()->lockForUpdate()->find($command->scheduleId)
            ?? throw RuleViolation::notFound('Dues schedule not found.');

        if (DuesInvoiceRecord::query()->where('schedule_id', $record->id)->exists()) {
            throw RuleViolation::conflict('Invoices were already issued from this schedule; it can no longer be deleted.', 'schedule');
        }

        $record->delete();
    }
}
