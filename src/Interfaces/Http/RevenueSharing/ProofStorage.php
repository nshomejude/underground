<?php

declare(strict_types=1);

namespace Interfaces\Http\RevenueSharing;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stores settlement proofs (transfer receipts) on a private disk under a random name. */
final class ProofStorage
{
    /** @return array{?string, ?string} [path, original name] */
    public function store(?UploadedFile $file): array
    {
        if ($file === null) {
            return [null, null];
        }

        $path = $file->storeAs('revenue-share/proofs', Str::ulid().'.'.strtolower($file->guessExtension() ?: 'bin'), (string) config('revenue_share.attachments_disk', 'local'));

        return [$path === false ? null : $path, mb_substr($file->getClientOriginalName(), 0, 255)];
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('revenue_share.attachments_disk', 'local'));
    }
}
