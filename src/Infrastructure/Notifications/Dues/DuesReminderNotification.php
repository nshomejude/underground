<?php

declare(strict_types=1);

namespace Infrastructure\Notifications\Dues;

use App\Notifications\BrandedMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Shared\Money\Money;

/** Reminds a member of an open dues invoice (before the due date, then while overdue). */
final class DuesReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly DuesInvoiceRecord $invoice)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $overdue = $this->invoice->isOverdue();
        $amount = Money::format((int) $this->invoice->amount_minor, (string) $this->invoice->currency);
        $due = $this->invoice->due_date->format('j F Y');

        return BrandedMessage::make(
            subject: $overdue ? 'Your FECAPME dues are overdue' : 'Your FECAPME dues are due soon',
            heading: $overdue ? 'Dues overdue' : 'Dues reminder',
            intro: [
                "Invoice {$this->invoice->number} for {$this->invoice->year} ({$amount}) was due on {$due}.",
                $overdue
                    ? 'Members whose dues stay unpaid after '.$this->invoice->grace_until->format('j F Y').' lose their good standing (voting, petitions and benefits).'
                    : 'You can pay in a minute with MTN Mobile Money or Orange Money.',
            ],
            actionText: 'Pay my dues',
            actionUrl: route('account.dues.index'),
            outro: ['Write to '.config('mail.from.address').' if you have already paid or need to talk it through.'],
            eyebrow: 'Membership dues',
            preheader: $overdue ? 'Your dues invoice is overdue.' : 'Your dues invoice is due soon.',
        );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->invoice->isOverdue() ? 'Dues overdue' : 'Dues reminder',
            'body' => 'Invoice '.$this->invoice->number.' is open.',
            'url' => route('account.dues.index'),
        ];
    }
}
