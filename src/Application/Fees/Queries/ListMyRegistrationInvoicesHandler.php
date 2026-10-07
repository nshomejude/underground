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
        $email = User::query()->whereKey($query->userId)->value('email');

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
