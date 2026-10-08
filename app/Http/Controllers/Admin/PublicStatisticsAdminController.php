<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Http\Controllers\Controller;
use Application\Content\Queries\PublicStatistics;
use Domain\Content\PublicStatistics\PublicStatisticRepository;
use Domain\Content\PublicStatistics\StatisticCatalog;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin > Content > Public statistics: the figures of the homepage, Adhésion and
 * services bands. Each one is "live" (computed from real data) or "manual".
 */
final class PublicStatisticsAdminController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly PublicStatistics $stats,
        private readonly PublicStatisticRepository $repository,
    ) {}

    public function edit(): View
    {
        $settings = $this->repository->settings();

        return view('admin.public-statistics.edit', [
            'stats' => $this->stats->all(),
            'settings' => $settings,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(StatisticCatalog::KEYS) as $key) {
            $rules["stats.{$key}.mode"] = ['required', Rule::in([StatisticCatalog::MODE_LIVE, StatisticCatalog::MODE_MANUAL])];
            $rules["stats.{$key}.value"] = ['nullable', 'string', 'max:20', "required_if:stats.{$key}.mode,manual"];
            $rules["stats.{$key}.as_of"] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];
        }
        $data = $request->validate($rules, [], $this->attributes())['stats'];

        try {
            foreach ($data as $key => $row) {
                StatisticCatalog::assertValid((string) $key, $row['mode'], $row['value'] ?? null);
            }
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        DB::transaction(function () use ($data): void {
            foreach ($data as $key => $row) {
                $manual = $row['mode'] === StatisticCatalog::MODE_MANUAL;
                $this->repository->save(
                    (string) $key,
                    $row['mode'],
                    trim((string) ($row['value'] ?? '')) ?: null,
                    $manual ? (($row['as_of'] ?? null) ?: now()->toDateString()) : null,
                );
            }
        });
        $this->stats->forget();

        return redirect()->route('admin.public-statistics.edit')->with('status', 'Public statistics updated.');
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        $out = [];
        foreach (array_keys(StatisticCatalog::KEYS) as $key) {
            $label = __('admin_content.stats.'.$key);
            $out["stats.{$key}.mode"] = $label.' mode';
            $out["stats.{$key}.value"] = $label.' value';
            $out["stats.{$key}.as_of"] = $label.' "as of" date';
        }

        return $out;
    }
}
