<?php

declare(strict_types=1);

namespace Domain\Projects;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * Business rules of programme files: a brochure (one PDF), a video poster (one image),
 * documents (titled files, up to MAX_DOCUMENTS) and partners (name, optional link and
 * logo, up to MAX_PARTNERS). Accepted types are checked against the sniffed MIME type,
 * never the client's claim or the file name.
 */
final class ProgrammeFileRules
{
    public const BROCHURE = 'brochure';

    public const POSTER = 'poster';

    public const DOCUMENT = 'document';

    public const PARTNER = 'partner';

    public const KINDS = [self::BROCHURE, self::POSTER, self::DOCUMENT, self::PARTNER];

    /** Kinds holding a single file: a new upload replaces the previous one. */
    public const SINGLE = [self::BROCHURE, self::POSTER];

    public const MAX_DOCUMENTS = 20;

    public const MAX_PARTNERS = 24;

    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Sniffed MIME => display label. */
    public const DOCUMENT_MIMES = [
        'application/pdf' => 'PDF',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'DOCX',
        'application/msword' => 'DOC',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
        'application/vnd.ms-excel' => 'XLS',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'PPTX',
        'image/jpeg' => 'JPG',
        'image/png' => 'PNG',
        'image/webp' => 'WEBP',
    ];

    /** @return list<string> */
    public static function allowedMimes(string $kind): array
    {
        return match ($kind) {
            self::BROCHURE => ['application/pdf'],
            self::POSTER, self::PARTNER => self::IMAGE_MIMES,
            self::DOCUMENT => array_keys(self::DOCUMENT_MIMES),
            default => [],
        };
    }

    /** Max upload size in KB. */
    public static function maxKb(string $kind): int
    {
        return match ($kind) {
            self::BROCHURE, self::DOCUMENT => 20480,
            default => 5120,
        };
    }

    /** @throws RuleViolation */
    public static function assertAcceptable(string $kind, ?string $sniffedMime, int $size, int $existingCount): void
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw RuleViolation::invalid('Unknown programme file kind.', 'kind');
        }
        if ($sniffedMime !== null && ! in_array($sniffedMime, self::allowedMimes($kind), true)) {
            throw RuleViolation::invalid(sprintf('This file type (%s) is not accepted here.', $sniffedMime), 'file');
        }
        if ($size > self::maxKb($kind) * 1024) {
            throw RuleViolation::invalid(sprintf('The file may not exceed %d MB.', intdiv(self::maxKb($kind), 1024)), 'file');
        }
        if ($kind === self::DOCUMENT && $existingCount >= self::MAX_DOCUMENTS) {
            throw RuleViolation::invalid(sprintf('A programme lists at most %d documents.', self::MAX_DOCUMENTS), 'file');
        }
        if ($kind === self::PARTNER && $existingCount >= self::MAX_PARTNERS) {
            throw RuleViolation::invalid(sprintf('A programme lists at most %d partners.', self::MAX_PARTNERS), 'partner_name');
        }
    }

    /** "PDF • 1.2 MB" (locale-neutral decimal point; FR uses a comma). */
    public static function describe(?string $mime, ?int $size, string $locale = 'en'): string
    {
        $label = $mime !== null ? (self::DOCUMENT_MIMES[$mime] ?? strtoupper((string) substr((string) strrchr($mime, '/'), 1))) : null;

        return implode(' • ', array_filter([$label, $size !== null ? self::humanSize($size, $locale) : null]));
    }

    public static function humanSize(int $bytes, string $locale = 'en'): string
    {
        $units = $locale === 'fr' ? ['o', 'Ko', 'Mo', 'Go'] : ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        $text = $i === 0 ? (string) (int) $value : number_format($value, 1, $locale === 'fr' ? ',' : '.', '');

        return $text.' '.$units[$i];
    }
}
