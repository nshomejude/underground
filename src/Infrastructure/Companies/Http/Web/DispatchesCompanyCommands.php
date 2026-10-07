<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Shared\Bus\CommandBus;

/** Web side: dispatch, turn field-level rule violations into form errors, then go back with a flash. */
trait DispatchesCompanyCommands
{
    abstract protected function bus(): CommandBus;

    protected function run(object $command, string $status, ?string $redirectTo = null): RedirectResponse
    {
        try {
            $this->bus()->dispatch($command);
        } catch (RuleViolation $violation) {
            if ($violation->field() !== null || $violation->status() === 422 || $violation->status() === 409) {
                throw ValidationException::withMessages([$violation->field() ?? 'company' => $violation->getMessage()]);
            }

            throw $violation;
        }

        return ($redirectTo === null ? back() : redirect($redirectTo))->with('status', $status);
    }
}
