<?php

declare(strict_types=1);

namespace Infrastructure\Petitions\Models;

use App\Models\User;
use DateTimeImmutable;
use Domain\Petitions\Petition;
use Domain\Petitions\PetitionOutcome;
use Domain\Petitions\PetitionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $demands
 * @property string $target_authority
 * @property ?string $category
 * @property int $created_by
 * @property string $status
 * @property ?string $outcome
 * @property int $signature_goal
 * @property int $signatures_count
 * @property Carbon $closes_at
 * @property ?Carbon $opened_at
 * @property ?Carbon $closed_at
 * @property ?Carbon $delivered_at
 */
final class PetitionModel extends Model
{
    protected $table = 'petitions';

    /** @var list<string> */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'closes_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'signature_goal' => 'integer',
            'signatures_count' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(PetitionSignatureModel::class, 'petition_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(PetitionCertificateModel::class, 'petition_id');
    }

    public function statusEnum(): PetitionStatus
    {
        return PetitionStatus::from($this->status);
    }

    public function toDomain(): Petition
    {
        return new Petition(
            id: $this->id,
            createdBy: $this->created_by,
            status: $this->statusEnum(),
            signatureGoal: $this->signature_goal,
            closesAt: DateTimeImmutable::createFromInterface($this->closes_at),
            signatures: $this->signatures_count,
            outcome: $this->outcome !== null ? PetitionOutcome::from($this->outcome) : null,
        );
    }

    public function absorb(Petition $petition): self
    {
        $this->status = $petition->status()->value;
        $this->outcome = $petition->outcome()?->value;
        $this->signatures_count = $petition->signatures();

        return $this;
    }

    public function isPublic(): bool
    {
        return in_array($this->status, PetitionStatus::public(), true);
    }

    public function progressPercent(): int
    {
        return $this->signature_goal > 0 ? (int) min(100, floor($this->signatures_count * 100 / $this->signature_goal)) : 0;
    }
}
