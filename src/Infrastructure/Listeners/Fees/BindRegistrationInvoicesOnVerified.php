<?php

declare(strict_types=1);

namespace Infrastructure\Listeners\Fees;

use Illuminate\Auth\Events\Verified;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;

/**
 * Registration invoices issued before the applicant had an account carry only an email. Once an
 * account proves it owns that email, the unclaimed invoices are bound to its user_id, which is the
 * only ownership check from then on (an unverified email never claims an invoice).
 */
final class BindRegistrationInvoicesOnVerified
{
    public function handle(Verified $event): void
    {
        $user = $event->user;
        $email = mb_strtolower((string) ($user->email ?? ''));

        if ($email === '' || ! method_exists($user, 'getKey')) {
            return;
        }

        RegistrationInvoiceRecord::query()
            ->whereNull('user_id')
            ->where('email', $email)
            ->update(['user_id' => (int) $user->getKey()]);
    }
}
