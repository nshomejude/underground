<?php

declare(strict_types=1);

namespace Infrastructure\Fees;

use App\Models\User;
use Domain\Shared\Contracts\CompanyStanding;
use Illuminate\Support\Facades\DB;

/**
 * Decorates the dues-aware standing: a member whose registration fee is still unpaid is not
 * yet active, so not in good standing. Paid or waived registration invoices do not block.
 */
final class RegistrationAwareCompanyStanding implements CompanyStanding
{
    public function __construct(private readonly CompanyStanding $inner) {}

    public function isInGoodStanding(int $userId): bool
    {
        return $this->inner->isInGoodStanding($userId) && ! self::registrationOutstanding($userId);
    }

    /** The decorated standing (the dues-aware one in production). */
    public function inner(): CompanyStanding
    {
        return $this->inner;
    }

    public static function registrationOutstanding(int $userId): bool
    {
        $email = User::query()->whereKey($userId)->value('email');

        return DB::table('registration_invoices')
            ->where('status', 'issued')
            ->where(function ($q) use ($userId, $email): void {
                $q->where('user_id', $userId);
                if (is_string($email)) {
                    $q->orWhere(fn ($q) => $q->whereNull('user_id')->where('email', mb_strtolower($email)));
                }
            })
            ->exists();
    }
}
