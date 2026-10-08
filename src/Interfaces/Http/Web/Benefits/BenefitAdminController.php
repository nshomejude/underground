<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Benefits;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Models\User;
use Application\Benefits\Commands\ChangeBenefitStatus;
use Application\Benefits\Commands\RedeemVoucher;
use Application\Benefits\Commands\SaveBenefit;
use Application\Benefits\Commands\SavePartner;
use Application\Benefits\Queries\RedemptionReport;
use Domain\Benefits\BenefitStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Shared\Csv\CsvCell;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/benefits, /admin/benefit-partners, the redemption report and the staff redeem desk. */
final class BenefitAdminController extends Controller
{
    use ReportsRuleViolations;

    public const KINDS = ['discount_percent', 'discount_fixed', 'free_service', 'access'];

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(BenefitStatus::values())]])['status'] ?? null;

        return view('admin.benefits.index', [
            'benefits' => Benefit::query()->with('partner')->withCount(['vouchers as redeemed_count' => fn ($q) => $q->where('status', 'redeemed')])
                ->when($status, fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('admin.benefits.form', ['benefit' => new Benefit(['currency' => 'XAF', 'min_tier_rank' => 1, 'requires_good_standing' => true, 'terms' => null, 'description' => null]), 'partners' => $this->partners()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->run(fn () => $this->commands->dispatch(new SaveBenefit(null, (int) $request->user()->id, $this->benefitInput($request))));

        return redirect()->route('admin.benefits.edit', $id)->with('status', 'Benefit created as a draft.');
    }

    public function edit(int $benefit): View
    {
        return view('admin.benefits.form', ['benefit' => Benefit::query()->findOrFail($benefit), 'partners' => $this->partners()]);
    }

    public function update(Request $request, int $benefit): RedirectResponse
    {
        $this->run(fn () => $this->commands->dispatch(new SaveBenefit($benefit, (int) $request->user()->id, $this->benefitInput($request, $benefit))));

        return redirect()->route('admin.benefits.edit', $benefit)->with('status', 'Benefit saved.');
    }

    public function status(Request $request, int $benefit): RedirectResponse
    {
        $to = $request->validate(['status' => ['required', Rule::in(BenefitStatus::values())]])['status'];
        $this->run(fn () => $this->commands->dispatch(new ChangeBenefitStatus($benefit, $to, (int) $request->user()->id)));

        return back()->with('status', 'Status changed to '.$to.'.');
    }

    /** @return array<int, string> */
    private function partners(): array
    {
        return BenefitPartner::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function partnerIndex(): View
    {
        return view('admin.benefits.partners', ['partners' => BenefitPartner::query()->withCount('benefits')->orderBy('name')->paginate(25)]);
    }

    public function partnerCreate(): View
    {
        return view('admin.benefits.partner-form', ['partner' => new BenefitPartner(['is_active' => true]), 'operator' => null]);
    }

    public function partnerStore(Request $request): RedirectResponse
    {
        $this->run(fn () => $this->commands->dispatch(new SavePartner(null, (int) $request->user()->id, $this->partnerInput($request))));

        return redirect()->route('admin.benefit-partners.index')->with('status', 'Partner created.');
    }

    public function partnerEdit(int $partner): View
    {
        $model = BenefitPartner::query()->findOrFail($partner);

        return view('admin.benefits.partner-form', ['partner' => $model, 'operator' => $model->user_id ? User::query()->whereKey($model->user_id)->value('email') : null]);
    }

    public function partnerUpdate(Request $request, int $partner): RedirectResponse
    {
        $this->run(fn () => $this->commands->dispatch(new SavePartner($partner, (int) $request->user()->id, $this->partnerInput($request, $partner))));

        return redirect()->route('admin.benefit-partners.index')->with('status', 'Partner saved.');
    }

    public function report(Request $request): View|StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->queries->ask(new RedemptionReport((int) $request->user()->id, $from, $to));

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $out = fopen('php://output', 'wb');
                fputcsv($out, ['month', 'partner', 'claimed', 'redeemed', 'value_minor', 'currency']);
                foreach ($rows as $r) {
                    fputcsv($out, array_map(CsvCell::safe(...), [$r['month'], $r['partner'], $r['claimed'], $r['redeemed'], $r['value_minor'], $r['currency']]));
                }
                fclose($out);
            }, "benefit-redemptions-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.benefits.report', ['rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    public function redeemForm(): View
    {
        return view('admin.benefits.redeem');
    }

    public function redeem(Request $request): RedirectResponse
    {
        $v = $request->validate(['code' => ['required', 'string', 'max:32'], 'note' => ['nullable', 'string', 'max:300']]);

        try {
            $this->commands->dispatch(new RedeemVoucher($v['code'], (int) $request->user()->id, $v['note'] ?? null));
        } catch (RuleViolation $violation) {
            return back()->withInput()->withErrors(['code' => $violation->getMessage()]);
        }

        return back()->with('status', 'Voucher '.strtoupper($v['code']).' redeemed.');
    }

    /** @return array{0: string, 1: string} */
    private function range(Request $request): array
    {
        $v = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [
            $v['from'] ?? now()->subMonths(11)->startOfMonth()->toDateString(),
            $v['to'] ?? now()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function benefitInput(Request $request, ?int $id = null): array
    {
        $v = $request->validate([
            'partner_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'category' => ['required', 'string', 'max:64'],
            'summary' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::in(self::KINDS)],
            'value' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'currency' => ['required', 'string', 'size:3'],
            'min_tier_rank' => ['required', 'integer', 'min:1', 'max:3'],
            'requires_good_standing' => ['nullable', 'boolean'],
            'per_member_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'total_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);
        $v['requires_good_standing'] = $request->boolean('requires_good_standing');
        $v['currency'] = strtoupper($v['currency']);
        foreach (['description', 'terms', 'value', 'per_member_limit', 'total_limit', 'starts_at', 'ends_at'] as $k) {
            $v[$k] ??= null;
        }

        return $v;
    }

    /** @return array<string, mixed> */
    private function partnerInput(Request $request, ?int $id = null): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'website' => ['nullable', 'url', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'operator_email' => ['nullable', 'email', 'max:255'],
        ]);
        $v['is_active'] = $request->boolean('is_active');
        $v['operator_email'] ??= null;

        return $v;
    }

    private function run(callable $dispatch): mixed
    {
        try {
            return $dispatch();
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }
    }
}
