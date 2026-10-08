<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\MemberDetail;
use Application\Dues\Commands\IssueDuesInvoices;
use Application\Membership\Commands\AddMemberNote;
use Application\Membership\Commands\AssignAccountManager;
use Application\Membership\Commands\ChangeMemberCategory;
use Application\Membership\Commands\ChangeMemberStanding;
use Application\Membership\Commands\IssueMemberCertificate;
use Application\Membership\Commands\SendMemberNotice;
use Application\Membership\Queries\ListMembershipTiers;
use Domain\Membership\ValueObjects\MemberStanding;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Infrastructure\Fees\MembershipCardIssuer;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Shared\Bus\CommandBus;

/**
 * The unified admin member record (/admin/members/{reference}): an approved
 * membership application with its account, company, documents, certificates,
 * cards, payments, programmes, communications and activity. Every action goes
 * through the command bus (audit_logs) and records an outbox event.
 */
final class MemberAdminController extends Controller
{
    public function __construct(private readonly CommandBus $commands) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $standing = (string) $request->query('standing', '');

        $members = MembershipApplicationRecord::query()->with('tier')
            ->where('status', 'approved')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('applicant_name', 'like', '%'.$q.'%')
                ->orWhere('organisation', 'like', '%'.$q.'%')
                ->orWhere('email', 'like', '%'.mb_strtolower($q).'%')
                ->orWhere('reference', 'like', '%'.strtoupper($q).'%')
                ->orWhere('member_id', 'like', '%'.$q.'%')))
            ->when(in_array($standing, array_column(MemberStanding::cases(), 'value'), true), fn ($query) => $query->where('standing', $standing))
            ->orderByDesc('submitted_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.members.index', ['members' => $members, 'q' => $q, 'standing' => $standing]);
    }

    public function show(Request $request, string $reference, ListMembershipTiers $tiers): View
    {
        $member = $this->member($reference);
        $tab = (string) $request->query('tab', 'overview');
        $tab = in_array($tab, MemberDetail::TABS, true) ? $tab : 'overview';

        return view('admin.members.show', [
            'member' => $member,
            'tab' => $tab,
            'tiers' => $tiers(),
            'staff' => MemberDetail::staff(),
            'canFinance' => ! Gate::has('finance') || Gate::allows('finance'),
        ]);
    }

    /** Renew = issue this year's dues invoice for the member (existing IssueDuesInvoices, scoped to one user). */
    public function renew(Request $request, string $reference): RedirectResponse
    {
        if (Gate::has('finance')) {
            Gate::authorize('finance');
        }

        $member = $this->member($reference);
        abort_if($member->user === null, 422, __('admin_member.flash.no_account'));

        $count = (int) $this->commands->dispatch(new IssueDuesInvoices((int) now()->format('Y'), $member->tierSlug(), $member->user->id));

        return back()->with($count > 0 ? 'status' : 'error', $count > 0 ? __('admin_member.flash.renewed') : __('admin_member.flash.renew_none'));
    }

    public function category(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);
        $data = $request->validate(['tier' => ['required', 'string', 'exists:membership_tiers,slug']]);

        return $this->run(new ChangeMemberCategory($reference, $data['tier'], (int) $request->user()->id), __('admin_member.flash.category'));
    }

    public function standing(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);
        $data = $request->validate([
            'standing' => ['required', Rule::enum(MemberStanding::class)],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'confirm' => ['nullable', 'string', 'max:64'],
        ]);
        $target = MemberStanding::from($data['standing']);

        if ($target->isDangerous() && trim((string) ($data['confirm'] ?? '')) !== $reference) {
            return back()->withErrors(['confirm' => __('admin_member.danger.confirm_mismatch', ['reference' => $reference])])->withInput();
        }

        return $this->run(new ChangeMemberStanding($reference, $target, $data['reason'], (int) $request->user()->id), __('admin_member.flash.standing.'.$target->value));
    }

    public function certificate(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);

        return $this->run(new IssueMemberCertificate($reference, (int) $request->user()->id), __('admin_member.flash.certificate'));
    }

    /** The member's CR80 card PDF, rendered on demand by the existing card issuer. */
    public function card(string $reference, MembershipCardIssuer $cards): Response
    {
        $member = $this->member($reference);
        abort_if($member->user === null || $member->standing() !== 'active', 404);

        return response($cards->render($member->user->id), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="card-'.$reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function notice(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);
        $data = $request->validate(['subject' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:5000']]);

        return $this->run(new SendMemberNotice($reference, $data['subject'], $data['body'], (int) $request->user()->id), __('admin_member.flash.notice'));
    }

    public function note(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return $this->run(new AddMemberNote($reference, (int) $request->user()->id, $data['body']), __('admin_member.flash.note'));
    }

    public function manager(Request $request, string $reference): RedirectResponse
    {
        $this->member($reference);
        $data = $request->validate(['manager_id' => ['nullable', 'integer']]);
        $managerId = isset($data['manager_id']) ? (int) $data['manager_id'] : null;

        return $this->run(new AssignAccountManager($reference, $managerId, (int) $request->user()->id), __('admin_member.flash.manager'));
    }

    private function run(object $command, string $message): RedirectResponse
    {
        try {
            $this->commands->dispatch($command);
        } catch (RuleViolation $violation) {
            abort_if($violation->status() === 404, 404);

            return back()->withErrors([$violation->field() ?? 'action' => $violation->getMessage()])->with('error', $violation->getMessage());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', $message);
    }

    private function member(string $reference): MemberDetail
    {
        $member = MemberDetail::find($reference);
        abort_if($member === null, 404);

        return $member;
    }
}
