<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

use Application\Fees\Support\FeeSchedule;
use Application\Fees\Support\FeesGuard;
use Domain\Fees\Events\RegistrationInvoiced;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Outbox\Outbox;

/**
 * Approval of an application issues its one-time registration invoice (idempotent per
 * application). A tier whose registration fee is still 0 ("not configured") issues nothing.
 */
final class IssueRegistrationInvoiceHandler
{
    public function __construct(
        private readonly FeeSchedule $fees,
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(IssueRegistrationInvoice $command): ?int
    {
        $application = DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->where('a.reference', $command->applicationReference)
            ->first(['a.reference', 'a.email', 'a.status', 't.slug']);

        if ($application === null || $application->status !== 'approved') {
            throw RuleViolation::notFound('Approved application not found.');
        }

        $existing = RegistrationInvoiceRecord::query()->where('application_reference', $application->reference)->lockForUpdate()->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        $amount = $this->fees->registrationFee((string) $application->slug);
        if ($amount <= 0) {
            return null;
        }

        // Bind only to an account that proved it owns the email; otherwise binding happens on verification.
        $userId = DB::table('users')->where('email', mb_strtolower((string) $application->email))->whereNotNull('email_verified_at')->value('id');
        $now = now();
        $invoice = RegistrationInvoiceRecord::query()->create([
            'number' => 'TMP-'.Str::ulid(),
            'application_reference' => $application->reference,
            'user_id' => $userId === null ? null : (int) $userId,
            'email' => mb_strtolower((string) $application->email),
            'tier_slug' => (string) $application->slug,
            'amount_minor' => $amount,
            'currency' => 'XAF',
            'status' => 'issued',
            'issued_at' => $now,
        ]);
        $invoice->update(['number' => sprintf('FECAPME-REG-%s-%05d', $now->format('Y'), $invoice->id)]);

        $this->guard->history('registration_invoice', $invoice->id, 'issued', null, 'issued', null);
        $this->outbox->record(new RegistrationInvoiced((string) $invoice->id, null, [
            'invoice_id' => (string) $invoice->id,
            'member_id' => $invoice->user_id,
            'amount_minor' => $amount,
            'currency' => 'XAF',
            'application_reference' => (string) $application->reference,
            'tier' => (string) $application->slug,
        ]));

        return (int) $invoice->id;
    }
}
