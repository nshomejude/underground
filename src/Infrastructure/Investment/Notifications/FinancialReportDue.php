<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Notifications;

use App\Notifications\BrandedMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Yearly reminder to a company owner/admin: the annual figures for a fiscal year are due. Queued. */
final class FinancialReportDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $companyId,
        public readonly string $companyName,
        public readonly int $fiscalYear,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return BrandedMessage::make(
            subject: "Annual figures for {$this->fiscalYear} are due",
            heading: "Annual figures for {$this->fiscalYear} are due",
            intro: [
                "Please submit {$this->companyName}'s annual financial report for fiscal year {$this->fiscalYear}.",
                'The figures stay private to your company and FECAPME staff unless you choose to share them on an investment profile.',
            ],
            actionText: 'Submit the report',
            actionUrl: route('account.company.financials'),
            eyebrow: 'Investment',
        );
    }
}
