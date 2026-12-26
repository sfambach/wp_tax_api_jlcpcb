<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiJlcpcb\Core\Api\Credentials;
use TaxApiJlcpcb\Core\Api\JlcApiException;
use TaxApiJlcpcb\Core\Api\JlcClient;
use TaxApiJlcpcb\Core\Order\OrderConsent;
use TaxApiJlcpcb\Core\Order\PcbOrdering;
use TaxApiJlcpcb\Core\Order\PcbParam;
use TaxApiJlcpcb\Core\Order\SerialQr;
use TaxApiJlcpcb\Core\Reorder\BoardSpecs;
use Taxmod\Core\Http\HttpResponse;

/** Never against JLC: every client here talks to a scripted transport on open.example. */
final class PcbOrderingTest extends TestCase
{
    private const ADDRESS = ['firstName' => 'A', 'lastName' => 'B', 'streetAddress' => 'Weg 1', 'addressLine2' => '-', 'city' => 'Stadt',
        'country' => 'DE', 'province' => 'BE', 'postalCode' => '10000', 'cellOrMobileNumber' => '000', 'email' => 'left@out'];

    private static function ordering(ScriptedTransport $transport, string $quote = ''): PcbOrdering
    {
        return new PcbOrdering(new JlcClient($transport, new Credentials('A1', 'K1', 'S1'), 'https://open.example', static fn (): int => 1700000000), $quote);
    }

    private static function specs(): BoardSpecs
    {
        return new BoardSpecs('Board', 2, '1,6 mm', 'Grün', 'HASL bleifrei', '1 oz', null);
    }

    public function testParamFromTheRevisionAndTheSize(): void
    {
        $out = PcbParam::from(self::specs(), 100.0, 80.5, 5);

        self::assertSame([], $out['missing']);
        self::assertSame(2, $out['param']['layer']);
        self::assertSame(1.6, $out['param']['thickness']);
        self::assertSame(0, $out['param']['pcbColor']);
        self::assertSame(1, $out['param']['surfaceFinish']);
        self::assertSame('1', $out['param']['copperWeight']);
        self::assertSame('', $out['param']['insideCuprumThickness']);
        self::assertSame(1, $out['param']['markOnPcb']);
        self::assertSame(4, PcbParam::from(self::specs(), 100.0, 80.0, 5, new SerialQr('A-', '001'))['param']['markOnPcb']);
    }

    public function testWhatTheRevisionDoesNotSayIsNamedNotGuessed(): void
    {
        $out = PcbParam::from(new BoardSpecs('X', null, null, 'Mattgrau', null, null, null), null, 50.0, 0);

        self::assertSame(['layer', 'width', 'thickness', 'pcbColor', 'surfaceFinish', 'qty'], $out['missing']);
    }

    public function testEnigAsksTheGoldThickness(): void
    {
        self::assertSame(2, PcbParam::finish('ENIG'));
        self::assertArrayHasKey('goldThickness', PcbParam::from(new BoardSpecs('X', 4, '1.6', 'black', 'ENIG', '1', '0.5'), 10.0, 10.0, 5)['param']);
    }

    public function testDraftKeepsOnlyTheAddressFieldsOfJlc(): void
    {
        $draft = PcbOrdering::draft('KEY', PcbParam::from(self::specs(), 100.0, 80.0, 5)['param'], self::ADDRESS, 'dhl', 'DE1');

        self::assertArrayNotHasKey('email', $draft['shippingAddress']);
        self::assertSame(1, $draft['orderType']);
        self::assertSame([], PcbOrdering::gaps($draft));
        self::assertContains('fileKey', PcbOrdering::gaps(PcbOrdering::draft('', $draft['pcbParam'], self::ADDRESS, 'dhl', 'DE1')));
    }

    public function testNoOrderWithoutAConsentForExactlyThisDraft(): void
    {
        $transport = new ScriptedTransport([]);
        $draft     = PcbOrdering::draft('KEY', PcbParam::from(self::specs(), 100.0, 80.0, 5)['param'], self::ADDRESS, 'dhl', 'DE1');
        $other     = ['pcbParam' => ['qty' => 50] + $draft['pcbParam']] + $draft;

        foreach ([null, OrderConsent::given($other, 1)] as $consent) {
            try {
                self::ordering($transport)->create($draft, $consent);
                self::fail('ordered without its own confirmation');
            } catch (JlcApiException $e) {
                self::assertStringContainsString('no confirmation', $e->getMessage());
            }
        }

        self::assertSame([], $transport->sent);
    }

    public function testNoOrderWithAGapEvenWhenConfirmed(): void
    {
        $transport = new ScriptedTransport([]);
        $draft     = PcbOrdering::draft('KEY', PcbParam::from(self::specs(), null, 80.0, 5)['param'], self::ADDRESS, 'dhl', 'DE1');

        $this->expectException(JlcApiException::class);
        $this->expectExceptionMessage('pcbParam.width');

        try {
            self::ordering($transport)->create($draft, OrderConsent::given($draft, 1));
        } finally {
            self::assertSame([], $transport->sent);
        }
    }

    public function testAConfirmedDraftGoesToCreateUnchanged(): void
    {
        $transport = new ScriptedTransport([new HttpResponse(200, '{"code":200,"data":{"orderId":"O1","batchNum":"W1","orderDate":"2026-12-23"}}')]);
        $draft     = PcbOrdering::draft('KEY', PcbParam::from(self::specs(), 100.0, 80.0, 5)['param'], self::ADDRESS, 'dhl', 'DE1');

        self::assertSame(['orderId' => 'O1', 'batchNum' => 'W1', 'orderDate' => '2026-12-23'], self::ordering($transport)->create($draft, OrderConsent::given($draft, 7)));
        self::assertSame('https://open.example' . PcbOrdering::CREATE_PATH, $transport->sent[0]->url);
        self::assertEquals($draft, json_decode($transport->sent[0]->body, true));
    }

    public function testQuoteRefusedUntilItsPathIsKnown(): void
    {
        $transport = new ScriptedTransport([]);

        self::assertFalse(self::ordering($transport)->canQuote());
        $this->expectException(JlcApiException::class);
        self::ordering($transport)->quote('KEY', []);
    }
}
