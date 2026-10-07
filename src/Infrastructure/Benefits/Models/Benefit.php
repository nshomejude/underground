<?php

declare(strict_types=1);

namespace Infrastructure\Benefits\Models;

use Carbon\CarbonInterface;
use DateTimeImmutable;
use Domain\Benefits\BenefitStatus;
use Domain\Benefits\BenefitTerms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $partner_id
 * @property string $title
 * @property string $slug
 * @property string $category
 * @property string $summary
 * @property ?string $description
 * @property ?string $terms
 * @property string $kind
 * @property ?int $value
 * @property string $currency
 * @property int $min_tier_rank
 * @property bool $requires_good_standing
 * @property ?int $per_member_limit
 * @property ?int $total_limit
 * @property int $claimed_count
 * @property ?CarbonInterface $starts_at
 * @property ?CarbonInterface $ends_at
 * @property BenefitStatus $status
 * @property-read BenefitPartner $partner
 */
final class Benefit extends Model
{
    protected $table = 'benefits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'partner_id' => 'integer',
            'value' => 'integer',
            'min_tier_rank' => 'integer',
            'requires_good_standing' => 'boolean',
            'per_member_limit' => 'integer',
            'total_limit' => 'integer',
            'claimed_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => BenefitStatus::class,
        ];
    }

    /** @return BelongsTo<BenefitPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(BenefitPartner::class, 'partner_id');
    }

    /** @return HasMany<Voucher, $this> */
    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class, 'benefit_id');
    }

    public function terms(): BenefitTerms
    {
        return new BenefitTerms(
            status: $this->status,
            minTierRank: $this->min_tier_rank,
            requiresGoodStanding: $this->requires_good_standing,
            perMemberLimit: $this->per_member_limit,
            totalLimit: $this->total_limit,
            claimedCount: $this->claimed_count,
            startsAt: $this->starts_at?->toDateTimeImmutable(),
            endsAt: $this->ends_at?->toDateTimeImmutable(),
        );
    }

    public function isOpen(): bool
    {
        return $this->terms()->isOpenAt(new DateTimeImmutable);
    }
}
