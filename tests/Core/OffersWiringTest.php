<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Tests\Core;

use PHPUnit\Framework\TestCase;

/**
 * Live 28.12.: the LCSC offers were hooked only where admin-post handlers are (admin-post.php, admin-ajax.php, CLI), so the
 * purchasing page (admin.php) and the background run (WP-Cron) never asked LCSC — the boundary run in the CLI did not see it.
 */
final class OffersWiringTest extends TestCase
{
    public function testTheOffersFilterStandsBeforeTheAdminPostQuestion(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/WordPress/Plugin.php');
        $filter = strpos($source, "add_filter('taxmod_supplier_offers'");
        $admin  = strpos($source, 'handlesAdminActions()');

        self::assertNotFalse($filter);
        self::assertNotFalse($admin);
        self::assertLessThan($admin, $filter, 'the offers filter must not wait for an admin-post request');
    }
}
