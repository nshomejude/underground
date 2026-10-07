<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals;

use App\Notifications\BrandedMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A queued update about a proposal (submitted, ready for review, reviewed, put to the vote). */
final class ProposalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $stage,
        public readonly int $proposalId,
        public readonly string $title,
        public readonly string $subject,
        public readonly string $line,
        public readonly string $url,
    ) {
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
            subject: $this->subject,
            heading: 'A proposal has',
            headingEm: 'moved on.',
            intro: [$this->line],
            actionText: 'Open the Proposal',
            actionUrl: $this->url,
            outro: ['You receive this because you take part in member proposals.'],
            eyebrow: 'Member proposals',
            preheader: $this->subject,
            summary: [['Proposal', $this->title]],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'stage' => 'proposal_'.$this->stage,
            'title' => $this->subject,
            'body' => $this->line,
            'url' => $this->url,
            'proposal_id' => $this->proposalId,
        ];
    }
}
