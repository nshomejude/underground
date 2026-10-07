<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Api;

use Application\Investment\Commands\ChangeOpportunityStatus;
use Application\Investment\Commands\DecideDataRoomAccess;
use Application\Investment\Commands\ExpressInterest;
use Application\Investment\Commands\FollowOpportunity;
use Application\Investment\Commands\OpenDataRoomDocument;
use Application\Investment\Commands\SaveOpportunity;
use Application\Investment\Queries\GetOpportunity;
use Application\Investment\Queries\ListInterests;
use Application\Investment\Queries\ListMyOpportunities;
use Application\Investment\Queries\SearchOpportunities;
use Application\Investment\Support\OpportunityInput;
use Domain\Investment\ValueObjects\Instrument;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Investment\Models\InvestmentDocument;
use Infrastructure\Investment\Models\InvestmentInterest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /api/v1/investment-opportunities: each action only validates and builds a command or query. */
final class InvestmentApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(self::searchRules() + [
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('api.cursor.max_limit', 100)],
        ]);

        return response()->json($this->queries->ask(new SearchOpportunities(
            $request->user()->id,
            self::filters($input),
            $input['cursor'] ?? null,
            isset($input['limit']) ? (int) $input['limit'] : null,
        )));
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new ListMyOpportunities($request->user()->id))]);
    }

    public function show(Request $request, int $opportunity): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetOpportunity($opportunity, $request->user()->id))]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(OpportunityInput::rules(creating: true));
        $id = $this->commands->dispatch(new SaveOpportunity($request->user()->id, $input));

        return response()->json(['data' => $this->queries->ask(new GetOpportunity($id, $request->user()->id))], 201);
    }

    public function update(Request $request, int $opportunity): JsonResponse
    {
        $input = $request->validate(OpportunityInput::rules(creating: false));
        $this->commands->dispatch(new SaveOpportunity($request->user()->id, $input, $opportunity));

        return $this->show($request, $opportunity);
    }

    public function publish(Request $request, int $opportunity): JsonResponse
    {
        $this->commands->dispatch(new ChangeOpportunityStatus($opportunity, $request->user()->id, 'published'));

        return $this->show($request, $opportunity);
    }

    public function close(Request $request, int $opportunity): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', Rule::in(['funded', 'withdrawn'])]]);
        $this->commands->dispatch(new ChangeOpportunityStatus($opportunity, $request->user()->id, 'closed', $input['reason']));

        return $this->show($request, $opportunity);
    }

    public function follow(Request $request, int $opportunity): JsonResponse
    {
        $this->commands->dispatch(new FollowOpportunity($opportunity, $request->user()->id, true));

        return response()->json(null, 204);
    }

    public function unfollow(Request $request, int $opportunity): JsonResponse
    {
        $this->commands->dispatch(new FollowOpportunity($opportunity, $request->user()->id, false));

        return response()->json(null, 204);
    }

    public function interests(Request $request, int $opportunity): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new ListInterests($request->user()->id, $opportunity))]);
    }

    public function myInterests(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new ListInterests($request->user()->id))]);
    }

    public function expressInterest(Request $request, int $opportunity): JsonResponse
    {
        $input = $request->validate(self::interestRules());

        $id = $this->commands->dispatch(new ExpressInterest(
            $opportunity, $request->user()->id, (bool) ($input['request_documents'] ?? false),
            isset($input['ticket_minor']) ? (int) $input['ticket_minor'] : null, $input['message'] ?? null,
        ));

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function decide(Request $request, int $opportunity, int $interest): JsonResponse
    {
        $input = $request->validate(['grant' => ['required', 'boolean']]);
        $this->assertInterestBelongs($opportunity, $interest);
        $this->commands->dispatch(new DecideDataRoomAccess($interest, $request->user()->id, (bool) $input['grant']));

        return response()->json(['data' => ['id' => $interest, 'access' => $input['grant'] ? 'granted' : 'declined']]);
    }

    public function document(Request $request, int $opportunity, int $document, CompanyDocumentVault $vault): StreamedResponse
    {
        if (! InvestmentDocument::query()->whereKey($document)->where('opportunity_id', $opportunity)->exists()) {
            throw RuleViolation::notFound('Document not found.');
        }

        $file = $this->commands->dispatch(new OpenDataRoomDocument($document, $request->user()->id));

        return $vault->disk()->download($file['path'], $file['name'], ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, list<mixed>> */
    public static function searchRules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'instrument' => ['sometimes', 'nullable', Rule::in(Instrument::values())],
            'stage' => ['sometimes', 'nullable', Rule::in(array_keys(OpportunityInput::STAGES))],
            'sector' => ['sometimes', 'nullable', 'string', 'max:120'],
            'region' => ['sometimes', 'nullable', Rule::in(array_keys((array) config('companies.regions')))],
            'min_amount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'max_amount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'following' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function filters(array $input): array
    {
        $f = array_intersect_key($input, self::searchRules());
        foreach (['min_amount', 'max_amount'] as $k) {
            if (isset($f[$k])) {
                $f[$k] = (int) $f[$k];
            }
        }
        $f['following'] = filter_var($f['following'] ?? false, FILTER_VALIDATE_BOOL);

        return $f;
    }

    /** @return array<string, list<mixed>> */
    public static function interestRules(): array
    {
        return [
            'request_documents' => ['sometimes', 'boolean'],
            'ticket_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'message' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    private function assertInterestBelongs(int $opportunity, int $interest): void
    {
        if (! InvestmentInterest::query()->whereKey($interest)->where('opportunity_id', $opportunity)->exists()) {
            throw RuleViolation::notFound('Request not found.');
        }
    }
}
