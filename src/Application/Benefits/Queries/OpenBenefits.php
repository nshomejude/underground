<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

use Domain\Benefits\BenefitStatus;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Benefits\Models\Benefit;

/** Benefits members can see: published, inside their validity window, from an active partner. */
final class OpenBenefits
{
    /** @return Builder<Benefit> */
    public static function query(): Builder
    {
        $now = now();

        return Benefit::query()
            ->with('partner')
            ->where('status', BenefitStatus::Published->value)
            ->whereHas('partner', fn ($q) => $q->where('is_active', true))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }
}
