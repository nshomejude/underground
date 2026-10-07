<?php

declare(strict_types=1);

namespace Tests\Feature\Benefits;

use App\Models\User;
use Domain\Benefits\BenefitStatus;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;
use Tests\Feature\Network\NetworkTestCase;

abstract class BenefitsTestCase extends NetworkTestCase
{
    protected function partner(?User $operator = null, array $attributes = []): BenefitPartner
    {
        static $n = 0;
        $n++;

        return BenefitPartner::query()->create($attributes + [
            'name' => 'Partner '.$n, 'slug' => 'partner-'.$n, 'user_id' => $operator?->id, 'is_active' => true,
        ]);
    }

    protected function benefit(array $attributes = [], ?BenefitPartner $partner = null): Benefit
    {
        static $n = 0;
        $n++;

        return Benefit::query()->create($attributes + [
            'partner_id' => ($partner ?? $this->partner())->id,
            'title' => 'Benefit '.$n, 'slug' => 'benefit-'.$n, 'category' => 'logistics',
            'summary' => 'Ten percent off freight.', 'kind' => 'discount_fixed', 'value' => 5000, 'currency' => 'XAF',
            'min_tier_rank' => 1, 'status' => BenefitStatus::Published,
        ]);
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
    }
}
