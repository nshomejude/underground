<?php

declare(strict_types=1);

namespace Domain\Messaging\Policies;

use Domain\Messaging\Exceptions\MessagingRuleViolation;
use Domain\Messaging\ValueObjects\ConversationRef;

/**
 * Who may read, write and report inside a conversation. Messaging happens only between the two
 * parties of an accepted connection; nothing else grants access.
 */
final class MessagingPolicy
{
    public const MAX_LENGTH = 2000;

    /** The same text may be sent at most this many times inside the repeat window. */
    public const REPEAT_LIMIT = 2;

    public const REPEAT_WINDOW_MINUTES = 2;

    /** Not a party: 404 (existence is not revealed). A party of a no-longer-accepted connection: 403. */
    public function assertCanAccess(ConversationRef $conversation, int $userId): void
    {
        if (! $conversation->hasParty($userId)) {
            throw MessagingRuleViolation::notFound();
        }

        if (! $conversation->isOpen()) {
            throw MessagingRuleViolation::closed();
        }
    }

    public function assertCanSend(ConversationRef $conversation, int $senderId): void
    {
        if (! $conversation->isOpen() || ! $conversation->hasParty($senderId)) {
            throw MessagingRuleViolation::cannotSend();
        }
    }

    /** Trims and checks the text; returns what is stored. */
    public function normaliseBody(string $body): string
    {
        $body = trim(str_replace("\r\n", "\n", $body));

        if ($body === '') {
            throw MessagingRuleViolation::empty();
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw MessagingRuleViolation::tooLong(self::MAX_LENGTH);
        }

        return $body;
    }

    public function assertNotRepeated(int $identicalRecentMessages): void
    {
        if ($identicalRecentMessages >= self::REPEAT_LIMIT) {
            throw MessagingRuleViolation::repeated();
        }
    }

    /** Only the other party's messages can be reported. */
    public function assertCanReport(int $reporterId, int $messageSenderId): void
    {
        if ($messageSenderId === $reporterId) {
            throw MessagingRuleViolation::ownMessage();
        }
    }

    public function cleanReason(?string $reason): ?string
    {
        return $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
    }
}
