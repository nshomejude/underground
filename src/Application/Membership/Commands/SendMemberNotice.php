<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

/** Staff send a formal notice to a member (email, plus the dashboard when they have an account). */
final readonly class SendMemberNotice
{
    public function __construct(public string $reference, public string $subject, public string $body, public int $adminId) {}
}
