<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Models;

use Domain\Companies\ValueObjects\CompanyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $slug
 * @property string $legal_name
 * @property ?string $trade_name
 * @property ?string $tax_id
 * @property string $status
 * @property ?string $region
 * @property ?string $logo_path
 */
class Company extends Model
{
    use SoftDeletes;

    protected $table = 'companies';

    protected $guarded = ['id'];

    protected $hidden = ['tax_id'];

    protected function casts(): array
    {
        return [
            'tax_id' => 'encrypted',
            'legacy_sectors' => 'array',
            'employees_count' => 'integer',
            'founded_year' => 'integer',
            'public_listing' => 'boolean',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(CompanyOffering::class)->orderBy('position')->orderBy('id');
    }

    public function people(): HasMany
    {
        return $this->hasMany(CompanyPerson::class)->orderBy('position')->orderBy('id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(CompanyBranch::class)->orderByDesc('is_headquarters')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CompanyDocument::class)->orderByDesc('id');
    }

    public function statusEnum(): CompanyStatus
    {
        return CompanyStatus::from($this->status);
    }

    public function displayName(): string
    {
        return $this->trade_name ?: $this->legal_name;
    }

    public function ownerId(): ?int
    {
        $id = $this->members()->where('role', 'owner')->orderBy('id')->value('user_id');

        return $id === null ? null : (int) $id;
    }

    public function regionName(): ?string
    {
        return $this->region === null ? null : (config('companies.regions')[$this->region] ?? $this->region);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk((string) config('companies.logos_disk', 'public'))->url($this->logo_path);
    }

    /** @return list<array{id: int, slug: string, name: string, is_primary: bool}> */
    public function sectorList(): array
    {
        return DB::table('company_sector')
            ->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
            ->where('company_sector.company_id', $this->id)
            ->orderByDesc('company_sector.is_primary')->orderBy('sectors.name')
            ->get(['sectors.id', 'sectors.slug', 'sectors.name', 'company_sector.is_primary'])
            ->map(fn (object $r): array => ['id' => (int) $r->id, 'slug' => (string) $r->slug, 'name' => (string) $r->name, 'is_primary' => (bool) $r->is_primary])
            ->all();
    }
}
