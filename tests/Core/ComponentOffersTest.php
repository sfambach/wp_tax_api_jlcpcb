<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiJlcpcb\Core\Api\ComponentOffers;

/** The answer's shape is not documented where we can read it: the reader must take the usual spellings (synthetic). */
final class ComponentOffersTest extends TestCase
{
    public function testOnlyACNumberIsLookedUp(): void
    {
        self::assertSame('C25804', ComponentOffers::code(' c25804 '));
        self::assertSame('C25804', ComponentOffers::code('10k 0603 C25804'));
        self::assertNull(ComponentOffers::code('BC547C'));
        self::assertNull(ComponentOffers::code('Kondensator 100nF'));
        self::assertSame(['componentCodes' => ['C25804']], ComponentOffers::payload('C25804'));
    }

    public function testAComponentBecomesAnLcscOfferWithThePriceOfTheBreakTheQuantityReaches(): void
    {
        $data = ['componentDetailResponseVOList' => [[
            'componentCode'    => 'C25804',
            'componentModelEn' => '0603WAF1002T5E',
            'componentBrandEn' => 'UNI-ROYAL(Uniroyal Elec)',
            'describe'         => '100mW Thick Film Resistors 75V ±1% 10kΩ 0603',
            'stockCount'       => 31000000,
            'componentPrices'  => [['startNumber' => 1, 'endNumber' => 99, 'productPrice' => 0.0011], ['startNumber' => 100, 'endNumber' => 999, 'productPrice' => '0.0007']],
        ]]];
        $offers = ComponentOffers::offers($data);

        self::assertSame(['LCSC', 'C25804', 'UNI-ROYAL(Uniroyal Elec)', '0603WAF1002T5E', 31000000, [[1, '0.0011'], [100, '0.0007']], 'USD'], [$offers[0]['merchant'], $offers[0]['number'], $offers[0]['maker'], $offers[0]['maker_number'], $offers[0]['stock'], $offers[0]['breaks'], $offers[0]['currency']]);
        // Lager 28.12.: the price comes without VAT, the comparison puts it on.
        self::assertTrue($offers[0]['net']);
        self::assertSame('https://www.lcsc.com/product-detail/C25804.html', $offers[0]['url']);
    }

    public function testOtherSpellingsAndNoPrices(): void
    {
        $offers = ComponentOffers::offers([['componentCode' => 'c1', 'componentModel' => 'X', 'stock' => '5', 'prices' => [['qFrom' => 10, 'price' => 2]]]]);

        self::assertSame(['C1', 'X', 5, [[10, '2']], 'USD'], [$offers[0]['number'], $offers[0]['maker_number'], $offers[0]['stock'], $offers[0]['breaks'], $offers[0]['currency']]);
        self::assertSame([[], ''], [ComponentOffers::offers(['componentCode' => 'C2'])[0]['breaks'], ComponentOffers::offers(['componentCode' => 'C2'])[0]['currency']]);
        self::assertSame([], ComponentOffers::offers(null));
    }
}
