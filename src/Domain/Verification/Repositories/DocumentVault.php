<?php

declare(strict_types=1);

namespace Domain\Verification\Repositories;

use Illuminate\Http\UploadedFile;

/** Private storage for uploaded documents. Never public; served only through an authorised handler. */
interface DocumentVault
{
    /** @return array{path: string, name: string, mime: string, size: int, width: ?int, height: ?int} */
    public function store(int $ownerId, UploadedFile $file, string $slot): array;

    public function exists(string $path): bool;

    public function get(string $path): string;

    public function delete(string $path): bool;
}
