<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\Models\ProjectContribution;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\Models\ProjectHistory;
use Infrastructure\Projects\Models\ProjectMilestone;
use Infrastructure\Projects\Models\ProjectUpdate;
use Infrastructure\Projects\ProjectsAccess;

final class GetProjectAdminViewHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array<string, mixed> */
    public function __invoke(GetProjectAdminView $q): array
    {
        $this->access->assertAdmin($q->actorId);
        $p = FundedProject::query()->where('slug', $q->slug)->first() ?? throw RuleViolation::notFound('Project not found.');

        return [
            'project' => $p,
            'funding' => $p->funding()->toArray(),
            'can_finance' => $this->access->isFinance($q->actorId),
            'kpis' => $p->kpis()->with('readings')->orderBy('id')->get()->map(fn ($k) => ProjectPresenter::kpi($k))->all(),
            'beneficiaries' => ProjectPresenter::beneficiaries($p, includePrivate: true),
            'milestones' => ProjectMilestone::query()->where('project_id', $p->id)->orderBy('position')->get(),
            'updates' => ProjectUpdate::query()->with('attachments')->where('project_id', $p->id)->latest('id')->limit(20)->get(),
            'expenses' => ProjectExpense::query()->where('project_id', $p->id)->latest('id')->limit(50)->get(),
            'contributions' => ProjectContribution::query()->where('project_id', $p->id)->latest('id')->limit(50)->get(),
            'programme_files' => ProgrammeFile::query()->where('project_id', $p->id)->orderBy('kind')->orderBy('position')->get()->groupBy('kind'),
            'history' => ProjectHistory::query()->where('project_id', $p->id)->latest('id')->limit(30)->get(),
        ];
    }
}
