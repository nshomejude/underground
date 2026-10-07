<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Illuminate\Http\Request;

/**
 * The web form uses one-line-per-item textareas for the list fields ("Label | amount", "Title | 2025-03-01").
 * This turns them into the same array shape the API accepts, before validation by OpportunityInput.
 */
final class OpportunityForm
{
    /** @return array<string, mixed> */
    public static function toInput(Request $request): array
    {
        $in = $request->only(['title', 'summary', 'amount_sought_minor', 'min_ticket_minor', 'instrument', 'stage', 'deadline', 'assets']);
        $in['share_financials'] = $request->boolean('share_financials');
        $in['use_of_funds'] = array_map(fn ($p) => ['label' => $p[0], 'amount_minor' => self::int($p[1] ?? '')], self::lines($request->input('use_of_funds_text')));
        $in['team'] = array_map(fn ($p) => ['name' => $p[0], 'role' => $p[1] ?? ''], self::lines($request->input('team_text')));
        $in['traction'] = array_filter([
            'revenue_band' => $request->input('revenue_band') ?: null,
            'employees' => $request->filled('employees') ? self::int((string) $request->input('employees')) : null,
            'customers' => $request->input('customers') ?: null,
            'milestones' => array_map(fn ($p) => ['title' => $p[0], 'date' => $p[1] ?? ''], self::lines($request->input('milestones_text'))),
            'certifications' => array_map(fn ($p) => $p[0], self::lines($request->input('certifications_text'))),
            'awards' => array_map(fn ($p) => $p[0], self::lines($request->input('awards_text'))),
            'past_funding' => array_map(fn ($p) => ['source' => $p[0], 'amount_minor' => self::int($p[1] ?? ''), 'date' => $p[2] ?? ''], self::lines($request->input('past_funding_text'))),
        ], fn ($v) => $v !== null && $v !== []);

        foreach (['min_ticket_minor', 'deadline', 'stage', 'summary', 'assets'] as $nullable) {
            if (($in[$nullable] ?? '') === '') {
                $in[$nullable] = null;
            }
        }

        return $in;
    }

    /**
     * Back to textarea text for the edit form.
     *
     * @param  list<array<string, mixed>|string>|null  $items
     * @param  list<string>  $keys
     */
    public static function text(?array $items, array $keys): string
    {
        return implode("\n", array_map(fn ($i) => is_array($i) ? implode(' | ', array_map(fn ($k) => (string) ($i[$k] ?? ''), $keys)) : (string) $i, $items ?? []));
    }

    /** @return list<list<string>> */
    private static function lines(mixed $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            if (trim($line) !== '') {
                $out[] = array_map('trim', explode('|', $line));
            }
        }

        return $out;
    }

    private static function int(string $value): int|string
    {
        $digits = preg_replace('/[\s,.]/', '', $value) ?? '';

        return ctype_digit($digits) ? (int) $digits : $value;
    }
}
