<?php

declare(strict_types=1);

namespace Shared\Certificates;

use App\Support\Qr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Generic, reusable issuer of verifiable PDF certificates (membership, petition, voucher...).
 *
 *   $token  = $issuer->newToken();                                   // persist it with your record
 *   $issued = $issuer->issue('petitions.certificate', $data, 'petitions/12', $token);
 *   // persist $issued->path, ->sha256 and ->signature beside your record
 *
 * The Blade view receives $data plus `verifyUrl` and `qrSvg` (a data: URI usable as <img src>).
 * PDFs are stored on the private documents disk; the SHA-256 of the bytes is the tamper evidence
 * and, when certificates.signing_key is set, an HMAC of that hash is the application-level signature.
 */
final class CertificateIssuer
{
    public const TOKEN_LENGTH = 32;

    public function newToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    public static function looksLikeToken(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token) === 1;
    }

    /**
     * Stable SHA-256 of a canonical JSON encoding (keys sorted recursively), printable on the PDF.
     *
     * @param  array<mixed>  $canonical
     */
    public function contentHash(array $canonical): string
    {
        return hash('sha256', json_encode(self::sortKeys($canonical), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Renders the certificate PDF bytes without storing them.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $verifyToken): string
    {
        $verifyUrl = route('verify.show', ['token' => $verifyToken]);

        return Pdf::loadView($view, $data + [
            'verifyUrl' => $verifyUrl,
            'verifyToken' => $verifyToken,
            'qrSvg' => 'data:image/svg+xml;base64,'.base64_encode(Qr::svg($verifyUrl)),
        ])->setPaper('a4')->output();
    }

    /**
     * Renders, hashes, signs and stores the PDF at "certificates/{directory}/{token}.pdf".
     *
     * @param  array<string, mixed>  $data
     */
    public function issue(string $view, array $data, string $directory, ?string $verifyToken = null): IssuedCertificate
    {
        $token = $verifyToken ?? $this->newToken();

        if (! self::looksLikeToken($token)) {
            throw new InvalidArgumentException('Verify tokens must be '.self::TOKEN_LENGTH.' alphanumeric characters.');
        }

        $pdf = $this->render($view, $data, $token);
        $path = 'certificates/'.trim($directory, '/').'/'.$token.'.pdf';
        $this->disk()->put($path, $pdf);
        $sha = hash('sha256', $pdf);

        return new IssuedCertificate($token, $path, $sha, $this->sign($sha), strlen($pdf));
    }

    public function sign(string $sha256): ?string
    {
        $key = (string) config('certificates.signing_key', '');

        return $key === '' ? null : hash_hmac('sha256', $sha256, $key);
    }

    /** True when the stored bytes still match the recorded hash (and signature, when one was recorded). */
    public function isIntact(string $path, string $sha256, ?string $signature = null): bool
    {
        $bytes = $this->read($path);

        if ($bytes === null || ! hash_equals($sha256, hash('sha256', $bytes))) {
            return false;
        }

        if ($signature === null) {
            return true;
        }

        $expected = $this->sign($sha256);

        return $expected !== null && hash_equals($expected, $signature);
    }

    public function read(string $path): ?string
    {
        return $this->disk()->exists($path) ? $this->disk()->get($path) : null;
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) (config('certificates.disk') ?: config('filesystems.documents_disk', 'local')));
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(static fn (mixed $v): mixed => is_array($v) ? self::sortKeys($v) : $v, $value);
    }
}
