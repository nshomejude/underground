<?php

declare(strict_types=1);

namespace Infrastructure\Notifications\Fees;

use App\Notifications\BrandedMessage;
use Domain\Fees\PrintDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;

/** Tells a member where their print request stands (paid, printing, ready, collected/delivered, cancelled, refunded). */
final class PrintRequestUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PrintRequestRecord $request)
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
        return BrandedMessage::make(
            subject: 'Your FECAPME print request: '.$this->statusLine(),
            heading: 'Print request #'.$this->request->id,
            intro: [$this->documentLabel().': '.$this->statusLine().'.', $this->hint()],
            actionText: 'View my print requests',
            actionUrl: route('account.print-requests.index'),
            outro: ['Write to '.config('mail.from.address').' with any question.'],
            eyebrow: 'Printing',
            preheader: $this->statusLine(),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Print request '.$this->statusLine(),
            'body' => $this->documentLabel().' (#'.$this->request->id.')',
            'url' => route('account.print-requests.index'),
        ];
    }

    private function documentLabel(): string
    {
        return PrintDocument::tryFrom((string) $this->request->document)?->label() ?? 'Document';
    }

    private function statusLine(): string
    {
        return str_replace('_', ' ', (string) $this->request->status);
    }

    private function hint(): string
    {
        return match ((string) $this->request->status) {
            'ready' => $this->request->delivery_method === 'pickup'
                ? 'It is ready for pick-up at the FECAPME office.'
                : 'It is ready and will be delivered shortly.',
            'refunded' => 'Your payment has been refunded.',
            default => 'We will keep you posted.',
        };
    }
}
