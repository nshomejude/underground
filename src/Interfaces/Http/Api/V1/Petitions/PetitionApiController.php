<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Petitions;

use Application\Petitions\Commands\CreatePetition;
use Application\Petitions\Commands\IssueSignatoryCertificate;
use Application\Petitions\Commands\RevokeSignature;
use Application\Petitions\Commands\SignPetition;
use Application\Petitions\Queries\GetCertificatePdf;
use Application\Petitions\Queries\GetPetition;
use Application\Petitions\Queries\ListPetitions;
use Application\Petitions\Queries\PetitionView;
use Domain\Petitions\PetitionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Petitions\Models\PetitionModel;
use Interfaces\Http\Web\Petitions\PetitionController;
use Interfaces\Http\Web\Petitions\Requests\StorePetitionRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/petitions: list, show, create, sign, withdraw a signature, download certificates. */
final class PetitionApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::in(array_map(static fn (PetitionStatus $s) => $s->value, PetitionStatus::cases()))],
            'mine' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $page = $this->queries->ask(new ListPetitions(
            viewerId: (int) $request->user()->id,
            status: $data['status'] ?? null,
            mine: (bool) ($data['mine'] ?? false),
            cursor: $data['cursor'] ?? null,
            limit: (int) ($data['limit'] ?? 25),
            search: $data['q'] ?? null,
        ));

        return response()->json([
            'data' => array_map(static fn (PetitionModel $p): array => self::summary($p), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => self::detail($this->view($request, $id))]);
    }

    public function store(StorePetitionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $id = $this->commands->dispatch(new CreatePetition(
            actorId: (int) $request->user()->id,
            title: $data['title'],
            summary: $data['summary'],
            demands: $data['demands'],
            targetAuthority: $data['target_authority'],
            category: $data['category'] ?? null,
            signatureGoal: (int) $data['signature_goal'],
            closesAt: (string) $data['closes_at'],
        ));

        return response()->json(['data' => self::detail($this->view($request, (int) $id))], 201);
    }

    public function sign(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'signer_role' => ['nullable', 'string', 'max:120'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $this->view($request, $id); // 404 for petitions the caller cannot see

        $signatureId = $this->commands->dispatch(new SignPetition($id, (int) $request->user()->id, $data['signer_role'] ?? null, $data['comment'] ?? null, $request->ip()));

        return response()->json(['data' => ['id' => $signatureId, 'petition' => self::detail($this->view($request, $id))]], 201);
    }

    public function unsign(Request $request, int $id): Response
    {
        $this->view($request, $id);
        $this->commands->dispatch(new RevokeSignature($id, (int) $request->user()->id));

        return response()->noContent();
    }

    public function certificate(Request $request, int $id): Response
    {
        return PetitionController::pdf($this->queries->ask(new GetCertificatePdf($id, (int) $request->user()->id)));
    }

    public function participationCertificate(Request $request, int $id): Response
    {
        $this->view($request, $id);
        $this->commands->dispatch(new IssueSignatoryCertificate($id, (int) $request->user()->id));

        return PetitionController::pdf($this->queries->ask(new GetCertificatePdf($id, (int) $request->user()->id, GetCertificatePdf::PARTICIPATION)));
    }

    private function view(Request $request, int $id): PetitionView
    {
        // API keys never act as admin: drafts are visible to their author only.
        return $this->queries->ask(new GetPetition($id, (int) $request->user()->id));
    }

    /** @return array<string, mixed> */
    public static function summary(PetitionModel $p): array
    {
        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'title' => $p->title,
            'summary' => $p->summary,
            'target_authority' => $p->target_authority,
            'category' => $p->category,
            'status' => $p->status,
            'outcome' => $p->outcome,
            'signature_goal' => $p->signature_goal,
            'signatures' => $p->signatures_count,
            'closes_at' => $p->closes_at->toIso8601String(),
            'opened_at' => $p->opened_at?->toIso8601String(),
            'closed_at' => $p->closed_at?->toIso8601String(),
            'delivered_at' => $p->delivered_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(PetitionView $view): array
    {
        $record = $view->recordCertificate;

        return self::summary($view->petition) + [
            'demands' => $view->petition->demands,
            'delivery_note' => $view->petition->delivery_note,
            'viewer' => [
                'signed' => $view->mySignature !== null,
                'signed_at' => $view->mySignature?->signed_at->toIso8601String(),
                'can_sign' => $view->canSign,
                'can_download_certificate' => $view->canDownloadRecord,
                'can_download_participation_certificate' => $view->canDownloadParticipation,
            ],
            'certificate' => $record === null ? null : [
                'serial' => $record->serial,
                'content_hash' => $record->content_hash,
                'verify_url' => $view->canDownloadRecord ? route('verify.show', ['token' => $record->verify_token]) : null,
                'issued_at' => $record->issued_at->toIso8601String(),
                'revoked' => $record->revoked_at !== null,
            ],
        ];
    }
}
