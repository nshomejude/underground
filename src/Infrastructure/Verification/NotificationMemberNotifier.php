<?php

declare(strict_types=1);

namespace Infrastructure\Verification;

use App\Models\User;
use App\Notifications\VerificationDecisionNotification;
use Domain\Verification\Repositories\MemberNotifier;

final class NotificationMemberNotifier implements MemberNotifier
{
    public function decision(int $userId, string $kind, string $status, array $context = []): void
    {
        User::query()->find($userId)?->notify(new VerificationDecisionNotification($kind, $status, $context));
    }
}
