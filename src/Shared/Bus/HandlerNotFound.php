<?php

declare(strict_types=1);

namespace Shared\Bus;

use LogicException;

final class HandlerNotFound extends LogicException
{
    public static function for(object $message, string $handlerClass): self
    {
        return new self(sprintf('No handler %s found for %s.', $handlerClass, $message::class));
    }
}
