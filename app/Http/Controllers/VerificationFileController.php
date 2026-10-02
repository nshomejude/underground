<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesVerification;
use Application\Verification\Queries\GetVerificationDocument;
use Domain\Verification\Exceptions\SubmissionNotFound;
use Domain\Verification\VerificationKind;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Serves private verification files to the owner or to staff admins only (authorised in the query handler). */
final class VerificationFileController extends Controller
{
    use BridgesVerification;

    public function show(Request $request, string $kind, int $id, string $slot): Response
    {
        try {
            $kindEnum = VerificationKind::fromRoute($kind);
        } catch (SubmissionNotFound) {
            abort(404);
        }

        $doc = $this->query(new GetVerificationDocument($kindEnum, $id, $slot, (int) $request->user()->id));

        return response($doc->contents, 200, [
            'Content-Type' => $doc->mime,
            'Content-Disposition' => ($doc->inline ? 'inline' : 'attachment').'; filename="'.$doc->downloadName.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
