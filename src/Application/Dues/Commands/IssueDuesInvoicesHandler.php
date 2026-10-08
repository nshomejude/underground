<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

use Domain\Dues\DuesInvoice;
use Domain\Dues\DuesSchedule;
use Domain\Dues\Repositories\DuesInvoiceRepository;
use Domain\Shared\Contracts\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Shared\Outbox\Outbox;

final class IssueDuesInvoicesHandler
{
    public function __construct(
        private readonly DuesInvoiceRepository $invoices,
        private readonly CurrentCompany $companies,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(IssueDuesInvoices $command): int
    {
        $schedules = DuesScheduleRecord::query()
            ->where('year', $command->year)
            ->when($command->tierSlug !== null, fn ($q) => $q->where('tier_slug', $command->tierSlug))
            ->get();

        $now = now()->toDateTimeImmutable();
        $issued = 0;

        foreach ($schedules as $row) {
            $schedule = new DuesSchedule((int) $row->id, (string) $row->tier_slug, (int) $row->year, (int) $row->amount_minor, (string) $row->currency, $row->due_date, (int) $row->grace_days);

            // Serialises concurrent runs for the year before the "already invoiced?" checks.
            $this->invoices->lockYear($schedule->year);

            foreach ($this->approvedMembersOf($schedule->tierSlug, $command->userId) as $userId) {
                if ($this->invoices->existsFor($userId, $schedule->year)) {
                    continue;
                }

                $invoice = DuesInvoice::issue($this->invoices->nextNumber($schedule->year), $userId, $this->companies->idFor($userId), $schedule, $now);
                $this->invoices->save($invoice);
                $this->outbox->record(...$invoice->releaseEvents());
                $issued++;
            }
        }

        return $issued;
    }

    /** @return list<int> user ids holding an approved membership in the tier */
    private function approvedMembersOf(string $tierSlug, ?int $onlyUserId = null): array
    {
        return DB::table('users')
            ->join('membership_applications as a', 'a.email', '=', 'users.email')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->where('a.status', 'approved')
            ->where('t.slug', $tierSlug)
            ->when($onlyUserId !== null, fn ($q) => $q->where('users.id', $onlyUserId))
            ->orderBy('users.id')
            ->distinct()
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
