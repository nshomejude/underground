<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use Application\Projects\Commands\ContributeToProject;
use Application\Projects\Queries\GetProjectTransparency;
use Application\Projects\Queries\ListProjectContributions;
use Application\Projects\Queries\ListProjectExpenses;
use Application\Projects\Queries\ListProjectUpdates;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\ProjectsAccess;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Public transparency page and contribution flow; same handlers as the API. */
final class ProjectPageController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(private readonly CommandBus $commands, private readonly QueryBus $queries) {}

    public function show(string $slug): View
    {
        return view('projects.show', [
            'project' => $this->ask(new GetProjectTransparency($slug)),
            'updates' => $this->ask(new ListProjectUpdates($slug, null, 10))['data'],
            'contributions' => $this->ask(new ListProjectContributions($slug, null, 20))['data'],
            'expenses' => $this->ask(new ListProjectExpenses($slug, null, 20))['data'],
        ]);
    }

    public function contribute(string $slug): View
    {
        return view('projects.contribute', ['project' => $this->ask(new GetProjectTransparency($slug))]);
    }

    public function storeContribution(Request $request, string $slug, ProjectsAccess $access): RedirectResponse
    {
        $project = $this->visible($access, $slug);
        $data = $request->validate(ContributionRules::rules());

        try {
            $intentId = $this->commands->dispatch(new ContributeToProject(
                projectId: (int) $project->id,
                payerUserId: $request->user()?->id,
                amountMinor: (int) $data['amount_minor'],
                msisdn: $data['msisdn'],
                channel: $data['channel'] ?? null,
                displayName: $data['display_name'] ?? null,
                anonymous: $request->boolean('anonymous'),
                // Scoped per user (or guest session) so one client cannot squat another's key (L5).
                idempotencyKey: 'proj:'.($request->user()?->id ?? 's:'.$request->session()->getId()).':'
                    .mb_substr((string) ($request->header('Idempotency-Key') ?: Str::uuid()), 0, 150),
            ));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return redirect()->to(url('/payments/'.$intentId));
    }

    /** Receipts of recorded expenses on public projects are part of the public record. */
    public function receipt(int $expense, ProjectsAccess $access): StreamedResponse
    {
        $row = ProjectExpense::query()->whereKey($expense)->where('status', 'recorded')->whereNotNull('receipt_path')->first();
        if ($row === null) {
            throw new NotFoundHttpException;
        }
        $this->visible($access, (string) $row->project_id);

        return Storage::disk((string) config('projects.receipts_disk', 'local'))->download($row->receipt_path, 'receipt-'.$row->id.'.'.pathinfo($row->receipt_path, PATHINFO_EXTENSION));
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

    private function visible(ProjectsAccess $access, string $project): FundedProject
    {
        try {
            return $access->visible($project);
        } catch (RuleViolation $violation) {
            throw new NotFoundHttpException($violation->getMessage());
        }
    }
}
