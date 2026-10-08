<?php

declare(strict_types=1);

namespace App\Services\Certificates;

use App\Models\MembershipCertificate;
use App\Support\Code128;
use Carbon\CarbonInterface;
use Domain\Membership\Entities\MembershipApplication;
use Illuminate\Support\Facades\DB;
use Shared\Certificates\CertificateIssuer;

/**
 * Builds the view data for the A4 membership certificate (PDF and HTML preview share it).
 *
 * The tier picks a design variant from config/certificates.php. Company facts (RCCM, NIU last 4,
 * sector, seat, representative) come from the member's company record when one is linked;
 * missing facts print "À préciser / To be specified". The NIU is never printed in full.
 */
final class MembershipCertificateSheet
{
    private const MONTHS = ['JANVIER', 'FÉVRIER', 'MARS', 'AVRIL', 'MAI', 'JUIN', 'JUILLET', 'AOÛT', 'SEPTEMBRE', 'OCTOBRE', 'NOVEMBRE', 'DÉCEMBRE'];

    public const ROLES = ['president', 'secretary'];

    /** @var array<string, string> */
    private static array $art = [];

    /** Private-disk path of an uploaded signature image (admin > certificate signatures). */
    public static function signaturePath(string $role): string
    {
        return 'certificates/signatures/'.$role.'.png';
    }

    public static function variantFor(string $tierSlug): string
    {
        $variant = config('certificates.tiers.'.$tierSlug);

        return is_string($variant) && is_array(config('certificates.variants.'.$variant))
            ? $variant
            : (string) config('certificates.default_variant', 'standard');
    }

    /** @return array<string, mixed> */
    public function build(MembershipApplication $application, MembershipCertificate $certificate, ?int $userId, string $tierName, ?string $certificateTitle = null): array
    {
        $variantKey = self::variantFor($application->tier->value);
        /** @var array<string, mixed> $variant */
        $variant = config('certificates.variants.'.$variantKey);
        // The tier's own certificate title (admin-editable) names the category in English.
        if ($certificateTitle !== null && $certificateTitle !== '') {
            $variant['title_en'] = $certificateTitle;
        }
        $company = $userId === null ? null : $this->company($userId);
        $issued = $certificate->issued_at;
        $sequence = (int) preg_replace('/\D/', '', substr((string) $certificate->serial, -6));
        $serial = (string) $certificate->serial;

        return [
            'variantKey' => $variantKey,
            'variant' => $variant,
            'tierName' => $tierName,
            'holder' => $company['legal_name'] ?? ($application->organisation ?? $application->name),
            'memberId' => (string) $application->memberId(),
            'membershipNo' => sprintf('FEC/%s/%s/%06d', $variant['code'], $issued->format('Y'), $sequence),
            'registration' => $company['registration_number'] ?? null,
            'niuMasked' => isset($company['tax_id_last4']) && $company['tax_id_last4'] !== '' ? '••••••••'.substr((string) $company['tax_id_last4'], -4) : null,
            'sector' => $company['sector'] ?? null,
            'seat' => $company['seat'] ?? ($application->country !== null ? $application->country : null),
            'representative' => $company['representative'] ?? $application->name,
            'capacity' => $company['capacity'] ?? null,
            'admittedFr' => self::frDate($issued),
            'admittedEn' => strtoupper($issued->format('d F Y')),
            'validityFr' => 'DU '.self::frDate($issued).' AU '.self::frDate($certificate->valid_through),
            'validityEn' => 'FROM '.strtoupper($issued->format('d F Y').' TO '.$certificate->valid_through->format('d F Y')),
            'place' => (string) config('certificates.place', 'Yaoundé'),
            'issuedDay' => $issued->format('d/m/Y'),
            'serial' => $serial,
            'serialShort' => sprintf('%06d', $sequence),
            'barcodeSvg' => 'data:image/svg+xml;base64,'.base64_encode(Code128::svg($serial, '#111111', 40)),
            'signatories' => $this->signatories(),
            'art' => self::art(),
            'micro' => str_repeat('FECAPME · AUTHENTIQUE · AUTHENTIC · '.$serial.' · ', 5),
        ];
    }

    public static function frDate(CarbonInterface $date): string
    {
        return $date->format('d').' '.self::MONTHS[(int) $date->format('n') - 1].' '.$date->format('Y');
    }

    /** @return array<string, string> data: URIs of the art layers, cached per process */
    public static function art(): array
    {
        if (self::$art !== []) {
            return self::$art;
        }

        $files = [
            'classic' => resource_path('certificates/art/frame-classic.jpg'),
            'institutional' => resource_path('certificates/art/frame-institutional.jpg'),
            'hologram' => resource_path('certificates/art/hologram.jpg'),
            'cartouche' => resource_path('certificates/art/cartouche.png'),
            'emblem' => public_path('images/brand/fecapme-emblem-256.png'),
            'seal' => public_path('images/brand/fecapme-seal-512.png'),
        ];

        foreach ($files as $key => $path) {
            $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
            self::$art[$key] = is_file($path) ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path)) : '';
        }

        return self::$art;
    }

    /** @return array<string, array{name: ?string, image: ?string}> */
    private function signatories(): array
    {
        $out = [];

        $disk = app(CertificateIssuer::class)->disk();

        foreach (self::ROLES as $role) {
            $name = config("certificates.signatories.$role.name");
            $image = config("certificates.signatories.$role.image");
            $path = is_string($image) && $image !== '' ? (is_file($image) ? $image : base_path($image)) : null;
            $bytes = $disk->exists(self::signaturePath($role)) ? $disk->get(self::signaturePath($role))
                : ($path !== null && is_file($path) ? file_get_contents($path) : null);

            $out[$role] = [
                'name' => is_string($name) && $name !== '' ? $name : null,
                'image' => is_string($bytes) && $bytes !== '' ? 'data:image/png;base64,'.base64_encode($bytes) : null,
            ];
        }

        return $out;
    }

    /** @return array<string, string|null>|null */
    private function company(int $userId): ?array
    {
        $company = DB::table('company_members as m')
            ->join('companies as c', 'c.id', '=', 'm.company_id')
            ->where('m.user_id', $userId)
            ->whereNull('c.deleted_at')
            ->first(['c.id', 'c.legal_name', 'c.registration_number', 'c.tax_id_last4', 'c.city', 'c.region', 'c.address']);

        if ($company === null) {
            return null;
        }

        $sector = DB::table('company_sector as cs')->join('sectors as s', 's.id', '=', 'cs.sector_id')
            ->where('cs.company_id', $company->id)->orderByDesc('cs.is_primary')->value('s.name');
        $person = DB::table('company_people')->where('company_id', $company->id)
            ->orderByRaw("case role when 'ceo' then 0 when 'director' then 1 else 2 end")->orderBy('position')
            ->first(['full_name', 'title']);

        return [
            'legal_name' => $company->legal_name,
            'registration_number' => $company->registration_number,
            'tax_id_last4' => $company->tax_id_last4,
            'sector' => is_string($sector) ? $sector : null,
            'seat' => $company->city !== null ? trim($company->city.($company->region !== null ? ', '.ucfirst((string) $company->region) : '')) : null,
            'representative' => $person?->full_name,
            'capacity' => $person?->title,
        ];
    }
}
