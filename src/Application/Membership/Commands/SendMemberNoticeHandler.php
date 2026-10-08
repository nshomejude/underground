<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use App\Models\User;
use App\Notifications\MemberNoticeNotification;
use Domain\Membership\Events\MemberAdministered;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Notification;
use Shared\Outbox\Outbox;

final class SendMemberNoticeHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(SendMemberNotice $command): void
    {
        $row = MemberRow::lock($command->reference);
        $subject = trim($command->subject);
        $body = trim($command->body);

        if ($subject === '' || $body === '') {
            throw RuleViolation::invalid('A notice needs a subject and a message.', 'body');
        }

        $notification = new MemberNoticeNotification($subject, $body, (string) $row->applicant_name);
        $user = User::query()->where('email', mb_strtolower((string) $row->email))->first();

        if ($user !== null) {
            $user->notify($notification);
        } else {
            Notification::route('mail', (string) $row->email)->notify($notification);
        }

        $this->outbox->record(new MemberAdministered(MemberAdministered::NOTICE_SENT, $command->reference, (string) $command->adminId, [
            'subject' => $subject,
            'user_id' => $user?->id,
        ]));
    }
}
