<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityPresenter;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\InvestmentOpportunity;
use Shared\Api\CursorPaginator;

final class SearchOpportunitiesHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly OpportunityPresenter $presenter,
    ) {}

    /** @return array{data: list<mixed>, meta: array<string, mixed>} */
    public function __invoke(SearchOpportunities $query): array
    {
        $this->access->assertAudience($query->viewerId);
        $f = $query->filters;

        $builder = $this->access->visibleTo(InvestmentOpportunity::query()->with('company'), $query->viewerId);

        if (! empty($f['q'])) {
            $like = '%'.mb_strtolower(addcslashes((string) $f['q'], '%_\\')).'%';
            $builder->where(fn ($q) => $q->whereRaw('LOWER(investment_opportunities.title) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(investment_opportunities.summary, \'\')) LIKE ?', [$like])
                ->orWhereIn('investment_opportunities.company_id', DB::table('companies')->select('id')
                    ->whereRaw('LOWER(legal_name) LIKE ?', [$like])->orWhereRaw('LOWER(COALESCE(trade_name, \'\')) LIKE ?', [$like])));
        }

        foreach (['instrument', 'stage'] as $column) {
            if (! empty($f[$column])) {
                $builder->where('investment_opportunities.'.$column, $f[$column]);
            }
        }

        if (! empty($f['region'])) {
            $builder->whereIn('investment_opportunities.company_id', DB::table('companies')->select('id')->where('region', $f['region']));
        }

        if (! empty($f['sector'])) {
            $builder->whereIn('investment_opportunities.company_id', DB::table('company_sector')->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
                ->where('sectors.slug', $f['sector'])->select('company_sector.company_id'));
        }

        if (isset($f['min_amount'])) {
            $builder->where('investment_opportunities.amount_sought_minor', '>=', (int) $f['min_amount']);
        }

        if (isset($f['max_amount'])) {
            $builder->where('investment_opportunities.amount_sought_minor', '<=', (int) $f['max_amount']);
        }

        if (! empty($f['following'])) {
            $builder->whereIn('investment_opportunities.id', DB::table('investment_follows')->select('opportunity_id')->where('user_id', $query->viewerId));
        }

        return CursorPaginator::paginate(
            $builder->select('investment_opportunities.*'),
            $query->cursor,
            $query->limit,
            column: 'id', // no joins (filters are sub-selects), so the bare column is unambiguous
            descending: true,
            map: fn (InvestmentOpportunity $o): array => $this->presenter->card($o),
        );
    }
}
