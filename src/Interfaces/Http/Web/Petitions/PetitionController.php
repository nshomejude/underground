<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Petitions;

use Application\Petitions\Commands\CreatePetition;
use Application\Petitions\Commands\IssueSignatoryCertificate;
use Application\Petitions\Commands\RevokeSignature;
use Application\Petitions\Commands\SignPetition;
use Application\Petitions\Queries\GetCertificatePdf;
use Application\Petitions\Queries\GetPetition;
use Application\Petitions\Queries\ListPetitions;
use Application\Petitions\Queries\PetitionView;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Interfaces\Http\Web\Petitions\Requests\StorePetitionRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member pages: browse, start, sign and download certificates. Every action goes through the bus. */
final class PetitionController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request, CompanyStanding $standing): View
    {
        $userId = (int) $request->user()->id;
        $status = $request->string('status')->toString() ?: null;

        return view('petitions.index', [
            'page' => $this->queries->ask(new ListPetitions($userId, $status, cursor: $request->string('cursor')->toString() ?: null, limit: 20, search: $request->string('q')->toString() ?: null)),
            'mine' => $this->queries->ask(new ListPetitions($userId, mine: true, limit: 10))['data'],
            'status' => $status,
            'q' => $request->string('q')->toString(),
            'canCreate' => $standing->isInGoodStanding($userId),
        ]);
    }

    public function create(Request $request, CompanyStanding $standing): View
    {
        abort_unless($standing->isInGoodStanding((int) $request->user()->id), 403, 'Only members in good standing can start a petition.');

        return view('petitions.create', ['categories' => (array) config('network.sectors', [])]);
    }

    public function store(StorePetitionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $id = $this->run(new CreatePetition(
            actorId: (int) $request->user()->id,
            title: $data['title'],
            summary: $data['summary'],
            demands: $data['demands'],
            targetAuthority: $data['target_authority'],
            category: $data['category'] ?? null,
            signatureGoal: (int) $data['signature_goal'],
            closesAt: (string) $data['closes_at'],
        ));

        $view = $this->view($request, (string) $id);

        return redirect()->route('petitions.show', $view->petition->slug)
            ->with('status', 'Your petition was submitted. A moderator will review it before it opens for signatures.');
    }

    public function show(Request $request, string $slug): View
    {
        return view('petitions.show', ['view' => $this->view($request, $slug)]);
    }

    public function sign(Request $request, string $slug): RedirectResponse
    {
        $data = $request->validate([
            'signer_role' => ['nullable', 'string', 'max:120'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $view = $this->view($request, $slug);

        $this->run(new SignPetition(
            $view->petition->id, (int) $request->user()->id,
            $data['signer_role'] ?? null, $data['comment'] ?? null, $request->ip(),
        ));

        return redirect()->route('petitions.show', $slug)->with('status', 'Thank you. Your signature was recorded.');
    }

    public function unsign(Request $request, string $slug): RedirectResponse
    {
        $view = $this->view($request, $slug);
        $this->run(new RevokeSignature($view->petition->id, (int) $request->user()->id));

        return redirect()->route('petitions.show', $slug)->with('status', 'Your signature was withdrawn.');
    }

    public function certificate(Request $request, string $slug): Response
    {
        return self::pdf($this->ask(new GetCertificatePdf($slug, (int) $request->user()->id, GetCertificatePdf::RECORD, (bool) $request->user()->is_admin)));
    }

    /** Serves the signer's participation certificate once issued; a GET never issues one. */
    public function participation(Request $request, string $slug): Response
    {
        return self::pdf($this->ask(new GetCertificatePdf($slug, (int) $request->user()->id, GetCertificatePdf::PARTICIPATION)));
    }

    /** Issues (idempotently) the signer's participation certificate, then hands over to the download. */
    public function issueParticipation(Request $request, string $slug): RedirectResponse
    {
        $view = $this->view($request, $slug);
        $this->run(new IssueSignatoryCertificate($view->petition->id, (int) $request->user()->id));

        return redirect()->route('petitions.participation', $slug);
    }

    /** @param array{filename: string, bytes: string, sha256: string} $file */
    public static function pdf(array $file): Response
    {
        return response($file['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'X-Content-SHA256' => $file['sha256'],
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** Business-rule refusals come back to the page as a form error (404s stay 404s). */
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

    private function view(Request $request, string $key): PetitionView
    {
        return $this->ask(new GetPetition($key, (int) $request->user()->id, (bool) $request->user()->is_admin));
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
