<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Shared\Verification\VerifiableResolver;
use Shared\Verification\VerifiedDocument;

/**
 * Public verification of any issued document, reached by scanning its QR code. Every service
 * tagged VerifiableResolver::TAG (membership certificates, petition certificates, vouchers...)
 * is asked in turn; the first that recognises the token wins. Only public, non-sensitive facts
 * are shown. Facts keys starting with "_" are meta: "_state" (valid|expired|revoked),
 * "_fingerprint" and "_through" (the end of the validity period).
 */
final class VerifyController extends Controller
{
    public function __construct(private readonly Container $container) {}

    /** "Vérifier une adhésion": a typed code is sent on to the same result page the QR code opens. */
    public function index(Request $request): Response|RedirectResponse
    {
        $token = trim((string) $request->query('token', ''));

        if ($token !== '') {
            $request->merge(['token' => $token])->validate(
                ['token' => ['string', 'max:64', 'regex:/^[A-Za-z0-9]+$/']],
                ['token.regex' => __('directory.verify_invalid')],
            );

            return redirect()->route('verify.show', $token);
        }

        return response()->view('verify.index', ['token' => ''])->withHeaders(['X-Robots-Tag' => 'noindex']);
    }

    public function show(string $token): Response
    {
        $document = $this->resolve($token);

        $state = 'not_found';
        $facts = null;

        if ($document !== null) {
            $state = (string) ($document->facts['_state'] ?? ($document->valid ? 'valid' : 'revoked'));
            $state = in_array($state, ['valid', 'expired', 'revoked'], true) ? $state : 'revoked';
            $facts = $document->facts;
        }

        $response = response()->view('verify.show', [
            'state' => $state,
            'facts' => $facts,
            'document' => $document,
            'checkedAt' => now(),
            'token' => $token,
        ], $state === 'not_found' ? 404 : 200);

        return $response->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function resolve(string $token): ?VerifiedDocument
    {
        foreach ($this->container->tagged(VerifiableResolver::TAG) as $resolver) {
            $document = $resolver instanceof VerifiableResolver ? $resolver->resolve($token) : null;

            if ($document !== null) {
                return $document;
            }
        }

        return null;
    }
}
