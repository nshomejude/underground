<?php

declare(strict_types=1);

namespace Interfaces\Http\Accounting;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams finance CSVs (UTF-8 with BOM for Excel, formula-injection safe). */
final class CsvResponse
{
    /** @param array{report: string, columns: array<string, string>, rows: list<array<string, mixed>>, totals: array<string, mixed>, params: array<string, mixed>} $report */
    public static function report(array $report): StreamedResponse
    {
        $columns = $report['columns'];

        $rows = (static function () use ($report, $columns): \Generator {
            yield array_values($columns);
            foreach ($report['rows'] as $row) {
                yield array_map(static fn (string $key): mixed => $row[$key] ?? '', array_keys($columns));
            }
            foreach ($report['totals'] as $key => $value) {
                yield ['TOTAL '.$key, $value];
            }
        })();

        $suffix = implode('_', array_map('strval', array_values($report['params'])));

        return self::stream($rows, $report['report'].($suffix === '' ? '' : '_'.$suffix).'.csv', ',');
    }

    /** @param iterable<list<mixed>> $rows */
    public static function stream(iterable $rows, string $filename, string $separator = ','): StreamedResponse
    {
        return response()->streamDownload(static function () use ($rows, $separator): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), $separator, '"', '');
            }
            fclose($out);
        }, preg_replace('/[^A-Za-z0-9_.-]/', '-', $filename), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function safe(mixed $cell): string
    {
        if (is_int($cell) || is_float($cell)) {
            return (string) $cell;
        }
        $cell = (string) $cell;

        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
