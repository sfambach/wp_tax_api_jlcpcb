<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiJlcpcb\Core\Order\PcbParam;
use TaxApiJlcpcb\Core\Order\SerialQr;
use TaxApiJlcpcb\Core\Reorder\BoardSpecs;

final class SerialQrTest extends TestCase
{
    public function testTheOrderCarriesTheSerialConfigOnlyWhenAskedFor(): void
    {
        $specs = new BoardSpecs('X', 2, '1.6', 'green', 'HASL', '1', null);

        self::assertArrayNotHasKey('serialQrCodeConfigData', PcbParam::from($specs, 10.0, 10.0, 5)['param']);

        $out = PcbParam::from($specs, 10.0, 10.0, 5, new SerialQr('RAM2-', '001', SerialQr::DATA_MATRIX));

        self::assertSame(4, $out['param']['markOnPcb']);
        self::assertSame(['qrCodeFormat' => 2, 'qrLocation' => 1, 'prefixCode' => 'RAM2-', 'addUniqueCode' => false, 'incrCode' => '001'], $out['param']['serialQrCodeConfigData']);
        self::assertSame([], $out['missing']);
    }

    public function testJlcLimitsAreNamedNeverCut(): void
    {
        self::assertSame(['prefixCode', 'incrCode'], (new SerialQr(str_repeat('P', 20), '1234567'))->problems());
        self::assertSame(['incrCode'], (new SerialQr('A', ''))->problems());
        self::assertSame(['incrCode'], (new SerialQr('A', '0A1'))->problems());
        self::assertSame(['qrCodeFormat'], (new SerialQr('A', '1', 3))->problems());
        self::assertContains('prefixCode', PcbParam::from(new BoardSpecs('X', 2, '1.6', 'green', 'HASL', '1', null), 10.0, 10.0, 5, new SerialQr(str_repeat('P', 20), '1'))['missing']);
    }

    public function testSerialsCountUpKeepingTheWidth(): void
    {
        self::assertSame(['A-098', 'A-099', 'A-100'], (new SerialQr('A-', '098'))->serials(3));
        self::assertSame([], (new SerialQr('A-', 'x'))->serials(3));
        self::assertSame([], (new SerialQr('A-', '1'))->serials(0));
    }
}
