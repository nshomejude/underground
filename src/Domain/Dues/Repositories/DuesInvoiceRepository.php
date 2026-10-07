<?php

declare(strict_types=1);

namespace Domain\Dues\Repositories;

use DateTimeImmutable;
use Domain\Dues\DuesInvoice;

interface DuesInvoiceRepository
{
    /** Pass $forUpdate inside a transaction to lock the row. */
    public function find(int $id, bool $forUpdate = false): ?DuesInvoice;

    public function existsFor(int $userId, int $year): bool;

    /** Locks the year's number counter until the caller's transaction ends. */
    public function lockYear(int $year): void;

    /** Next gapless number for the year; must run inside the caller's transaction (locks the counter row). */
    public function nextNumber(int $year): string;

    /** Persists the invoice (assigning its id when new) and its status history. */
    public function save(DuesInvoice $invoice): void;

    /** Open invoices of the member whose grace period ended before $today. */
    public function countBeyondGrace(int $userId, DateTimeImmutable $today): int;
}
