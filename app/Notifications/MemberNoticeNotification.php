<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A formal notice written by staff on the admin member page. */
final class MemberNoticeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $subject, public readonly string $body, public readonly string $name)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return BrandedMessage::make(
            subject: $this->subject,
            heading: $this->subject,
            intro: array_values(array_filter(preg_split('/\R{2,}/', $this->body) ?: [])),
            actionText: __('admin_member.notice.mail_action'),
            actionUrl: route('account.show'),
            eyebrow: __('admin_member.notice.mail_eyebrow'),
            preheader: mb_substr($this->body, 0, 120),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'stage' => 'notice',
            'title' => $this->subject,
            'body' => mb_substr($this->body, 0, 500),
            'url' => route('account.show'),
        ];
    }
}
