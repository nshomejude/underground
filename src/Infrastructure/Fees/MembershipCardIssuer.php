<?php

declare(strict_types=1);

namespace Infrastructure\Fees;

use App\Models\MembershipCertificate;
use App\Models\User;
use DateTimeInterface;
use Domain\Content\Repositories\SiteSettingRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Shared\Certificates\CertificateIssuer;

/**
 * Generates a printable CR80 (85.6 x 54 mm) membership card PDF through the shared
 * CertificateIssuer. The QR code points at /verify with the member's certificate token,
 * so a scanned card resolves to the live membership status.
 */
final class MembershipCardIssuer
{
    public function __construct(
        private readonly CertificateIssuer $issuer,
        private readonly SiteSettingRepository $settings,
    ) {}

    /** @return string the private-disk path of the card PDF */
    public function issueFor(int $userId, int $requestId): string
    {
        return $this->issuer->issue('fees.membership-card', $this->data($userId), 'cards/'.$userId, $this->tokenFor($userId))->path;
    }

    /** Renders the card PDF bytes for on-demand download, without storing them. */
    public function render(int $userId): string
    {
        return $this->issuer->render('fees.membership-card', $this->data($userId), $this->tokenFor($userId));
    }

    /** @return array<string, mixed> */
    public function data(int $userId): array
    {
        $user = User::query()->find($userId) ?? throw RuleViolation::notFound('Member not found.');
        $application = $this->application($user);
        $certificate = MembershipCertificate::query()->where('application_reference', $application->reference)->whereNull('revoked_at')->latest('issued_at')->first();

        $joined = $certificate?->issued_at ?? Carbon::parse((string) $application->submitted_at);
        $through = $certificate?->valid_through ?? now()->endOfYear();
        $settings = $this->settings->current();

        return [
            'name' => (string) ($application->applicant_name ?: $user->name),
            'company' => (string) ($application->organisation ?? ''),
            'memberNumber' => (string) ($application->member_id ?? ''),
            'tier' => (string) $application->tier_name,
            'validThrough' => $through->format('d/m/Y'),
            'joinedOn' => self::frenchDate($joined),
            'validity' => self::frenchDate($joined).' – '.self::frenchDate($through),
            'publicVerifyUrl' => rtrim((string) config('app.url'), '/').'/verify',
            'contact' => [
                'website' => (string) preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')),
                'email' => $settings->contactEmail,
                'phone' => (string) ($settings->contactPhone ?? ''),
                'address' => (string) ($settings->contactAddress ?: config('certificates.card.address')),
            ],
        ];
    }

    /**
     * Auto-fits the company name into a fixed-width column (the QR/hologram column
     * stays clear): shrink the font in steps, then wrap to two lines, then ellipsis.
     *
     * @param  float  $em  average uppercase glyph width in em for the face used
     * @return array{size: float, lines: list<string>}
     */
    public static function fitCompany(string $name, float $widthMm = 41.0, float $em = 0.68): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $fits = fn (string $text, float $pt): bool => mb_strlen($text) * $pt * 0.3528 * $em <= $widthMm;

        foreach ([8.8, 7.8, 6.8, 6.0] as $pt) {
            if ($fits($name, $pt)) {
                return ['size' => $pt, 'lines' => [$name]];
            }
        }

        $pt = 6.0;
        $max = (int) floor($widthMm / ($pt * 0.3528 * $em));
        $lines = [];
        $rest = $name;
        while ($rest !== '' && count($lines) < 2) {
            if (mb_strlen($rest) <= $max) {
                $lines[] = $rest;
                $rest = '';
                break;
            }
            if (count($lines) === 1) {
                $lines[] = rtrim(mb_substr($rest, 0, $max - 1)).'…';
                $rest = '';
                break;
            }
            $cut = mb_strrpos(mb_substr($rest, 0, $max + 1), ' ');
            $cut = $cut === false || $cut === 0 ? $max : $cut;
            $lines[] = rtrim(mb_substr($rest, 0, $cut));
            $rest = ltrim(mb_substr($rest, $cut));
        }

        return ['size' => $pt, 'lines' => $lines];
    }

    /** "06 Octobre 2026", the card is printed in French first. */
    public static function frenchDate(DateTimeInterface $date): string
    {
        return ucwords(Carbon::instance($date)->locale('fr')->translatedFormat('d F Y'));
    }

    private function tokenFor(int $userId): string
    {
        $user = User::query()->find($userId);
        $reference = $user === null ? null : $this->application($user)->reference;
        $token = MembershipCertificate::query()->where('application_reference', $reference)->whereNull('revoked_at')->latest('issued_at')->value('verify_token');

        return is_string($token) && CertificateIssuer::looksLikeToken($token) ? $token : $this->issuer->newToken();
    }

    private function application(User $user): object
    {
        return DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->where('a.email', mb_strtolower((string) $user->email))
            ->where('a.status', 'approved')
            ->orderByDesc('a.id')
            ->first(['a.reference', 'a.applicant_name', 'a.organisation', 'a.member_id', 'a.submitted_at', 't.name as tier_name'])
            ?? throw RuleViolation::notFound('Approved membership not found.');
    }
}
