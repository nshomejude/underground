<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\Exceptions\VerificationException;
use Illuminate\Validation\ValidationException;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Dispatches Verification commands and queries and translates domain exceptions into HTTP responses. */
trait BridgesVerification
{
    protected function command(object $command): mixed
    {
        try {
            return app(CommandBus::class)->dispatch($command);
        } catch (VerificationException $e) {
            $this->translate($e);
        }
    }

    protected function query(object $query): mixed
    {
        try {
            return app(QueryBus::class)->ask($query);
        } catch (VerificationException $e) {
            $this->translate($e);
        }
    }

    protected function translate(VerificationException $e): never
    {
        if ($e instanceof RuleViolated && $e->field() !== null) {
            throw ValidationException::withMessages([$e->field() => $e->getMessage()]);
        }

        abort($e->httpStatus(), $e->getMessage());
    }
}
