<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesVerification;
use App\Http\Requests\VerificationInfoRequest;
use App\Http\Requests\VerificationRejectRequest;
use Application\Verification\Commands\ApproveVerification;
use Application\Verification\Commands\MarkVerificationInReview;
use Application\Verification\Commands\RejectVerification;
use Application\Verification\Commands\RequestVerificationInfo;
use Application\Verification\Commands\SaveReviewerNotes;
use Application\Verification\Queries\GetVerificationForReview;
use Application\Verification\Queries\ListVerificationReviewQueue;
use Domain\Verification\VerificationKind;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Staff review queue for identity and company verifications. Thin: every action is a command or query. */
final class VerificationAdminController extends Controller
{
    use BridgesVerification;

    public function index(Request $request): View
    {
        $type = VerificationKind::tryFrom((string) $request->query('type'));
        $status = (string) $request->query('status', 'pending');
        $search = trim((string) $request->query('q', ''));
        $oldestFirst = $request->query('order') !== 'newest';

        return view('admin.verifications.index', [
            'rows' => $this->query(new ListVerificationReviewQueue($type, $status, $search, $oldestFirst)),
            'type' => $type?->value, 'status' => $status, 'q' => $search, 'order' => $oldestFirst ? 'oldest' : 'newest',
        ]);
    }

    public function show(Request $request, string $kind, int $id): View
    {
        $kindEnum = VerificationKind::fromRoute($kind);
        $this->command(new MarkVerificationInReview($kindEnum, $id, $request->user()->id));

        return view('admin.verifications.show', $this->query(new GetVerificationForReview($kindEnum, $id, $request->user()->id)));
    }

    public function approve(Request $request, string $kind, int $id): RedirectResponse
    {
        $request->validate(['notes' => ['nullable', 'string', 'max:3000']]);
        $this->command(new ApproveVerification(VerificationKind::fromRoute($kind), $id, $request->user()->id, $request->input('notes')));

        return redirect()->route('admin.verifications.index')->with('status', 'Verification approved and the member was notified.');
    }

    public function reject(VerificationRejectRequest $request, string $kind, int $id): RedirectResponse
    {
        $this->command(new RejectVerification(
            VerificationKind::fromRoute($kind), $id, $request->user()->id,
            $request->string('reason')->toString(), $request->input('message'), $request->input('notes'),
        ));

        return redirect()->route('admin.verifications.index')->with('status', 'Verification rejected and the member was notified.');
    }

    public function requestInfo(VerificationInfoRequest $request, string $kind, int $id): RedirectResponse
    {
        $this->command(new RequestVerificationInfo(VerificationKind::fromRoute($kind), $id, $request->user()->id, $request->string('message')->toString()));

        return redirect()->route('admin.verifications.show', [$kind, $id])->with('status', 'Request sent to the member.');
    }

    public function notes(Request $request, string $kind, int $id): RedirectResponse
    {
        $request->validate(['notes' => ['nullable', 'string', 'max:3000']]);
        $this->command(new SaveReviewerNotes(VerificationKind::fromRoute($kind), $id, $request->user()->id, $request->input('notes')));

        return back()->with('status', 'Notes saved.');
    }
}
