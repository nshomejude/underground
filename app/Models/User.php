<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Shared\Support\RequestMemo;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        // Keep the profile's denormalised directory search column in step with a rename.
        static::updated(function (self $user): void {
            if ($user->wasChanged('name') && ($profile = $user->profile()->first()) !== null) {
                $profile->forceFill(['search_text' => MemberProfile::searchTextFor($profile, $user->name)])->saveQuietly();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** Emails are stored lowercased so lookups and joins are plain equality. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    /**
     * Send the on-brand password reset notification instead of the
     * framework's generic default.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Send the on-brand email verification notification instead of the
     * framework's generic default.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasPendingTwoFactorSetup(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at === null;
    }

    /** The decrypted Base32 TOTP secret, or null if none/unreadable. */
    public function twoFactorSecret(): ?string
    {
        if ($this->two_factor_secret === null) {
            return null;
        }

        try {
            return decrypt($this->two_factor_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    public function recoveryCodeHashes(): array
    {
        if ($this->two_factor_recovery_codes === null) {
            return [];
        }

        $decoded = json_decode($this->two_factor_recovery_codes, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    public function recoveryCodesRemaining(): int
    {
        return count($this->recoveryCodeHashes());
    }

    public function profile(): HasOne
    {
        return $this->hasOne(MemberProfile::class);
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    public function companyVerifications(): HasMany
    {
        return $this->hasMany(CompanyVerification::class);
    }

    /** True when the member holds an approved, unexpired identity verification. */
    public function isIdentityVerified(): bool
    {
        // Memoized per HTTP request (standings and views ask 13-78x per page);
        // IdentityVerification::saved/deleted forgets it.
        return RequestMemo::remember('user.identity_verified:'.$this->getKey(), fn (): bool => $this->identityVerifications()
            ->where('status', 'approved')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists());
    }

    /** True when the member holds an approved, unexpired company verification. */
    public function isCompanyVerified(): bool
    {
        return $this->companyVerifications()
            ->where('status', 'approved')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
