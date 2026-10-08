<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Domain\Projects\FundingProgress;
use Domain\Projects\ProjectStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The Projects-context view of a `projects` row (the Content context keeps its own
 * ProjectRecord for the /projects cards). Funding figures are derived, never edited.
 */
final class FundedProject extends Model
{
    protected $table = 'projects';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'funding_goal_minor' => 'integer',
            'raised_minor' => 'integer',
            'is_public' => 'boolean',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'launch_date' => 'immutable_date',
            'features' => 'array',
            'objectives' => 'array',
            'activities' => 'array',
            'partners' => 'array',
            'faq' => 'array',
            'documents' => 'array',
        ];
    }

    /** Publicly visible: flagged public and past draft. @param Builder<self> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_public', true)->where('status', '!=', ProjectStatus::Draft->value);
    }

    public function isVisible(): bool
    {
        return $this->is_public && $this->status->isPubliclyVisible();
    }

    /** @return HasMany<ProjectContribution, $this> */
    public function contributions(): HasMany
    {
        return $this->hasMany(ProjectContribution::class, 'project_id');
    }

    /** @return HasMany<ProjectExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'project_id');
    }

    /** @return HasMany<ProjectKpi, $this> */
    public function kpis(): HasMany
    {
        return $this->hasMany(ProjectKpi::class, 'project_id');
    }

    /** @return HasMany<ProjectUpdate, $this> */
    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class, 'project_id');
    }

    /** @return HasMany<ProjectBeneficiaryReport, $this> */
    public function beneficiaryReports(): HasMany
    {
        return $this->hasMany(ProjectBeneficiaryReport::class, 'project_id');
    }

    /** @return HasMany<ProjectBeneficiary, $this> */
    public function beneficiaries(): HasMany
    {
        return $this->hasMany(ProjectBeneficiary::class, 'project_id');
    }

    /** @return HasMany<ProjectMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id');
    }

    /** Raised is the SUM of confirmed contributions (source of truth), spent the sum of recorded expenses. */
    public function funding(): FundingProgress
    {
        return new FundingProgress(
            goalMinor: $this->funding_goal_minor,
            raisedMinor: (int) $this->contributions()->where('status', 'confirmed')->sum('amount_minor'),
            spentMinor: (int) $this->expenses()->where('status', 'recorded')->sum('amount_minor'),
            currency: (string) ($this->currency ?? 'XAF'),
        );
    }

    /** Cheap list figure from the cached column (maintained by the confirmation handler). */
    public function cachedFunding(): FundingProgress
    {
        return new FundingProgress($this->funding_goal_minor, (int) $this->raised_minor, 0, (string) ($this->currency ?? 'XAF'));
    }
}
