<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiJlcpcb\Core\Reorder\BoardSpecs;
use TaxApiJlcpcb\Core\Reorder\QuoteWords;

final class QuoteWordsTest extends TestCase
{
    public function testTheRevisionInJlcpcbsWords(): void
    {
        $words = QuoteWords::of(new BoardSpecs('Cart 1.2', 2, '1,6 mm', 'Grün', 'HASL bleifrei', '1 oz', null), 3);

        self::assertSame([
            ['key' => 'layers', 'value' => '2', 'preset' => false],
            ['key' => 'thickness', 'value' => '1.6', 'preset' => false],
            ['key' => 'colour', 'value' => 'Green', 'preset' => false],
            ['key' => 'surface', 'value' => 'LeadFree HASL', 'preset' => false],
            ['key' => 'outer', 'value' => '1oz', 'preset' => false],
            ['key' => 'qty', 'value' => '5', 'preset' => false],
        ], $words, 'Stefan 01.01.2027: «LeadFree HASL», at least 5 boards');
    }

    public function testEmptySurfaceIsLeadFreeAndLeadedStaysLeaded(): void
    {
        $empty = QuoteWords::of(new BoardSpecs('X', null, null, null, null, null, null), 12);
        self::assertSame([['key' => 'surface', 'value' => 'LeadFree HASL', 'preset' => true], ['key' => 'qty', 'value' => '12', 'preset' => false]], $empty);

        $leaded = QuoteWords::of(new BoardSpecs('X', null, null, null, 'HASL bleihaltig', null, null), 5);
        self::assertSame('HASL(with lead)', $leaded[0]['value'], 'what the revision holds is shown as it is');
    }
}
