<?php

declare(strict_types=1);

namespace Infrastructure\Verification;

use Domain\Verification\Exceptions\RuleViolated;
use Domain\Verification\Repositories\DocumentVault;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DiskDocumentVault implements DocumentVault
{
    public const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('filesystems.documents_disk', 'local'));
    }

    public function store(int $ownerId, UploadedFile $file, string $slot): array
    {
        $mime = (string) $file->getMimeType();
        $ext = self::MIME_EXTENSIONS[$mime] ?? null;
        if ($ext === null) {
            throw RuleViolated::on($slot, 'This file type is not accepted.');
        }

        $size = null;
        if (str_starts_with($mime, 'image/') && ($info = @getimagesize($file->getRealPath())) !== false) {
            $size = [$info[0], $info[1]];
        }

        $dir = trim((string) config('network.verification_path', 'verification'), '/').'/'.$ownerId;
        $path = $dir.'/'.Str::uuid().'.'.$ext;
        $this->disk()->put($path, (string) file_get_contents($file->getRealPath()));

        return [
            'path' => $path,
            'name' => Str::limit(preg_replace('/[^\w .()-]+/u', '', $file->getClientOriginalName()) ?: 'upload.'.$ext, 80, ''),
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
        ];
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function get(string $path): string
    {
        return (string) $this->disk()->get($path);
    }

    public function delete(string $path): bool
    {
        return $this->disk()->delete($path);
    }
}
