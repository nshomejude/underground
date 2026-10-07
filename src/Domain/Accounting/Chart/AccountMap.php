<?php

declare(strict_types=1);

namespace Domain\Accounting\Chart;

use InvalidArgumentException;

/** Resolves logical accounts ("dues_revenue") to codes of the active chart. */
final class AccountMap
{
    /** @param array<string, string> $map logical => code */
    public function __construct(public readonly string $chart, private readonly array $map) {}

    public static function fromConfig(?string $chart = null): self
    {
        $chart ??= (string) config('accounting.chart', 'syscohada');

        if (! isset(ChartCatalogue::CHARTS[$chart])) {
            throw new InvalidArgumentException('ACCOUNTING_CHART must be one of: '.implode(', ', array_keys(ChartCatalogue::CHARTS)).", got {$chart}.");
        }

        return new self($chart, (array) config("accounting.map.{$chart}", []));
    }

    public function code(string $logical): string
    {
        return $this->map[$logical] ?? throw new InvalidArgumentException("No account is mapped for '{$logical}' in chart {$this->chart}.");
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->map;
    }
}
