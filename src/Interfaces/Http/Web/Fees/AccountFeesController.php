<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Fees;

use App\Http\Controllers\Controller;
use Application\Fees\Commands\CancelPrintRequest;
use Application\Fees\Commands\PayPrintRequest;
use Application\Fees\Commands\PayRegistrationInvoice;
use Application\Fees\Queries\GetPrintOptions;
use Application\Fees\Queries\ListMyPrintRequests;
use Application\Fees\Queries\ListMyRegistrationInvoices;
use Closure;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Interfaces\Http\Api\V1\Dues\PayRequest;
use Interfaces\Http\Api\V1\Fees\FeesResources;
use Interfaces\Http\Api\V1\Fees\PrintOrderRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member area: the registration fee, and ordering printed certificates / cards. */
final class AccountFeesController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function registration(Request $request): View
    {
        return view('fees.account.registration', [
            'invoices' => $this->queries->ask(new ListMyRegistrationInvoices((int) $request->user()->id)),
        ]);
    }

    public function payRegistration(PayRequest $request, int $invoice): RedirectResponse
    {
        return $this->startPayment(fn (): string => (string) $this->commands->dispatch(new PayRegistrationInvoice(
            (int) $request->user()->id, $invoice, $request->msisdn(), $request->channel(), $request->paymentKey('registration:'.$invoice),
        )), 'account.registration-fee.index');
    }

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        try {
            $options = $this->queries->ask(new GetPrintOptions($userId));
        } catch (RuleViolation) {
            $options = null; // not an approved member: list only
        }

        return view('fees.account.print-requests', [
            'requests' => $this->queries->ask(new ListMyPrintRequests($userId, null, 100))['data'],
            'options' => $options,
            'selected' => (string) $request->query('document', ''),
            'selectedRef' => (string) $request->query('ref', ''),
        ]);
    }

    public function store(PrintOrderRequest $request): RedirectResponse
    {
        return $this->startPayment(fn (): string => (string) $this->commands->dispatch($request->toCommand($request->paymentKey('print')))['intent_id'], 'account.print-requests.index');
    }

    public function pay(PayRequest $request, int $printRequest): RedirectResponse
    {
        return $this->startPayment(fn (): string => (string) $this->commands->dispatch(new PayPrintRequest(
            (int) $request->user()->id, $printRequest, $request->msisdn(), $request->channel(), $request->paymentKey('print:'.$printRequest),
        )), 'account.print-requests.index');
    }

    public function cancel(Request $request, int $printRequest): RedirectResponse
    {
        try {
            $this->commands->dispatch(new CancelPrintRequest((int) $request->user()->id, $printRequest));
        } catch (RuleViolation $violation) {
            abort_if($violation->status() === 404, 404);

            return back()->withErrors(['status' => $violation->getMessage()]);
        }

        return redirect()->route('account.print-requests.index')->with('status', 'Print request cancelled.');
    }

    /** @param Closure(): string $start */
    private function startPayment(Closure $start, string $backRoute): RedirectResponse
    {
        try {
            $intentId = $start();
        } catch (RuleViolation $violation) {
            abort_if($violation->status() === 404, 404);

            return redirect()->route($backRoute)->withInput()->withErrors([$violation->field() ?? 'msisdn' => $violation->getMessage()]);
        }

        return redirect()->to(FeesResources::paymentUrl($intentId));
    }
}
