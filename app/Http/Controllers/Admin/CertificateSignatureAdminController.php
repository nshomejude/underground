<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Certificates\MembershipCertificateSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Certificates\CertificateIssuer;

/**
 * Uploads the signatories' handwritten signatures (transparent PNG) printed on membership
 * certificates. Files live on the private certificates disk; an uploaded image overrides the
 * CERTIFICATE_*_SIGNATURE env path. Changing one re-issues stored certificate PDFs on next download.
 */
final class CertificateSignatureAdminController extends Controller
{
    public function edit(CertificateIssuer $issuer): View
    {
        $present = [];

        foreach (MembershipCertificateSheet::ROLES as $role) {
            $present[$role] = $issuer->disk()->exists(MembershipCertificateSheet::signaturePath($role));
        }

        return view('admin.certificate-signatures.edit', ['present' => $present]);
    }

    public function update(Request $request, CertificateIssuer $issuer): RedirectResponse
    {
        $data = $request->validate([
            'president' => ['nullable', 'file', 'mimes:png', 'max:1024', 'dimensions:max_width=3000,max_height=1500'],
            'secretary' => ['nullable', 'file', 'mimes:png', 'max:1024', 'dimensions:max_width=3000,max_height=1500'],
            'remove' => ['nullable', 'array'],
            'remove.*' => ['in:president,secretary'],
        ]);

        foreach (MembershipCertificateSheet::ROLES as $role) {
            $path = MembershipCertificateSheet::signaturePath($role);

            if (in_array($role, $data['remove'] ?? [], true)) {
                $issuer->disk()->delete($path);
            }

            if ($request->hasFile($role)) {
                $issuer->disk()->put($path, (string) file_get_contents($request->file($role)->getRealPath()));
            }
        }

        return redirect()->route('admin.certificate-signatures.edit')->with('status', 'Certificate signatures updated.');
    }
}
