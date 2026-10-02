<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesVerificationSubmission;
use App\Http\Requests\VerificationCompanyDetailsRequest;
use App\Http\Requests\VerificationCompanyDocumentsRequest;
use Application\Verification\Commands\SaveVerificationDetails;
use Application\Verification\Commands\UploadVerificationFiles;
use Domain\Verification\VerificationKind;
use Illuminate\Http\RedirectResponse;

/**
 * Company verification: consent, company details, documents, review, status.
 * Any signed-in member with a verified email may submit (an approved organisation membership is not
 * required); it only adds a badge.
 */
final class VerificationCompanyController extends Controller
{
    use ManagesVerificationSubmission;

    protected function kind(): VerificationKind
    {
        return VerificationKind::Company;
    }

    protected function slots(): array
    {
        return array_keys(config('network.company_document_types'));
    }

    public function details(VerificationCompanyDetailsRequest $request): RedirectResponse
    {
        $this->command(new SaveVerificationDetails($request->user()->id, $this->kind(), $request->validated()));

        return $request->boolean('save_exit')
            ? redirect()->route('verification.index')->with('status', 'Draft saved. You can continue any time.')
            : redirect()->route('verification.company.show', ['step' => 3]);
    }

    public function documents(VerificationCompanyDocumentsRequest $request): RedirectResponse
    {
        $files = [];
        foreach ($this->slots() as $slot) {
            if ($request->hasFile($slot)) {
                $files[$slot] = $request->file($slot);
            }
        }
        $missing = $this->command(new UploadVerificationFiles($request->user()->id, $this->kind(), $files));

        if ($missing !== []) {
            return redirect()->route('verification.company.show', ['step' => 3])
                ->withErrors(['registration_certificate' => 'The registration certificate and proof of address are required.']);
        }

        return $request->boolean('save_exit')
            ? redirect()->route('verification.index')->with('status', 'Draft saved. You can continue any time.')
            : redirect()->route('verification.company.show', ['step' => 4]);
    }
}
