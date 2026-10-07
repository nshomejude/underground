<?php

declare(strict_types=1);

namespace Application\Payments\Support;

use App\Models\User;
use Domain\Payments\PaymentIntent;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Gate;
use Shared\Api\StaffApiGuard;

/**
 * Who may do what with payments. Members see and start only their own payments; finance staff
 * (the `finance` gate) see all of them and record manual payments, refunds and resolutions.
 * Unknown or foreign intents are reported as not found (404), never forbidden.
 */
final class PaymentPolicy
{
    /** A null actor is the system (console, queue): it may start payments for anyone. */
    public function authorizeInitiate(?string $actorId, ?int $payerUserId): void
    {
        if ($actorId === null || $payerUserId === null || $actorId === (string) $payerUserId) {
            return;
        }

        if (! $this->isFinance($actorId)) {
            throw RuleViolation::forbidden('You can only start payments for yourself.');
        }
    }

    public function canView(?string $actorId, PaymentIntent $intent): bool
    {
        if ($actorId === null) {
            return false;
        }

        return ($intent->payerUserId !== null && (string) $intent->payerUserId === $actorId) || $this->isFinance($actorId);
    }

    public function authorizeFinance(?string $actorId): void
    {
        if ($actorId === null || ! $this->isFinance($actorId)) {
            throw RuleViolation::forbidden('Only finance staff can do this.');
        }
    }

    public function isFinance(string $actorId): bool
    {
        $user = User::query()->find((int) $actorId);

        // Finance staff with admin 2FA (also when reached through an API key).
        return $user instanceof User && StaffApiGuard::isFinance($user);
    }
}
