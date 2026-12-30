<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiJlcpcb\WordPress\Plugin;

/**
 * Earth r74 (30.12.): the demand's shop «JLCPCB» did not ask the module — its offers are LCSC's, and only «LCSC» counted.
 */
final class AskedShopsTest extends TestCase
{
    public function testJlcpcbAndLcscFirmsAskTheModule(): void
    {
        foreach (['JLCPCB', 'JLCPCB.com', 'LCSC Electronics', 'LCSC'] as $firm) {
            self::assertTrue(Plugin::asked([$firm], ...Plugin::ASKED_AS), $firm);
        }
    }

    public function testOtherShopsDoNotAskIt(): void
    {
        foreach (['Mouser Electronics', 'TME Germany', 'JLC', 'LCSCX'] as $firm) {
            self::assertFalse(Plugin::asked([$firm], ...Plugin::ASKED_AS), $firm);
        }

        self::assertTrue(Plugin::asked([], ...Plugin::ASKED_AS), 'no shops named: every module answers');
    }
}
