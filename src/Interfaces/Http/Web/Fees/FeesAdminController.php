<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Fees;

use App\Http\Controllers\Controller;
use Application\Fees\Commands\SaveFeePrice;
use Application\Fees\Commands\SaveTierFees;
use Application\Fees\Commands\WaiveRegistrationInvoice;
use Application\Fees\Support\FeeSchedule;
use Closure;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Bus\CommandBus;

/** /admin/fees: registration + membership fee per tier, printing prices, open registration invoices. */
final class FeesAdminController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly FeeSchedule $fees,
    ) {}

    /** A finance page: the `finance` gate applies once the Payments context defines it. */
    public static function middleware(): array
    {
        return [new Middleware(static function (Request $request, Closure $next) {
            if (Gate::has('finance')) {
                Gate::authorize('finance');
            }

            return $next($request);
        })];
    }

    public function index(Request $request): View
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']])['year'] ?? now()->year);

        return view('fees.admin.index', [
            'year' => $year,
            'tiers' => $this->fees->tiers($year),
            'printing' => $this->fees->printing(),
            'invoices' => RegistrationInvoiceRecord::query()->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    public function saveTier(Request $request, string $slug): RedirectResponse
    {
        $data = $request->validate([
            'registration_fee_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'membership_fee_minor' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        return $this->run(fn () => $this->commands->dispatch(new SaveTierFees(
            (int) $request->user()->id, $slug, (int) $data['registration_fee_minor'],
            isset($data['membership_fee_minor']) ? (int) $data['membership_fee_minor'] : null, (int) $data['year'],
        )), 'Fees saved for '.$slug.'.', ['year' => $data['year']]);
    }

    public function savePrice(Request $request, string $code): RedirectResponse
    {
        $data = $request->validate(['amount_minor' => ['required', 'integer', 'min:1', 'max:100000000']]);

        return $this->run(fn () => $this->commands->dispatch(new SaveFeePrice((int) $request->user()->id, $code, (int) $data['amount_minor'])), 'Price saved.');
    }

    public function waive(Request $request, int $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->run(fn () => $this->commands->dispatch(new WaiveRegistrationInvoice((int) $request->user()->id, $invoice, $data['reason'])), 'Registration invoice waived.');
    }

    /** @param array<string, mixed> $query */
    private function run(Closure $action, string $message, array $query = []): RedirectResponse
    {
        try {
            $action();
        } catch (RuleViolation $violation) {
            abort_if($violation->status() === 404, 404);

            return back()->withInput()->withErrors([$violation->field() ?? 'fees' => $violation->getMessage()]);
        }

        return redirect()->route('admin.fees.index', $query)->with('status', $message);
    }
}
