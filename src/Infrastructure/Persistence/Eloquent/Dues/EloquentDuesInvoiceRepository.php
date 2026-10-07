<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Dues;

use DateTimeImmutable;
use Domain\Dues\DuesInvoice;
use Domain\Dues\InvoiceNumber;
use Domain\Dues\Repositories\DuesInvoiceRepository;
use Illuminate\Support\Facades\DB;

final class EloquentDuesInvoiceRepository implements DuesInvoiceRepository
{
    public function find(int $id, bool $forUpdate = false): ?DuesInvoice
    {
        $query = DuesInvoiceRecord::query()->whereKey($id);
        if ($forUpdate) {
            $query->lockForUpdate();
        }
        $row = $query->first();

        return $row === null ? null : $this->toDomain($row);
    }

    public function existsFor(int $userId, int $year): bool
    {
        return DuesInvoiceRecord::query()->where('user_id', $userId)->where('year', $year)->exists();
    }

    public function lockYear(int $year): void
    {
        DB::table('dues_invoice_counters')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        DB::table('dues_invoice_counters')->where('year', $year)->lockForUpdate()->value('last_number');
    }

    public function nextNumber(int $year): string
    {
        DB::table('dues_invoice_counters')->insertOrIgnore(['year' => $year, 'last_number' => 0]);

        $last = (int) DB::table('dues_invoice_counters')->where('year', $year)->lockForUpdate()->value('last_number');
        $next = $last + 1;
        DB::table('dues_invoice_counters')->where('year', $year)->update(['last_number' => $next]);

        return InvoiceNumber::format($year, $next);
    }

    public function save(DuesInvoice $invoice): void
    {
        $attributes = [
            'number' => $invoice->number,
            'user_id' => $invoice->userId,
            'company_id' => $invoice->companyId,
            'schedule_id' => $invoice->scheduleId,
            'year' => $invoice->year,
            'tier_slug' => $invoice->tierSlug,
            'amount_minor' => $invoice->amountMinor,
            'currency' => $invoice->currency,
            'status' => $invoice->status(),
            'due_date' => $invoice->dueDate->format('Y-m-d'),
            'grace_until' => $invoice->graceUntil->format('Y-m-d'),
            'issued_at' => $invoice->issuedAt,
            'paid_at' => $invoice->paidAt(),
            'intent_id' => $invoice->intentId(),
            'waived_by' => $invoice->waivedBy(),
            'waived_reason' => $invoice->waivedReason(),
        ];

        if ($invoice->id() === null) {
            $invoice->assignId((int) DuesInvoiceRecord::query()->create($attributes)->id);
        } else {
            DuesInvoiceRecord::query()->whereKey($invoice->id())->update($attributes + ['updated_at' => now()]);
        }

        foreach ($invoice->releaseTransitions() as $t) {
            DB::table('dues_invoice_history')->insert([
                'invoice_id' => $invoice->id(),
                'from_status' => $t['from'],
                'to_status' => $t['to'],
                'actor_id' => $t['actor'],
                'reason' => $t['reason'],
                'created_at' => now(),
            ]);
        }
    }

    public function countBeyondGrace(int $userId, DateTimeImmutable $today): int
    {
        return DuesInvoiceRecord::query()
            ->where('user_id', $userId)
            ->where('status', DuesInvoice::ISSUED)
            ->where('grace_until', '<', $today->format('Y-m-d'))
            ->count();
    }

    private function toDomain(DuesInvoiceRecord $row): DuesInvoice
    {
        return new DuesInvoice(
            id: (int) $row->id,
            number: (string) $row->number,
            userId: (int) $row->user_id,
            companyId: $row->company_id,
            scheduleId: $row->schedule_id === null ? null : (int) $row->schedule_id,
            year: (int) $row->year,
            tierSlug: (string) $row->tier_slug,
            amountMinor: (int) $row->amount_minor,
            currency: (string) $row->currency,
            status: (string) $row->status,
            dueDate: $row->due_date,
            graceUntil: $row->grace_until,
            issuedAt: $row->issued_at,
            paidAt: $row->paid_at,
            intentId: $row->intent_id,
            waivedBy: $row->waived_by === null ? null : (int) $row->waived_by,
            waivedReason: $row->waived_reason,
        );
    }
}
