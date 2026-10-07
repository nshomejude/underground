<?php

declare(strict_types=1);

namespace Infrastructure\Companies;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Private storage for company documents (same pattern as the verification DiskDocumentVault):
 * content-sniffed MIME allow-list, random file names under companies/{id}/, never a public URL.
 */
class CompanyDocumentVault
{
    public const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('companies.documents_disk', 'local'));
    }

    /**
     * Copies a local (uploaded) file into the vault.
     *
     * @return array{path: string, mime: string, size: int}
     */
    public function store(int $companyId, string $localPath): array
    {
        if (! is_file($localPath)) {
            throw RuleViolation::invalid('The upload could not be read.', 'file');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($localPath);
        $ext = self::MIME_EXTENSIONS[$mime] ?? throw RuleViolation::invalid('Upload a PDF, JPEG, PNG or WebP file.', 'file');

        $size = (int) filesize($localPath);
        if ($size > (int) config('companies.documents_max_kb', 10240) * 1024) {
            throw RuleViolation::invalid('The file is too large.', 'file');
        }

        $path = trim((string) config('companies.documents_path', 'companies'), '/').'/'.$companyId.'/'.Str::uuid().'.'.$ext;
        $this->disk()->put($path, (string) file_get_contents($localPath));

        return ['path' => $path, 'mime' => $mime, 'size' => $size];
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }
}
