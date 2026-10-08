<?php

declare(strict_types=1);

namespace Shared\Csv;

/**
 * Spreadsheet formula-injection neutralisation for every CSV export.
 *
 * A text cell starting with = + - @ (or a tab / carriage return) is prefixed with a single quote so
 * Excel and LibreOffice show it as text. Valid numbers (e.g. "-500", "+42", "-12.50") are left
 * untouched: prefixing them would corrupt Sage and report imports.
 */
final class CsvCell
{
    private const LEADERS = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(mixed $cell): string
    {
        if ($cell === null) {
            return '';
        }
        if (is_int($cell) || is_float($cell)) {
            return (string) $cell;
        }

        $cell = (string) $cell;

        return self::isDangerous($cell) ? "'".$cell : $cell;
    }

    /** True when the text would be evaluated as a formula (numbers never are). */
    public static function isDangerous(string $cell): bool
    {
        return $cell !== '' && in_array($cell[0], self::LEADERS, true) && ! is_numeric($cell);
    }
}
