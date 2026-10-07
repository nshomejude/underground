<?php

declare(strict_types=1);

namespace Application\Companies\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Shared\Persistence\CaseInsensitiveLike;

/**
 * Filters shared by the API search, the admin list and the CSV export. Name search uses ILIKE on
 * PostgreSQL, which the trigram GIN indexes on legal_name / trade_name serve.
 */
final readonly class CompanyFilters
{
    public function __construct(
        public ?string $q = null,
        public ?string $sector = null,
        public ?string $region = null,
        public ?string $status = null,
        public ?string $tier = null,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $s = static fn (string $k): ?string => isset($input[$k]) && is_scalar($input[$k]) && trim((string) $input[$k]) !== '' ? mb_substr(trim((string) $input[$k]), 0, 120) : null;

        return new self($s('q'), $s('sector'), $s('region'), $s('status'), $s('tier'));
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return array_filter(['q' => $this->q, 'sector' => $this->sector, 'region' => $this->region, 'status' => $this->status, 'tier' => $this->tier], static fn ($v) => $v !== null);
    }

    public function apply(Builder $query): Builder
    {
        if ($this->q !== null) {
            $like = CaseInsensitiveLike::contains($this->q);
            $op = CaseInsensitiveLike::operator();
            $query->where(fn (Builder $w) => $w->where('companies.legal_name', $op, $like)
                ->orWhere('companies.trade_name', $op, $like)
                ->orWhere('companies.registration_number', $op, $like));
        }

        if ($this->sector !== null) {
            $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from('company_sector')
                ->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
                ->whereColumn('company_sector.company_id', 'companies.id')
                ->where('sectors.slug', $this->sector));
        }

        if ($this->region !== null) {
            $query->where('companies.region', $this->region);
        }

        if ($this->status !== null) {
            $query->where('companies.status', $this->status);
        }

        if ($this->tier !== null) {
            $query->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from('company_members')
                ->join('users', 'users.id', '=', 'company_members.user_id')
                ->join('membership_applications', 'membership_applications.email', '=', 'users.email')
                ->join('membership_tiers', 'membership_tiers.id', '=', 'membership_applications.tier_id')
                ->whereColumn('company_members.company_id', 'companies.id')
                ->where('company_members.role', 'owner')
                ->where('membership_applications.status', 'approved')
                ->where('membership_tiers.slug', $this->tier));
        }

        return $query;
    }
}
