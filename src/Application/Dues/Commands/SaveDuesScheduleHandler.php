<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use DateTimeImmutable;
use Domain\Dues\DuesSchedule;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;

final class SaveDuesScheduleHandler
{
    public function __invoke(SaveDuesSchedule $command): int
    {
        if (! MembershipTierRecord::query()->where('slug', $command->tierSlug)->exists()) {
            throw RuleViolation::invalid('Unknown membership tier.', 'tier_slug');
        }

        $due = DateTimeImmutable::createFromFormat('!Y-m-d', $command->dueDate)
            ?: throw RuleViolation::invalid('Give the due date as YYYY-MM-DD.', 'due_date');

        $schedule = new DuesSchedule($command->scheduleId, $command->tierSlug, $command->year, $command->amountMinor, strtoupper($command->currency), $due, $command->graceDays);

        $duplicate = DuesScheduleRecord::query()
            ->where('tier_slug', $schedule->tierSlug)->where('year', $schedule->year)
            ->when($command->scheduleId !== null, fn ($q) => $q->whereKeyNot($command->scheduleId))
            ->exists();
        if ($duplicate) {
            throw RuleViolation::conflict('This tier already has dues for '.$schedule->year.'.', 'year');
        }

        $attributes = [
            'tier_slug' => $schedule->tierSlug,
            'year' => $schedule->year,
            'amount_minor' => $schedule->amountMinor,
            'currency' => $schedule->currency,
            'due_date' => $schedule->dueDate->format('Y-m-d'),
            'grace_days' => $schedule->graceDays,
        ];

        if ($command->scheduleId === null) {
            return (int) DuesScheduleRecord::query()->create($attributes)->id;
        }

        $record = DuesScheduleRecord::query()->lockForUpdate()->find($command->scheduleId)
            ?? throw RuleViolation::notFound('Dues schedule not found.');
        $record->update($attributes);

        return (int) $record->id;
    }
}
