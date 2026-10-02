<?php

declare(strict_types=1);

namespace Domain\Messaging\Exceptions;

use Shared\Exceptions\DomainRuleViolation;

/** A messaging rule was broken; the message is safe to show to the member. */
final class MessagingRuleViolation extends DomainRuleViolation
{
    /** Outsiders learn nothing about whether a conversation exists. */
    public static function notFound(): self
    {
        return new self('Conversation not found.', 'conversation-not-found', 404);
    }

    public static function closed(): self
    {
        return new self('This conversation is closed.', 'conversation-closed', 403);
    }

    public static function cannotSend(): self
    {
        return new self('This conversation is closed, so messages can no longer be sent.', 'message-rejected', 422);
    }

    public static function repeated(): self
    {
        return new self('You have sent this exact message several times already. Please wait a moment before repeating it.', 'message-repeated', 422);
    }

    public static function tooLong(int $max): self
    {
        return new self("Messages can be up to {$max} characters.", 'message-too-long', 422);
    }

    public static function empty(): self
    {
        return new self('Write a message before sending.', 'message-empty', 422);
    }

    public static function ownMessage(): self
    {
        return new self('You cannot report your own message.', 'cannot-report-own-message', 403);
    }

    public static function messageNotFound(): self
    {
        return new self('Message not found.', 'message-not-found', 404);
    }
}
