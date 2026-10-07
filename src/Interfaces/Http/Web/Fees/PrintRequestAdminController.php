<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Fees;

use App\Http\Controllers\Controller;
use Application\Fees\Commands\AdvancePrintRequest;
use Application\Fees\Commands\RefundPrintRequest;
use Application\Fees\Queries\ListPrintRequests;
use Closure;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Shared\Certificates\CertificateIssuer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/print-requests: the fulfilment queue (paid -> printing -> ready -> collected/delivered), CSV and refunds. */
final class PrintRequestAdminController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('fees.admin.print-requests', [
            'page' => $this->queries->ask(new ListPrintRequests((int) $request->user()->id, $filters['status'], $filters['document'], $filters['delivery_method'], $filters['cursor'], 50)),
            'filters' => $filters,
            'statuses' => PrintRequestStatus::cases(),
            'documents' => PrintDocument::cases(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = PrintRequestRecord::query()
            ->leftJoin('users', 'users.id', '=', 'print_requests.user_id')
            ->when($filters['status'] !== null, fn ($q) => $q->where('print_requests.status', $filters['status']))
            ->when($filters['document'] !== null, fn ($q) => $q->where('print_requests.document', $filters['document']))
            ->when($filters['delivery_method'] !== null, fn ($q) => $q->where('print_requests.delivery_method', $filters['delivery_method']))
            ->select('print_requests.*', 'users.name as member_name', 'users.email as member_email');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['id', 'created_at', 'member', 'email', 'document', 'document_ref', 'fee_code', 'amount_minor', 'currency', 'status', 'delivery_method', 'delivery_address', 'delivery_phone', 'paid_at', 'intent_id']);
            $query->lazyById(500, 'print_requests.id', 'id')->each(function (PrintRequestRecord $r) use ($out): void {
                fputcsv($out, array_map(self::safeCell(...), [
                    $r->id, $r->created_at?->toIso8601String(), $r->member_name, $r->member_email, $r->document, $r->document_ref, $r->fee_code,
                    $r->amount_minor, $r->currency, $r->status, $r->delivery_method, $r->delivery_address, $r->delivery_phone,
                    $r->paid_at?->format(DATE_ATOM), $r->intent_id,
                ]));
            });
            fclose($out);
        }, 'print-requests-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function card(int $printRequest, CertificateIssuer $issuer): Response
    {
        $record = PrintRequestRecord::query()->find($printRequest);
        abort_if($record === null || $record->card_path === null, 404);

        return response($issuer->read((string) $record->card_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="membership-card-'.$record->id.'.pdf"',
        ]);
    }

    public function advance(Request $request, int $printRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(PrintRequestStatus::ADMIN_TARGETS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->run(fn () => $this->commands->dispatch(new AdvancePrintRequest((int) $request->user()->id, $printRequest, $data['status'], $data['note'] ?? null)), 'Request #'.$printRequest.' updated.');
    }

    public function refund(Request $request, int $printRequest): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->run(fn () => $this->commands->dispatch(new RefundPrintRequest((int) $request->user()->id, $printRequest, $data['reason'])), 'Request #'.$printRequest.' refunded.');
    }

    private function run(Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (RuleViolation $violation) {
            abort_if($violation->status() === 404, 404);

            return back()->withErrors([$violation->field() ?? 'status' => $violation->getMessage()]);
        }

        return back()->with('status', $message);
    }

    /** @return array{status: ?string, document: ?string, delivery_method: ?string, cursor: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_column(PrintRequestStatus::cases(), 'value'))],
            'document' => ['nullable', Rule::in(array_column(PrintDocument::cases(), 'value'))],
            'delivery_method' => ['nullable', Rule::in(['pickup', 'delivery'])],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);

        return [
            'status' => $data['status'] ?? null,
            'document' => $data['document'] ?? null,
            'delivery_method' => $data['delivery_method'] ?? null,
            'cursor' => $data['cursor'] ?? null,
        ];
    }

    private static function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
