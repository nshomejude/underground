<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use App\Models\User;
use Application\Companies\Support\CompanyAccess;
use Domain\Investment\ValueObjects\OpportunityStatus;
use Domain\Shared\Contracts\CurrentCompany;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Infrastructure\Investment\Models\InvestmentDocument;
use Infrastructure\Investment\Models\InvestmentInterest;
use Infrastructure\Investment\Models\InvestmentOpportunity;
use Infrastructure\Investment\Models\InvestorProfile;

/**
 * Who may see and do what in the Investment context.
 *
 * - Audience (browse/search/show published rounds, follow): staff admins, verified investors and users who act for a company.
 * - Interest and data-room requests: verified investors only.
 * - Managing a round, its documents and access decisions: the company owner/admin (or a staff admin).
 * - Data-room documents: the company, staff admins and investors whose access was granted.
 * - Anyone outside the audience, or blocked with a user of the company, is told the round does not exist (404).
 */
final class InvestmentAccess
{
    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly CurrentCompany $currentCompany,
    ) {}

    public function isAdmin(int $userId): bool
    {
        return $this->companies->isAdmin($userId);
    }

    public function isInvestor(int $userId): bool
    {
        return InvestorProfile::query()->where('user_id', $userId)->where('status', 'approved')->exists();
    }

    public function companyIdFor(int $userId): ?int
    {
        return $this->currentCompany->idFor($userId);
    }

    public function myCompanyId(int $userId): int
    {
        return $this->companyIdFor($userId) ?? throw RuleViolation::notFound('You do not act for a company yet.');
    }

    public function isAudience(int $userId): bool
    {
        return $this->isAdmin($userId) || $this->isInvestor($userId) || $this->companyIdFor($userId) !== null;
    }

    public function assertAudience(int $userId): void
    {
        if (! $this->isAudience($userId)) {
            throw RuleViolation::notFound('Investment opportunities are open to verified investors and member companies.');
        }
    }

    public function assertInvestor(int $userId): void
    {
        if (! $this->isInvestor($userId)) {
            throw RuleViolation::forbidden('Only verified investors can do this. Apply for investor verification first.');
        }
    }

    /** Rounds a non-admin outsider may see: published, not hidden, company active, no block with the viewer. */
    public function visibleTo(Builder $query, int $viewerId): Builder
    {
        $query->where('investment_opportunities.status', OpportunityStatus::Published->value)
            ->where('investment_opportunities.is_hidden', false)
            ->whereIn('investment_opportunities.company_id', DB::table('companies')->select('id')->where('status', 'active')->whereNull('deleted_at'));

        return $query->whereNotIn('investment_opportunities.company_id', $this->blockedCompanyIds($viewerId));
    }

    /** Companies with a user who blocked the viewer or was blocked by them (network blocks, either direction). */
    public function blockedCompanyIds(int $viewerId): \Illuminate\Database\Query\Builder
    {
        $others = DB::table('connections')->where('status', 'blocked')
            ->where(fn ($q) => $q->where('requester_id', $viewerId)->orWhere('addressee_id', $viewerId))
            ->selectRaw('CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END AS other_id', [$viewerId]);

        return DB::table('company_members')->select('company_id')->whereIn('user_id', DB::query()->fromSub($others, 'b')->select('other_id'));
    }

    public function isBlocked(int $viewerId, int $companyId): bool
    {
        return $this->blockedCompanyIds($viewerId)->where('company_id', $companyId)->exists();
    }

    /** Loads a round the viewer may see (managers and admins see their drafts and closed rounds too). */
    public function view(int $opportunityId, int $viewerId): InvestmentOpportunity
    {
        $opportunity = InvestmentOpportunity::query()->find($opportunityId) ?? throw RuleViolation::notFound('Opportunity not found.');

        if ($this->isAdmin($viewerId) || $this->companyIdFor($viewerId) === $opportunity->company_id) {
            return $opportunity;
        }

        $this->assertAudience($viewerId);

        $visible = $this->visibleTo(InvestmentOpportunity::query()->whereKey($opportunityId), $viewerId)->exists();
        $closedButEngaged = $opportunity->status === OpportunityStatus::Closed->value && ! $opportunity->is_hidden
            && ! $this->isBlocked($viewerId, $opportunity->company_id)
            && InvestmentInterest::query()->where('opportunity_id', $opportunityId)->where('investor_id', $viewerId)->exists();

        if (! $visible && ! $closedButEngaged) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        return $opportunity;
    }

    /** Loads and locks a round for a change by its company's owner/admin (or a staff admin). */
    public function manage(int $opportunityId, int $actorId): InvestmentOpportunity
    {
        $opportunity = InvestmentOpportunity::query()->whereKey($opportunityId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Opportunity not found.');

        if (! $this->isAdmin($actorId) && $this->companyIdFor($actorId) !== $opportunity->company_id) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        $this->companies->manage($opportunity->company_id, $actorId);

        return $opportunity;
    }

    public function canManage(InvestmentOpportunity $opportunity, int $userId): bool
    {
        if ($this->isAdmin($userId)) {
            return true;
        }

        return $this->companyIdFor($userId) === $opportunity->company_id
            && $this->companies->roleOf($opportunity->company_id, $userId)?->canManageProfile() === true;
    }

    /**
     * The whole data room: the company's owner/admin (not its staff role), staff admins, or an
     * investor whose data-room access was granted. Company staff only get the documents the
     * owner/admin flagged for them (canOpenDocument).
     */
    public function canOpenDataRoom(InvestmentOpportunity $opportunity, int $userId): bool
    {
        if ($this->canManage($opportunity, $userId)) {
            return true;
        }

        return $this->isInvestor($userId) && ! $this->isBlocked($userId, $opportunity->company_id)
            && InvestmentInterest::query()->where('opportunity_id', $opportunity->id)->where('investor_id', $userId)->where('access', 'granted')->exists();
    }

    public function canOpenDocument(InvestmentOpportunity $opportunity, InvestmentDocument $document, int $userId): bool
    {
        if ($this->canOpenDataRoom($opportunity, $userId)) {
            return true;
        }

        return $document->staff_visible === true && $this->companyIdFor($userId) === $opportunity->company_id;
    }

    /** Financial statements, their revisions and attachments: the company's owner/admin only (M5). */
    public function canReadFinancials(int $companyId, int $userId): bool
    {
        return $this->companies->roleOf($companyId, $userId)?->canManageProfile() === true;
    }

    public function adminOnly(int $actorId): void
    {
        $this->companies->adminOnly($actorId);
    }

    /**
     * Financial review and the staff financials list require the `finance` gate (admin + is_finance),
     * checked here as well as on the route so an API twin cannot skip it.
     */
    public function financeOnly(int $actorId): void
    {
        $user = User::query()->find($actorId);

        if ($user === null || ! Gate::forUser($user)->allows('finance')) {
            throw RuleViolation::forbidden('Only finance staff can do this.');
        }
    }

    public function log(?int $opportunityId, ?int $actorId, string $action, ?string $subjectType = null, ?int $subjectId = null, ?string $note = null): void
    {
        DB::table('investment_activity')->insert([
            'opportunity_id' => $opportunityId, 'actor_id' => $actorId, 'action' => $action,
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'note' => $note, 'created_at' => now(),
        ]);
    }
}
