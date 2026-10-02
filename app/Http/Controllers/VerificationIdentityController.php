<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesVerificationSubmission;
use App\Http\Requests\VerificationIdentityDetailsRequest;
use App\Http\Requests\VerificationIdentityFilesRequest;
use Application\Verification\Commands\SaveVerificationDetails;
use Application\Verification\Commands\UploadVerificationFiles;
use Domain\Verification\VerificationKind;
use Illuminate\Http\RedirectResponse;

/** Member identity verification: consent, details, upload, review, status. Delegates to the Verification handlers. */
final class VerificationIdentityController extends Controller
{
    use ManagesVerificationSubmission;

    protected function kind(): VerificationKind
    {
        return VerificationKind::Identity;
    }

    protected function slots(): array
    {
        return ['front', 'back', 'selfie'];
    }

    public function details(VerificationIdentityDetailsRequest $request): RedirectResponse
    {
        $this->command(new SaveVerificationDetails($request->user()->id, $this->kind(), $request->validated()));

        return $request->boolean('save_exit')
            ? redirect()->route('verification.index')->with('status', 'Draft saved. You can continue any time.')
            : redirect()->route('verification.identity.show', ['step' => 3]);
    }

    public function files(VerificationIdentityFilesRequest $request): RedirectResponse
    {
        $files = [];
        foreach ($this->slots() as $slot) {
            if ($request->hasFile($slot)) {
                $files[$slot] = $request->file($slot);
            }
        }
        $missing = $this->command(new UploadVerificationFiles($request->user()->id, $this->kind(), $files));

        if ($missing !== []) {
            return redirect()->route('verification.identity.show', ['step' => 3])
                ->withErrors(['front' => 'Please upload every required side of the document.']);
        }

        return $request->boolean('save_exit')
            ? redirect()->route('verification.index')->with('status', 'Draft saved. You can continue any time.')
            : redirect()->route('verification.identity.show', ['step' => 4]);
    }
}
