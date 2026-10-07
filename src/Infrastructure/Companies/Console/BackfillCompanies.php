<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Console;

use Application\Companies\Support\CompanySectors;
use Application\Companies\Support\Slugs;
use Domain\Companies\Events\CompanyRegistered;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyMember;
use Shared\Outbox\Outbox;

/**
 * Creates one company per user who holds an approved company verification or an approved membership
 * application, from company_verifications + member_profiles (+ the application's organisation),
 * linking the user as owner. Idempotent: users who already act for a company are skipped.
 * Free-text sectors are mapped to sectors.slug; unmatched values go to companies.legacy_sectors.
 */
final class BackfillCompanies extends Command
{
    protected $signature = 'companies:backfill {--dry-run : Report what would be created without writing}';

    protected $description = 'Create companies from existing company verifications, applications and member profiles (idempotent).';

    public function handle(CompanySectors $sectors, Outbox $outbox): int
    {
        $created = 0;
        $skipped = 0;

        foreach ($this->candidateUserIds() as $userId) {
            if (CompanyMember::query()->where('user_id', $userId)->exists()) {
                $skipped++;

                continue;
            }

            $data = $this->gather($userId);
            if ($data === null) {
                $skipped++;

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("would create: {$data['columns']['legal_name']} (user {$userId})");
                $created++;

                continue;
            }

            DB::transaction(function () use ($userId, $data, $sectors, $outbox, &$created): void {
                if (CompanyMember::query()->where('user_id', $userId)->lockForUpdate()->exists()) {
                    return;
                }

                [$known, $unknown] = $sectors->match($data['sectors']);
                $company = Company::query()->create($data['columns'] + [
                    'slug' => Slugs::unique((string) ($data['columns']['trade_name'] ?? $data['columns']['legal_name'])),
                    'status' => 'active',
                    'legacy_sectors' => $unknown === [] ? null : $unknown,
                ]);
                CompanyMember::query()->create(['company_id' => $company->id, 'user_id' => $userId, 'role' => 'owner']);
                if ($known !== []) {
                    $sectors->sync($company->id, $known);
                }

                $outbox->record(new CompanyRegistered($company->id, $userId, $company->legal_name, $sectors->slugsOf($company->id), $company->region));
                $created++;
            });
        }

        $this->info("Companies created: {$created}; skipped: {$skipped}.");

        return self::SUCCESS;
    }

    /** @return list<int> */
    private function candidateUserIds(): array
    {
        $verified = DB::table('company_verifications')->where('status', 'approved')->pluck('user_id');
        $approved = DB::table('membership_applications')->join('users', 'users.email', '=', 'membership_applications.email')
            ->where('membership_applications.status', 'approved')->pluck('users.id');

        return $verified->merge($approved)->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
    }

    /** @return array{columns: array<string, mixed>, sectors: list<mixed>}|null */
    private function gather(int $userId): ?array
    {
        $verification = DB::table('company_verifications')->where('user_id', $userId)->where('status', 'approved')
            ->whereNotIn('id', Company::withTrashed()->whereNotNull('source_verification_id')->select('source_verification_id'))
            ->orderByDesc('reviewed_at')->orderByDesc('id')->first();
        $profile = DB::table('member_profiles')->where('user_id', $userId)->first();
        $email = DB::table('users')->where('id', $userId)->value('email');
        $application = DB::table('membership_applications')->where('email', $email)->where('status', 'approved')->orderByDesc('id')->first();

        $name = $this->text($verification->company_name ?? null) ?? $this->text($profile->organisation_name ?? null) ?? $this->text($application->organisation ?? null);
        if ($name === null) {
            return null;
        }

        $founded = isset($verification->incorporation_date) ? (int) substr((string) $verification->incorporation_date, 0, 4) : null;
        $size = $this->text($profile->organisation_size ?? null);

        return [
            'columns' => [
                'legal_name' => mb_substr($name, 0, 200),
                'trade_name' => $this->text($verification->trading_name ?? null),
                'registration_number' => $this->text($verification->registration_number ?? null),
                'tax_id_last4' => $this->text($verification->tax_id_last4 ?? null),
                'founded_year' => $founded !== null && $founded >= 1850 ? $founded : null,
                'size_band' => $size !== null && array_key_exists($size, (array) config('companies.size_bands')) ? $size : null,
                'city' => $this->text($profile->city ?? null),
                'address' => $this->text($verification->registered_address ?? null),
                'website' => $this->text($verification->website ?? null) ?? $this->text($profile->organisation_website ?? null),
                'description' => $this->text($profile->offering_summary ?? null),
                'source_verification_id' => $verification->id ?? null,
            ],
            'sectors' => array_merge($this->json($verification->sectors ?? null), $this->json($profile->sectors ?? null)),
        ];
    }

    private function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    /** @return list<mixed> */
    private function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
