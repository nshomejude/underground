<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shared\Csv\CsvCell;

final class CsvCellTest extends TestCase
{
    /** @return iterable<string, array{mixed, string}> */
    public static function cells(): iterable
    {
        yield 'negative integer string' => ['-500', '-500'];
        yield 'negative decimal string' => ['-12.50', '-12.50'];
        yield 'signed positive number' => ['+42', '+42'];
        yield 'negative int' => [-500, '-500'];
        yield 'float' => [1.5, '1.5'];
        yield 'null' => [null, ''];
        yield 'plain text' => ['Express Union', 'Express Union'];
        yield 'formula' => ['=HYPERLINK("http://x")', "'=HYPERLINK(\"http://x\")"];
        yield 'plus formula' => ['+cmd|x', "'+cmd|x"];
        yield 'minus formula' => ['-2+3+cmd|x', "'-2+3+cmd|x"];
        yield 'at formula' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab leader' => ["\t=1", "'\t=1"];
        yield 'cr leader' => ["\r=1", "'\r=1"];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('cells')]
    public function test_formula_cells_are_neutralised_but_numbers_are_kept(mixed $in, string $out): void
    {
        $this->assertSame($out, CsvCell::safe($in));
    }
}
