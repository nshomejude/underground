<?php

declare(strict_types=1);

namespace Infrastructure\Fees;

use Application\Fees\Commands\IssueRegistrationInvoice;
use Illuminate\Support\Facades\Log;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Shared\Bus\CommandBus;
use Throwable;

/**
 * The Membership context records no event on approval yet, so the fees context observes the
 * application row: the moment it becomes approved, the registration invoice is issued.
 */
final class IssueRegistrationInvoiceOnApproval
{
    public function __construct(private readonly CommandBus $commands) {}

    public function saved(MembershipApplicationRecord $application): void
    {
        if ($application->status !== 'approved' || ! ($application->wasRecentlyCreated || $application->wasChanged('status'))) {
            return;
        }

        try {
            $this->commands->dispatch(new IssueRegistrationInvoice((string) $application->reference));
        } catch (Throwable $e) {
            // Never block an approval: staff can see the missing invoice on /admin/fees.
            Log::error('Registration invoice could not be issued.', ['reference' => $application->reference, 'error' => $e->getMessage()]);
        }
    }
}
