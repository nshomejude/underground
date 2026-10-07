<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\Dues\Commands\PayDuesInvoice;
use Application\Dues\Queries\ListMyDuesInvoices;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Interfaces\Http\Api\V1\Dues\DuesResources;
use Interfaces\Http\Api\V1\Dues\PayRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member area: my dues invoices and paying them by mobile money. */
final class AccountDuesController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request, CompanyStanding $standing): View
    {
        $page = $this->queries->ask(new ListMyDuesInvoices($request->user()->id, null, 100));

        return view('account.dues', [
            'invoices' => $page['data'],
            'inGoodStanding' => $standing->isInGoodStanding($request->user()->id),
        ]);
    }

    /** Printable invoice (or receipt once paid) for one of my dues invoices, on FECAPME letterhead. */
    public function print(Request $request, int $invoice): View
    {
        $page = $this->queries->ask(new ListMyDuesInvoices($request->user()->id, null, 100));
        $record = collect($page['data'])->firstWhere('id', $invoice) ?? abort(404);
        $paid = $record->status === 'paid';

        return view('documents.invoice', [
            'kind' => $paid ? __('documents.invoice.receipt') : __('documents.invoice.invoice'),
            'isReceipt' => $paid,
            'number' => $record->number,
            'issuedAt' => Carbon::parse($record->issued_at ?? $record->created_at),
            'billedTo' => $request->user()->name,
            'memberId' => null,
            'lines' => [[__('documents.invoice.dues_line', ['year' => $record->year]), (int) $record->amount_minor]],
            'currency' => (string) $record->currency,
            'meta' => array_filter([
                __('documents.invoice.status') => ucfirst((string) $record->displayStatus()),
                __('documents.invoice.due_date') => $record->due_date?->format('d/m/Y'),
                __('documents.invoice.paid_on') => $record->paid_at?->format('d/m/Y'),
            ]),
            'back' => route('account.dues.index'),
        ]);
    }

    public function pay(PayRequest $request, int $invoice): RedirectResponse
    {
        try {
            $intentId = (string) $this->commands->dispatch(new PayDuesInvoice(
                userId: $request->user()->id,
                invoiceId: $invoice,
                msisdn: $request->msisdn(),
                channel: $request->channel(),
                idempotencyKey: $request->paymentKey('dues:'.$invoice),
            ));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            return redirect()->route('account.dues.index')->withErrors(['msisdn' => $violation->getMessage()]);
        }

        return redirect()->to(DuesResources::paymentUrl($intentId));
    }
}
