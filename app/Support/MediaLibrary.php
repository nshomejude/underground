<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Named photo slots of the public pages (config/media_slots.php). A slot shows the
 * admin-uploaded replacement when there is one, else its INTERIM fallback file.
 * Replacements carry a credit/licence line so docs/design/photo-credits.md can be
 * kept up to date. Loaded once per request (scoped binding).
 */
final class MediaLibrary
{
    /** @var array<string, object>|null */
    private ?array $rows = null;

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function slots(): array
    {
        return (array) config('media_slots.slots', []);
    }

    public static function exists(string $slot): bool
    {
        return isset(self::slots()[$slot]);
    }

    /** Public URL of the slot's image (replacement, else the interim file). */
    public function url(string $slot): string
    {
        $row = $this->rows()[$slot] ?? null;
        if ($row !== null) {
            return Storage::disk((string) $row->disk)->url((string) $row->path);
        }

        return asset(self::slots()[$slot][2] ?? 'images/fx/home/hero-reunification.webp');
    }

    /** @return object{slot: string, disk: string, path: string, credit: string, original_name: ?string, uploaded_by: ?int, updated_at: string}|null */
    public function replacement(string $slot): ?object
    {
        return $this->rows()[$slot] ?? null;
    }

    public function replace(string $slot, UploadedFile $file, string $credit, ?int $userId): void
    {
        if (! self::exists($slot)) {
            throw new InvalidArgumentException("Unknown media slot {$slot}.");
        }

        $max = (int) config('media_slots.max_width', 1920);
        $image = ImageResizer::fit((string) file_get_contents($file->getRealPath()), $max, $max);
        if ($image === null && extension_loaded('gd')) {
            throw new InvalidArgumentException('The file is not a readable image.');
        }
        $disk = (string) config('media_slots.disk', 'public');
        $ext = $image['extension'] ?? strtolower($file->guessExtension() ?: 'jpg');
        $path = 'media/'.$slot.'-'.Str::random(12).'.'.$ext;
        Storage::disk($disk)->put($path, $image['bytes'] ?? (string) file_get_contents($file->getRealPath()));

        $old = $this->replacement($slot);
        $values = [
            'disk' => $disk,
            'path' => $path,
            'credit' => $credit,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'uploaded_by' => $userId,
            'updated_at' => now(),
        ];
        if ($old === null) {
            DB::table('media_slots')->insert(['slot' => $slot, 'created_at' => now()] + $values);
        } else {
            DB::table('media_slots')->where('slot', $slot)->update($values);
            $this->deleteFile($old);
        }
        $this->rows = null;
    }

    /** Back to the interim file. */
    public function reset(string $slot): void
    {
        $old = $this->replacement($slot);
        if ($old !== null) {
            DB::table('media_slots')->where('slot', $slot)->delete();
            $this->deleteFile($old);
        }
        $this->rows = null;
    }

    /** @return array<string, object> */
    private function rows(): array
    {
        if ($this->rows === null) {
            try {
                $this->rows = DB::table('media_slots')->get()->keyBy('slot')->all();
            } catch (Throwable) {
                $this->rows = [];
            }
        }

        return $this->rows;
    }

    private function deleteFile(object $row): void
    {
        if (str_starts_with((string) $row->path, 'media/')) {
            Storage::disk((string) $row->disk)->delete((string) $row->path);
        }
    }
}
