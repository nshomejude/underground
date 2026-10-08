<?php

declare(strict_types=1);

namespace Infrastructure\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** An uploaded programme file (brochure, poster, document) or partner entry. See ProgrammeFileRules. */
final class ProgrammeFile extends Model
{
    protected $table = 'programme_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer', 'position' => 'integer', 'project_id' => 'integer'];
    }

    public function hasFile(): bool
    {
        return $this->disk !== null && $this->path !== null;
    }

    public function deleteStoredFile(): void
    {
        if ($this->hasFile() && str_starts_with((string) $this->path, 'programmes/')) {
            Storage::disk((string) $this->disk)->delete((string) $this->path);
        }
    }
}
