<?php

declare(strict_types=1);

namespace Application\Verification\Support;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Services\MemberAccess;
use Domain\Verification\Repositories\DocumentVault;
use Illuminate\Support\Str;
use Infrastructure\Verification\DiskDocumentVault;

/**
 * Honest, cheap local checks on what was uploaded, plus consistency hints for the reviewer.
 * Nothing here matches faces or reads documents.
 */
final class SubmissionInspector
{
    public function __construct(
        private readonly SubmissionFiles $files,
        private readonly DocumentVault $vault,
        private readonly MemberAccess $access,
    ) {}

    /** @return list<array{label: string, ok: bool, detail: string}> */
    public function preChecks(IdentityVerification|CompanyVerification $row): array
    {
        $checks = [];
        $min = (int) config('verification.min_image_dimension', 600);
        $max = ($row instanceof CompanyVerification ? (int) config('verification.company_max_kb') : (int) config('verification.identity_max_kb')) * 1024;
        $extensions = DiskDocumentVault::MIME_EXTENSIONS;

        foreach ($this->files->of($row) as $slot => $file) {
            $label = $this->slotLabel($slot);
            $exists = $this->vault->exists($file['path'] ?? '');
            $checks[] = ['label' => $label.': file readable', 'ok' => $exists, 'detail' => $exists ? $file['name'] : 'Upload again'];
            if (! $exists) {
                continue;
            }
            $checks[] = ['label' => $label.': size and type', 'ok' => ($file['size'] ?? 0) <= $max && isset($extensions[$file['mime'] ?? '']),
                'detail' => number_format(($file['size'] ?? 0) / 1048576, 1).' MB, '.strtoupper($extensions[$file['mime'] ?? ''] ?? '?')];
            if (str_starts_with((string) ($file['mime'] ?? ''), 'image/')) {
                $long = max((int) ($file['width'] ?? 0), (int) ($file['height'] ?? 0));
                $checks[] = ['label' => $label.': resolution', 'ok' => $long >= $min, 'detail' => ($file['width'] ?? '?').' x '.($file['height'] ?? '?').' px'];
            }
        }

        return $checks;
    }

    public function slotLabel(string $slot): string
    {
        return config('network.company_document_types.'.$slot) ?? match ($slot) {
            'front' => 'Document front',
            'back' => 'Document back',
            'selfie' => 'Selfie with document',
            default => ucfirst(str_replace('_', ' ', $slot)),
        };
    }

    /**
     * Local consistency hints for the reviewer (never a decision).
     *
     * @return list<array{level: string, text: string}>
     */
    public function hints(IdentityVerification|CompanyVerification $row): array
    {
        $hints = [];
        $user = $row->user;

        if ($row instanceof IdentityVerification) {
            similar_text(self::norm((string) $row->full_name_on_document), self::norm($user->name), $pct);
            $pct = (int) round($pct);
            $hints[] = ['level' => $pct >= 85 ? 'ok' : ($pct >= 60 ? 'warn' : 'bad'),
                'text' => "Name on document vs account name \"{$user->name}\": {$pct}% similar."];

            if ($row->document_expiry !== null) {
                $days = (int) now()->startOfDay()->diffInDays($row->document_expiry, false);
                $soon = (int) config('verification.expiring_soon_days', 90);
                $hints[] = $days < 0
                    ? ['level' => 'bad', 'text' => 'Document is already expired.']
                    : ['level' => $days <= $soon ? 'warn' : 'ok', 'text' => $days <= $soon ? "Document expires in {$days} days." : 'Document is valid for '.$days.' more days.'];
            }
        } else {
            $hints[] = ['level' => 'ok', 'text' => 'Applicant: '.$user->name.' ('.$user->email.').'];
        }

        $slug = $this->access->tierSlug($user);
        $hints[] = ['level' => $slug ? 'ok' : 'warn', 'text' => $slug ? 'Approved member, tier: '.str_replace('-', ' ', $slug).'.' : 'No approved membership on this email yet.'];

        if ($row instanceof IdentityVerification && $row->document_country) {
            $hints[] = ['level' => 'info', 'text' => 'Document issued in '.$row->document_country.'.'];
        }

        return $hints;
    }

    private static function norm(string $name): string
    {
        return (string) Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z ]/', '')->squish();
    }
}
