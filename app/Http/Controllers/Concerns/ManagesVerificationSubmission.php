<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Application\Verification\Commands\GiveVerificationConsent;
use Application\Verification\Commands\RemoveVerificationFile;
use Application\Verification\Commands\StartVerification;
use Application\Verification\Commands\SubmitVerification;
use Application\Verification\Commands\WithdrawVerification;
use Application\Verification\Queries\GetMemberSubmission;
use Application\Verification\Queries\MemberSubmissionView;
use Domain\Verification\VerificationKind;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The steps identity and company verification share. Thin: validate, build the command, dispatch, respond. */
trait ManagesVerificationSubmission
{
    use BridgesVerification;

    abstract protected function kind(): VerificationKind;

    public function start(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.index');
        }
        $this->command(new StartVerification($request->user()->id, $this->kind()));

        return redirect()->route('verification.'.$this->kind()->value.'.show');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $step = $request->query('step');
        $result = $this->query(new GetMemberSubmission($request->user()->id, $this->kind(), $step === null ? null : (int) $step));

        return match ($result->mode) {
            MemberSubmissionView::HUB => redirect()->route('verification.index'),
            MemberSubmissionView::STATUS => view('verification.'.$this->kind()->value.'.status', $result->data),
            default => view('verification.'.$this->kind()->value.'.flow', $result->data),
        };
    }

    public function consent(Request $request): RedirectResponse
    {
        $request->validate(['consent' => ['accepted']], ['consent.accepted' => 'Please confirm you have read and agree to continue.']);
        $this->command(new GiveVerificationConsent($request->user()->id, $this->kind()));

        return redirect()->route('verification.'.$this->kind()->value.'.show', ['step' => 2]);
    }

    public function removeFile(Request $request, string $slot): RedirectResponse
    {
        abort_unless(in_array($slot, $this->slots(), true), 404);
        $this->command(new RemoveVerificationFile($request->user()->id, $this->kind(), $slot));

        return redirect()->route('verification.'.$this->kind()->value.'.show', ['step' => 3])->with('status', 'File removed.');
    }

    public function submit(Request $request): RedirectResponse
    {
        $request->validate(['checklist' => ['accepted']], ['checklist.accepted' => 'Please tick the confirmation to submit.']);
        $this->command(new SubmitVerification($request->user()->id, $this->kind()));

        return redirect()->route('verification.'.$this->kind()->value.'.show')->with('status', 'Submitted. Our team will review your documents.');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $this->command(new WithdrawVerification($request->user()->id, $this->kind()));

        return redirect()->route('verification.index')->with('status', 'Your submission was withdrawn and your files were deleted.');
    }

    /** @return list<string> upload slots this kind accepts */
    abstract protected function slots(): array;
}
