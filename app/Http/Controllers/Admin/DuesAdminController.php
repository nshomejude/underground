<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Application\Dues\Commands\DeleteDuesSchedule;
use Application\Dues\Commands\IssueDuesInvoices;
use Application\Dues\Commands\SaveDuesSchedule;
use Application\Dues\Commands\WaiveDuesInvoice;
use Application\Dues\Queries\ListDuesInvoices;
use Application\Dues\Queries\ListDuesInvoicesHandler;
use Domain\Shared\Exceptions\RuleViolation;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff dues desk: invoices, waivers, yearly issuing, schedules and CSV export. */
final class DuesAdminController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    /** Finance pages need the `finance` gate once the Payments context defines it. */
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
        $filters = $this->filters($request);

        return view('admin.dues.index', [
            'invoices' => $this->queries->ask($filters),
            'year' => $filters->year,
            'status' => $filters->status,
            'years' => DuesScheduleRecord::query()->distinct()->orderByDesc('year')->pluck('year')->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = ListDuesInvoicesHandler::filtered($this->filters($request))->with('user')->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['number', 'year', 'member', 'email', 'tier', 'amount_minor', 'currency', 'status', 'due_date', 'grace_until', 'paid_at', 'intent_id', 'waived_reason']);
            $query->lazyById(500)->each(function (DuesInvoiceRecord $i) use ($out): void {
                fputcsv($out, array_map(self::safeCell(...), [
                    $i->number, $i->year, $i->user?->name, $i->user?->email, $i->tier_slug, $i->amount_minor, $i->currency,
                    $i->displayStatus(), $i->due_date->format('Y-m-d'), $i->grace_until->format('Y-m-d'),
                    $i->paid_at?->toIso8601String(), $i->intent_id, $i->waived_reason,
                ]));
            });
            fclose($out);
        }, 'dues-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function issue(Request $request): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100']]);
        $count = (int) $this->commands->dispatch(new IssueDuesInvoices((int) $data['year']));

        return redirect()->route('admin.dues.index', ['year' => $data['year']])->with('status', $count.' invoice(s) issued for '.$data['year'].'.');
    }

    public function waive(Request $request, int $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);

        try {
            $this->commands->dispatch(new WaiveDuesInvoice($invoice, (int) $request->user()->id, $data['reason']));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            return back()->withErrors(['reason' => $violation->getMessage()]);
        }

        return back()->with('status', 'Invoice waived.');
    }

    public function schedules(): View
    {
        return view('admin.dues.schedules', [
            'schedules' => DuesScheduleRecord::query()->orderByDesc('year')->orderBy('tier_slug')->get(),
            'tiers' => MembershipTierRecord::query()->orderBy('id')->pluck('slug')->all(),
        ]);
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        return $this->saveSchedule($request, null);
    }

    public function updateSchedule(Request $request, int $schedule): RedirectResponse
    {
        return $this->saveSchedule($request, $schedule);
    }

    public function destroySchedule(int $schedule): RedirectResponse
    {
        try {
            $this->commands->dispatch(new DeleteDuesSchedule($schedule));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            return back()->withErrors(['schedule' => $violation->getMessage()]);
        }

        return redirect()->route('admin.dues.schedules.index')->with('status', 'Schedule deleted.');
    }

    private function saveSchedule(Request $request, ?int $id): RedirectResponse
    {
        $data = $request->validate([
            'tier_slug' => ['required', 'string', Rule::exists('membership_tiers', 'slug')],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        try {
            $this->commands->dispatch(new SaveDuesSchedule(
                $id, $data['tier_slug'], (int) $data['year'], (int) $data['amount_minor'],
                strtoupper($data['currency'] ?? 'XAF'), $data['due_date'], (int) $data['grace_days'],
            ));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            return back()->withInput()->withErrors([$violation->field() ?? 'year' => $violation->getMessage()]);
        }

        return redirect()->route('admin.dues.schedules.index')->with('status', 'Schedule saved.');
    }

    private function filters(Request $request): ListDuesInvoices
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'status' => ['nullable', Rule::in(['issued', 'overdue', 'paid', 'waived'])],
        ]);

        return new ListDuesInvoices(isset($data['year']) ? (int) $data['year'] : null, $data['status'] ?? null);
    }

    /** Neutralise spreadsheet formulas in exported text. */
    private static function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
