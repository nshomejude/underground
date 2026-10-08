<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use Application\Projects\Commands\AddNamedBeneficiary;
use Application\Projects\Commands\AddProjectMilestone;
use Application\Projects\Commands\ApproveProjectExpense;
use Application\Projects\Commands\ChangeProjectStatus;
use Application\Projects\Commands\CompleteProjectMilestone;
use Application\Projects\Commands\DefineProjectKpi;
use Application\Projects\Commands\PublishProjectUpdate;
use Application\Projects\Commands\RecordBeneficiaries;
use Application\Projects\Commands\RecordKpiReading;
use Application\Projects\Commands\RecordManualContribution;
use Application\Projects\Commands\RecordProjectExpense;
use Application\Projects\Commands\UpdateProgrammeContent;
use Application\Projects\Commands\UpdateProjectFunding;
use Application\Projects\Queries\GetProjectAdminView;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Projects\Models\FundedProject;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** /admin/projects/{slug}/transparency: funding, status, KPIs, beneficiaries, milestones, updates, expenses. */
final class ProjectTransparencyAdminController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function show(Request $request, string $project): View
    {
        return view('admin.projects.transparency', $this->ask(new GetProjectAdminView($request->user()->id, $project)));
    }

    public function funding(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::funding());

        return $this->run($project, 'Funding saved.', fn (int $id, int $actor) => new UpdateProjectFunding(
            $actor, $id, isset($d['funding_goal_minor']) ? (int) $d['funding_goal_minor'] : null,
            $d['currency'] ?? (string) config('projects.currency', 'XAF'), $d['start_date'] ?? null, $d['end_date'] ?? null,
            $d['region'] ?? null, $d['summary'] ?? null, $request->boolean('is_public'),
        ));
    }

    public function programme(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::programme());
        foreach (array_keys(AdminRules::PROGRAMME_LISTS) as $list) {
            $d[$list] = AdminRules::parseLines($list, $d[$list] ?? null);
        }

        return $this->run($project, 'Programme content saved.', fn (int $id, int $actor) => new UpdateProgrammeContent($actor, $id, $d));
    }

    public function status(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::status());

        return $this->run($project, 'Status changed.', fn (int $id, int $actor) => new ChangeProjectStatus($actor, $id, $d['status']));
    }

    public function defineKpi(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::kpi());

        return $this->run($project, 'KPI added.', fn (int $id, int $actor) => new DefineProjectKpi(
            $actor, $id, $d['name'], $d['unit'] ?? '', (float) ($d['baseline'] ?? 0), (float) $d['target'],
        ));
    }

    public function kpiReading(Request $request, string $project, int $kpi): RedirectResponse
    {
        $d = $request->validate(AdminRules::reading());

        return $this->run($project, 'Reading recorded.', fn (int $id, int $actor) => new RecordKpiReading($actor, $kpi, (float) $d['value'], $d['as_of']));
    }

    public function beneficiaries(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::beneficiaries());

        return $this->run($project, 'Beneficiaries recorded.', fn (int $id, int $actor) => new RecordBeneficiaries(
            $actor, $id, $d['category'], $d['label'] ?? '', (int) $d['planned'], (int) $d['actual'],
        ));
    }

    public function namedBeneficiary(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'region' => ['nullable', 'string', 'max:120'],
            'consent_public' => ['nullable', 'boolean'],
        ]);

        return $this->run($project, 'Beneficiary added.', fn (int $id, int $actor) => new AddNamedBeneficiary(
            $actor, $id, $d['name'], isset($d['company_id']) ? (int) $d['company_id'] : null, $d['region'] ?? null, $request->boolean('consent_public'),
        ));
    }

    public function milestone(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(['title' => ['required', 'string', 'max:200'], 'due_date' => ['nullable', 'date_format:Y-m-d']]);

        return $this->run($project, 'Milestone added.', fn (int $id, int $actor) => new AddProjectMilestone($actor, $id, $d['title'], $d['due_date'] ?? null));
    }

    public function completeMilestone(string $project, int $milestone): RedirectResponse
    {
        return $this->run($project, 'Milestone completed.', fn (int $id, int $actor) => new CompleteProjectMilestone($actor, $milestone));
    }

    public function publishUpdate(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::update());
        $files = AdminRules::storeAttachments($request);

        return $this->run($project, 'Update published.', fn (int $id, int $actor) => new PublishProjectUpdate($actor, $id, $d['title'], $d['body'], $files));
    }

    public function recordExpense(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate(AdminRules::expense());
        $receipt = AdminRules::storeReceipt($request);

        return $this->run($project, 'Expense recorded.', fn (int $id, int $actor) => new RecordProjectExpense(
            $actor, $id, (int) $d['amount_minor'], $d['category'], $d['supplier'] ?? null, $d['description'], $d['spent_on'], $receipt,
        ));
    }

    public function approveExpense(string $project, int $expense): RedirectResponse
    {
        return $this->run($project, 'Expense approved.', fn (int $id, int $actor) => new ApproveProjectExpense($actor, $expense));
    }

    public function manualContribution(Request $request, string $project): RedirectResponse
    {
        $d = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'source' => ['required', Rule::in(['manual', 'grant'])],
            'display_name' => ['nullable', 'string', 'max:80'],
        ]);

        return $this->run($project, 'Contribution recorded.', fn (int $id, int $actor) => new RecordManualContribution(
            $actor, $id, (int) $d['amount_minor'], $d['source'], $d['display_name'] ?? null, $request->boolean('anonymous'),
        ));
    }

    /** @param callable(int, int): object $command */
    private function run(string $slug, string $status, callable $command): RedirectResponse
    {
        $id = FundedProject::query()->where('slug', $slug)->value('id') ?? throw new NotFoundHttpException;

        try {
            $this->commands->dispatch($command((int) $id, (int) request()->user()->id));
        } catch (RuleViolation $violation) {
            $error = $this->asValidationError($violation);
            if ($error instanceof RuleViolation && $error->status() !== 409 && $error->status() !== 422) {
                throw $error;
            }

            return back()->withErrors([$violation->field() ?? 'project' => $violation->getMessage()]);
        }

        return redirect()->route('admin.projects.transparency.show', $slug)->with('status', $status);
    }

    /** A hidden or unknown project is a plain 404 page on the web (not a reported exception). */
    private function ask(object $query): mixed
    {
        try {
            return $this->queries->ask($query);
        } catch (RuleViolation $violation) {
            throw $violation->status() === 404 ? new NotFoundHttpException($violation->getMessage()) : $violation;
        }
    }
}
