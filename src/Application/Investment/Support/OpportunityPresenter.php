<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Application\Companies\Support\CompanySectors;
use Infrastructure\Investment\Models\FinancialReport;
use Infrastructure\Investment\Models\InvestmentDocument;
use Infrastructure\Investment\Models\InvestmentInterest;
use Infrastructure\Investment\Models\InvestmentOpportunity;
use Infrastructure\Investment\Models\InvestorProfile;

/** Array shapes for funding rounds. Private company data (financials, documents) only appears when allowed. */
final class OpportunityPresenter
{
    public function __construct(private readonly CompanySectors $sectors) {}

    /** @return array<string, mixed> */
    public function card(InvestmentOpportunity $o): array
    {
        $company = $o->company;

        return [
            'id' => $o->id,
            'title' => $o->title,
            'summary' => $o->summary,
            'status' => $o->status,
            'close_reason' => $o->close_reason,
            'instrument' => $o->instrument,
            'stage' => $o->stage,
            'amount_sought_minor' => $o->amount_sought_minor,
            'min_ticket_minor' => $o->min_ticket_minor,
            'currency' => $o->currency,
            'deadline' => $o->deadline?->toDateString(),
            'published_at' => $o->published_at?->toIso8601String(),
            'company' => $company === null ? null : [
                'id' => $company->id,
                'slug' => $company->slug,
                'name' => $company->displayName(),
                'region' => $company->region,
                'size_band' => $company->size_band,
                'sectors' => $this->sectors->slugsOf($company->id),
            ],
        ];
    }

    /**
     * @param  array{data_room: bool, manager: bool, interest: ?InvestmentInterest, following: bool}  $ctx
     * @return array<string, mixed>
     */
    public function detail(InvestmentOpportunity $o, array $ctx): array
    {
        $out = $this->card($o) + [
            'use_of_funds' => $o->use_of_funds ?? [],
            'traction' => $o->traction ?? [],
            'assets' => $o->assets,
            'team' => $o->team ?? [],
            'share_financials' => $o->share_financials,
            'following' => $ctx['following'],
            'your_interest' => $ctx['interest'] === null ? null : $this->interest($ctx['interest']),
            'documents' => $ctx['data_room']
                ? $o->documents->map(fn (InvestmentDocument $d): array => $this->document($d))->all()
                : ['count' => $o->documents()->count(), 'access' => 'request access to open the data room'],
            'financials' => ($o->share_financials || $ctx['manager']) ? $this->sharedFinancials($o->company_id) : null,
        ];

        if ($ctx['manager']) {
            $out['is_hidden'] = $o->is_hidden;
            $out['moderation_note'] = $o->moderation_note;
            $out['interests'] = $o->interests()->with('investor')->get()->map(fn (InvestmentInterest $i): array => $this->interest($i, withInvestor: true))->all();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function document(InvestmentDocument $d): array
    {
        return ['id' => $d->id, 'kind' => $d->kind, 'name' => $d->original_name, 'mime' => $d->mime, 'size' => $d->size, 'staff_visible' => (bool) $d->staff_visible];
    }

    /** @return array<string, mixed> */
    public function interest(InvestmentInterest $i, bool $withInvestor = false): array
    {
        $out = [
            'id' => $i->id,
            'opportunity_id' => $i->opportunity_id,
            'wants_documents' => $i->wants_documents,
            'ticket_minor' => $i->ticket_minor,
            'message' => $i->message,
            'access' => $i->access,
            'created_at' => $i->created_at?->toIso8601String(),
        ];

        if ($withInvestor) {
            $profile = InvestorProfile::query()->where('user_id', $i->investor_id)->first();
            $out['investor'] = ['id' => $i->investor_id, 'name' => $i->investor?->name, 'organisation' => $profile?->organisation, 'kind' => $profile?->kind];
        }

        return $out;
    }

    /**
     * Submitted figures the company chose to share on its profile (never drafts).
     *
     * @return list<array<string, mixed>>
     */
    public function sharedFinancials(int $companyId): array
    {
        return FinancialReport::query()->where('company_id', $companyId)
            ->whereIn('status', ['submitted', 'acknowledged'])->orderBy('fiscal_year')->get()
            ->map(fn (FinancialReport $r): array => ['fiscal_year' => $r->fiscal_year, 'currency' => $r->currency, 'revenue_minor' => $r->revenue_minor, 'net_profit_minor' => $r->net_profit_minor, 'employees' => $r->employees])
            ->all();
    }
}
