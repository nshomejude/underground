<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use Domain\Network\Services\AvatarStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profile photos under profiles/ on the configured avatars disk (filesystems.avatars_disk:
 * `public` locally, `s3` in production), centre-cropped to a 512px square when GD is available.
 */
final class PublicDiskAvatarStore implements AvatarStore
{
    private function disk(): Filesystem
    {
        return Storage::disk((string) config('filesystems.avatars_disk', 'public'));
    }

    public function store(string $localPath, string $extension): string
    {
        $processed = $this->squareAvatar((string) file_get_contents($localPath));

        if ($processed !== null) {
            $path = 'profiles/'.Str::random(32).'.jpg';
            $this->disk()->put($path, $processed);

            return $path;
        }

        return (string) $this->disk()->putFileAs('profiles', new File($localPath), Str::random(32).'.'.$extension);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && str_starts_with($path, 'profiles/')) {
            $this->disk()->delete($path);
        }
    }

    /** Centre-crop to a square and resize to 512px as JPEG (null when GD is unavailable or the image is unreadable). */
    private function squareAvatar(string $contents): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $src = @imagecreatefromstring($contents);

        if ($src === false) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(512, 512);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 512, 512, $side, $side);

        ob_start();
        imagejpeg($dst, null, 86);
        $out = (string) ob_get_clean();

        return $out !== '' ? $out : null;
    }
}
