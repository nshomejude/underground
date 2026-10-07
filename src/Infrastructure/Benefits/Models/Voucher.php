<?php

declare(strict_types=1);

namespace Infrastructure\Benefits\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Domain\Benefits\VoucherStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $benefit_id
 * @property int $user_id
 * @property string $code
 * @property string $verify_token
 * @property VoucherStatus $status
 * @property CarbonInterface $issued_at
 * @property ?CarbonInterface $expires_at
 * @property ?CarbonInterface $redeemed_at
 * @property ?int $redeemed_by
 * @property ?string $redemption_note
 * @property-read Benefit $benefit
 * @property-read User $user
 */
final class Voucher extends Model
{
    protected $table = 'benefit_vouchers';

    protected $guarded = ['id'];

    protected $hidden = ['verify_token'];

    protected function casts(): array
    {
        return [
            'benefit_id' => 'integer',
            'user_id' => 'integer',
            'redeemed_by' => 'integer',
            'status' => VoucherStatus::class,
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Benefit, $this> */
    public function benefit(): BelongsTo
    {
        return $this->belongsTo(Benefit::class, 'benefit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** issued | redeemed | cancelled | expired (an issued voucher past its expiry). */
    public function displayStatus(): string
    {
        return $this->status === VoucherStatus::Issued && $this->isExpired() ? 'expired' : $this->status->value;
    }

    public function verificationUrl(): string
    {
        return url('/verify/'.$this->verify_token);
    }
}
