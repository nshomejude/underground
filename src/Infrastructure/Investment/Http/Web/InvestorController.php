<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Application\Investment\Commands\ApplyAsInvestor;
use Application\Investment\Commands\ExpressInterest;
use Application\Investment\Commands\FollowOpportunity;
use Application\Investment\Commands\OpenDataRoomDocument;
use Application\Investment\Queries\GetOpportunity;
use Application\Investment\Queries\ListInterests;
use Application\Investment\Queries\SearchOpportunities;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Http\Web\DispatchesCompanyCommands;
use Infrastructure\Investment\Http\Api\InvestmentApiController;
use Infrastructure\Investment\Models\InvestmentDocument;
use Infrastructure\Investment\Models\InvestorProfile;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /investments: verified investors, member companies and staff browse rounds; investors express interest. */
final class InvestorController extends Controller
{
    use DispatchesCompanyCommands;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly InvestmentAccess $access,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $input = $request->validate(InvestmentApiController::searchRules() + ['cursor' => ['sometimes', 'nullable', 'string', 'max:500']]);
        $audience = $this->access->isAudience($userId);

        return view('investment.investor.index', [
            'audience' => $audience,
            'isInvestor' => $this->access->isInvestor($userId),
            'profile' => InvestorProfile::query()->where('user_id', $userId)->first(),
            'filters' => $input,
            'results' => $audience ? $this->queries->ask(new SearchOpportunities($userId, InvestmentApiController::filters($input), $input['cursor'] ?? null, 20)) : null,
            'interests' => $audience ? $this->queries->ask(new ListInterests($userId)) : [],
        ]);
    }

    public function show(Request $request, int $opportunity): View
    {
        return view('investment.investor.show', ['round' => $this->queries->ask(new GetOpportunity($opportunity, $request->user()->id))]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'kind' => ['required', Rule::in(array_keys(InvestorProfile::KINDS))],
            'organisation' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->run(new ApplyAsInvestor($request->user()->id, $input['kind'], $input['organisation'] ?? null, $input['bio'] ?? null), 'Thank you. FECAPME will review your investor application.');
    }

    public function interest(Request $request, int $opportunity): RedirectResponse
    {
        $input = $request->validate(InvestmentApiController::interestRules());

        return $this->run(new ExpressInterest($opportunity, $request->user()->id, $request->boolean('request_documents'),
            isset($input['ticket_minor']) ? (int) $input['ticket_minor'] : null, $input['message'] ?? null), 'Your interest was sent to the company.');
    }

    public function follow(Request $request, int $opportunity): RedirectResponse
    {
        return $this->run(new FollowOpportunity($opportunity, $request->user()->id, ! $request->boolean('unfollow')), $request->boolean('unfollow') ? 'Unfollowed.' : 'Following.');
    }

    public function document(Request $request, int $opportunity, int $document, CompanyDocumentVault $vault): StreamedResponse
    {
        if (! InvestmentDocument::query()->whereKey($document)->where('opportunity_id', $opportunity)->exists()) {
            throw RuleViolation::notFound('Document not found.');
        }

        $file = $this->commands->dispatch(new OpenDataRoomDocument($document, $request->user()->id));

        return $vault->disk()->download($file['path'], $file['name'], ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store']);
    }
}
