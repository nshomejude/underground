<?php

declare(strict_types=1);

namespace Interfaces\Http\Payments;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use Application\Payments\Commands\InitiatePayment;
use Application\Payments\Commands\RecordManualPayment;
use Application\Payments\Commands\RecordRefund;
use Application\Payments\Commands\ResolveReconciliationException;
use Application\Payments\Queries\ListPayments;
use Application\Payments\Queries\ListReconciliationExceptions;
use Domain\Payments\PaymentStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/payments: finance staff (auth, admin, two-factor.admin, can:finance). */
final class PaymentAdminController
{
    use FindsPayment;
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_column(PaymentStatus::cases(), 'value'))],
            'purpose' => ['nullable', Rule::in(InitiatePayment::PURPOSES)],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);

        return view('admin.payments.index', [
            'page' => $this->queries->ask(new ListPayments(
                $request->user()->id, null, $filters['status'] ?? null, $filters['purpose'] ?? null, $filters['cursor'] ?? null, 50,
            )),
            'filters' => $filters,
            'openExceptions' => DB::table('reconciliation_exceptions')->where('status', 'open')->count(),
        ]);
    }

    public function show(Request $request, string $intent): View
    {
        $payment = $this->payment($intent, $request);

        return view('admin.payments.show', [
            'payment' => $payment,
            'history' => DB::table('payment_status_history')->where('intent_id', $payment['id'])->orderBy('id')->get(),
            'attempts' => DB::table('payment_attempts')->where('intent_id', $payment['id'])->orderBy('id')->get(),
            'receipts' => DB::table('payment_webhook_receipts')->where('intent_id', $payment['id'])->orderBy('id')->get(),
            'manual' => DB::table('payment_intents')->where('id', $payment['id'])->first(['manual_reason', 'attachment_path', 'recorded_by']),
        ]);
    }

    public function attachment(Request $request, string $intent): StreamedResponse
    {
        $payment = $this->payment($intent, $request);
        $path = DB::table('payment_intents')->where('id', $payment['id'])->value('attachment_path');
        $disk = Storage::disk((string) config('payments.attachments_disk', 'local'));

        abort_if(! is_string($path) || ! $disk->exists($path), 404);

        return $disk->download($path);
    }

    public function refund(Request $request, string $intent): RedirectResponse
    {
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $payment = $this->payment($intent, $request);

        try {
            $this->commands->dispatch(new RecordRefund($payment['id'], $request->user()->id, (int) $data['amount_minor'], $data['reason']));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return redirect()->route('admin.payments.show', $payment['id'])->with('status', 'Refund recorded.');
    }

    public function reconciliation(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'resolved', 'all'])],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);
        $status = $filters['status'] ?? 'open';

        return view('admin.payments.reconciliation', [
            'page' => $this->queries->ask(new ListReconciliationExceptions($request->user()->id, $status, $filters['cursor'] ?? null)),
            'status' => $status,
        ]);
    }

    public function resolve(Request $request, int $exception): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        try {
            $this->commands->dispatch(new ResolveReconciliationException($exception, $request->user()->id, $data['note']));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return redirect()->route('admin.payments.reconciliation')->with('status', 'Exception resolved.');
    }

    public function createManual(): View
    {
        return view('admin.payments.manual', [
            'purposes' => InitiatePayment::PURPOSES,
            'methods' => RecordManualPayment::METHODS,
        ]);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in(InitiatePayment::PURPOSES)],
            'payable_type' => ['required', 'string', 'max:60', 'regex:/^[a-z_]+$/'],
            'payable_id' => ['required', 'string', 'max:64'],
            'payer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'method' => ['required', Rule::in(RecordManualPayment::METHODS)],
            'reason' => ['required', 'string', 'max:500'],
            'external_reference' => ['nullable', 'string', 'max:191'],
            'attachment' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $path = $request->file('attachment')->store('payments/manual', (string) config('payments.attachments_disk', 'local'));

        try {
            $id = $this->commands->dispatch(new RecordManualPayment(
                recordedBy: $request->user()->id,
                purpose: $data['purpose'],
                payableType: $data['payable_type'],
                payableId: $data['payable_id'],
                payerUserId: isset($data['payer_user_id']) ? (int) $data['payer_user_id'] : null,
                amountMinor: (int) $data['amount_minor'],
                currency: strtoupper($data['currency']),
                method: $data['method'],
                reason: $data['reason'],
                attachmentPath: (string) $path,
                externalReference: $data['external_reference'] ?? null,
            ));
        } catch (RuleViolation $violation) {
            Storage::disk((string) config('payments.attachments_disk', 'local'))->delete((string) $path);

            throw $this->asValidationError($violation);
        }

        return redirect()->route('admin.payments.show', $id)->with('status', 'Manual payment recorded.');
    }
}
