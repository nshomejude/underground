<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Re-encodes an uploaded image with GD, scaled down to fit a box. Re-encoding also
 * strips metadata and anything that is not pixel data. Returns null when GD is
 * missing or the bytes are not a decodable image.
 */
final class ImageResizer
{
    /** @return array{bytes: string, mime: string, extension: string}|null */
    public static function fit(string $contents, int $maxWidth, int $maxHeight, bool $keepAlpha = false): ?array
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
        $scale = min(1, $maxWidth / max(1, $w), $maxHeight / max(1, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        if ($keepAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, (int) imagecolorallocatealpha($dst, 0, 0, 0, 127));
        } else {
            imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 84);
            $mime = 'image/webp';
            $ext = 'webp';
        } elseif ($keepAlpha) {
            imagepng($dst, null, 8);
            $mime = 'image/png';
            $ext = 'png';
        } else {
            imagejpeg($dst, null, 86);
            $mime = 'image/jpeg';
            $ext = 'jpg';
        }
        $bytes = (string) ob_get_clean();

        return $bytes === '' ? null : ['bytes' => $bytes, 'mime' => $mime, 'extension' => $ext];
    }
}
