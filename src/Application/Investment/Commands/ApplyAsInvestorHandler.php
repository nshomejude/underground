<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestorProfile;

final class ApplyAsInvestorHandler
{
    public function __invoke(ApplyAsInvestor $command): void
    {
        if (! array_key_exists($command->kind, InvestorProfile::KINDS)) {
            throw RuleViolation::invalid('Choose an investor type.', 'kind');
        }

        $profile = InvestorProfile::query()->where('user_id', $command->userId)->lockForUpdate()->first()
            ?? new InvestorProfile(['user_id' => $command->userId]);

        $profile->fill(['kind' => $command->kind, 'organisation' => $command->organisation, 'bio' => $command->bio]);

        // An approved investor keeps the flag while editing their details; others (re)enter review.
        if ($profile->status !== 'approved') {
            $profile->status = 'pending';
        }

        $profile->save();
    }
}
