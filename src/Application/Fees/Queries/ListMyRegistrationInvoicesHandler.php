<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use App\Models\User;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;

final class ListMyRegistrationInvoicesHandler
{
    /** @return list<RegistrationInvoiceRecord> */
    public function __invoke(ListMyRegistrationInvoices $query): array
    {
        // Unclaimed invoices are only matched by email for a verified account.
        $email = User::query()->whereKey($query->userId)->whereNotNull('email_verified_at')->value('email');

        return RegistrationInvoiceRecord::query()
            ->where(function ($q) use ($query, $email): void {
                $q->where('user_id', $query->userId);
                if (is_string($email)) {
                    $q->orWhere(fn ($q) => $q->whereNull('user_id')->where('email', mb_strtolower($email)));
                }
            })
            ->orderByDesc('id')->get()->all();
    }
}
