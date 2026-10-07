<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Petitions;

use Application\Petitions\Commands\ClosePetition;
use Application\Petitions\Commands\DeliverPetition;
use Application\Petitions\Commands\ModeratePetition;
use Application\Petitions\Commands\RevokePetitionCertificate;
use Application\Petitions\Queries\GetCertificatePdf;
use Application\Petitions\Queries\GetPetition;
use Application\Petitions\Queries\ListPetitions;
use Domain\Petitions\PetitionStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Admin moderation: approve or reject submissions, close early, record delivery, revoke certificates. */
final class PetitionAdminController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString() ?: null;

        return view('admin.petitions.index', [
            'page' => $this->queries->ask(new ListPetitions(
                (int) $request->user()->id, $status, admin: true,
                cursor: $request->string('cursor')->toString() ?: null, limit: 30,
                search: $request->string('q')->toString() ?: null,
            )),
            'status' => $status,
            'q' => $request->string('q')->toString(),
            'statuses' => array_map(static fn (PetitionStatus $s) => $s->value, PetitionStatus::cases()),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $view = $this->ask(new GetPetition($id, (int) $request->user()->id, true));

        return view('admin.petitions.show', [
            'view' => $view,
            'certificates' => PetitionCertificateModel::query()->where('petition_id', $id)->orderBy('id')->limit(200)->get(),
            'history' => DB::table('petition_history')->where('petition_id', $id)->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    public function moderate(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->run(new ModeratePetition($id, (int) $request->user()->id, $data['decision'] === 'approve', $data['note'] ?? null));

        return back()->with('status', $data['decision'] === 'approve' ? 'Petition opened for signatures.' : 'Petition rejected.');
    }

    public function close(Request $request, int $id): RedirectResponse
    {
        $outcome = $this->run(new ClosePetition($id, (int) $request->user()->id));

        return back()->with('status', 'Petition closed: '.$outcome.'.');
    }

    public function deliver(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->run(new DeliverPetition($id, (int) $request->user()->id, $data['note']));

        return back()->with('status', 'Delivery recorded.');
    }

    public function revokeCertificate(Request $request, int $certificate): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->run(new RevokePetitionCertificate($certificate, (int) $request->user()->id, $data['reason']));

        return back()->with('status', 'Certificate revoked.');
    }

    public function certificate(Request $request, int $id): Response
    {
        return PetitionController::pdf($this->ask(new GetCertificatePdf($id, (int) $request->user()->id, GetCertificatePdf::RECORD, true)));
    }

    private function run(object $command): mixed
    {
        try {
            return $this->commands->dispatch($command);
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            throw ValidationException::withMessages([$violation->field() ?? 'petition' => $violation->getMessage()]);
        }
    }

    /** Queries that 404 become a plain HTTP 404 on the web. */
    private function ask(object $query): mixed
    {
        try {
            return $this->queries->ask($query);
        } catch (RuleViolation $violation) {
            abort($violation->status(), $violation->getMessage());
        }
    }
}
