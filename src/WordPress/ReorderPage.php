<?php declare(strict_types=1);

namespace TaxApiJlcpcb\WordPress;

use Taxmod\WordPress\Admin\Screen;
use Taxmod\WordPress\Admin\Table;
use Taxmod\WordPress\Admin\Link;
use Taxmod\WordPress\Admin\ListPage;
use TaxApiJlcpcb\Core\Order\PcbParam;
use TaxApiJlcpcb\Core\Order\SerialQr;
use TaxApiJlcpcb\Core\Reorder\BoardSpecs;
use TaxApiJlcpcb\Core\Reorder\QuoteWords;
use TaxApiJlcpcb\Core\Reorder\RevisionFields;

/**
 * «Reorder at JLCPCB» on a board revision: a button on the revision's page in Fertigung (Stefan 01.12.: process buttons live in
 * the Logistik module, not at the record in the model) and a page with the values to type into JLC's quote form. Reads only, through the modeller's abilities; ordering and paying stay by hand
 * (his word 2026-10-28: «dein 2. vorschalg hört sich gut an» — no ordering over the API).
 *
 * @see https://github.com/sfambach/wp-taxonomy-modeler/blob/main/docs/pakete/jlc/konzept.md
 */
final class ReorderPage
{
    public const PAGE      = 'taxapijlcpcb-reorder';
    /** «Einkauf», the right of the stock module (D-1632, before in the modeller's table); named as its filter names are. */
    public const PURCHASE_RIGHT = 'taxmod_purchase';
    public const QUOTE_URL = 'https://cart.jlcpcb.com/quote';

    public static function boot(): void
    {
        // Fertigung's revision page asks here; without the manufacturing module nobody asks.
        add_filter('taxmod_mf_revision_actions', [self::class, 'action'], 10, 2);
        // Stefan 01.01.2027 (Karte «Gerber + Werte an der Position»): a bare board's line in a demand or an order shows the values
        // in JLCPCB's words, each copied with one click, and opens the quote form.
        add_filter('taxmod_board_order_line', [self::class, 'boardLine'], 20, 3);
        add_action('admin_menu', [self::class, 'register'], 20);
        // D-1085, e2e 12.12.: the page opens inside the logistics frame (Fertigung), as Platinenmaterial erzeugen does; no menu line.
        add_filter('taxmod_logistics_pages', [self::class, 'logisticsPage']);
        // D-1394: the roles this page needs, so the modeller can say which are not set on this site.
        add_filter('taxmod_roles', static function (array $roles): array {
            foreach (RevisionFields::ROLES as $group => $keys) {
                foreach ($keys as $key => $required) {
                    $roles[] = ['module' => 'jlcpcb', 'group' => $group, 'key' => $key, 'required' => $required];
                }
            }

            return $roles;
        });
    }

    /** @var array<int, BoardSpecs> the revisions read in this request — a demand lists several boards */
    private static array $specsOf = [];

    /**
     * `taxmod_board_order_line`: the revision's values as JLCPCB's form names them, each a copy button, then «JLCPCB» (the quote
     * form) and the reorder page. Nothing for a record that is no board revision.
     *
     * @param mixed $parts list of escaped HTML pieces
     * @return list<string>
     */
    public static function boardLine(mixed $parts, mixed $revision, mixed $quantity = 1): array
    {
        $parts = is_array($parts) ? array_values(array_map('strval', $parts)) : [];

        if (! current_user_can(self::PURCHASE_RIGHT) || (int) $revision <= 0) {
            return $parts;
        }

        try {
            $specs = self::$specsOf[(int) $revision] ??= self::specs((int) $revision);
        } catch (\RuntimeException) {
            return $parts;
        }

        $labels = [
            'layers' => __('Layers', 'taxapijlcpcb'), 'thickness' => __('PCB Thickness', 'taxapijlcpcb'), 'colour' => __('PCB Color', 'taxapijlcpcb'),
            'surface' => __('Surface Finish', 'taxapijlcpcb'), 'outer' => __('Outer Copper Weight', 'taxapijlcpcb'), 'qty' => __('PCB Qty', 'taxapijlcpcb'),
        ];
        $words  = [];

        foreach (QuoteWords::of($specs, (float) $quantity) as $word) {
            $title   = $word['preset'] ? __('Not set at the revision: the usual choice', 'taxapijlcpcb') : __('Copy', 'taxapijlcpcb');
            // Design-Nachtcheck 02.01. (G22): the modeller's button, its word the value; the script copies `data-taxmod-copy`.
            $words[] = esc_html($labels[$word['key']] ?? $word['key']) . ' ' . ListPage::button($word['value'] . ($word['preset'] ? ' *' : ''), attributes: ['type' => 'button', 'title' => $title, 'data-taxmod-copy' => $word['value']], icon: 'clipboard');
        }

        // G26: the modeller's link decides the tab and carries ↗.
        $words[] = Link::to(self::QUOTE_URL, __('Open JLCPCB quote form', 'taxapijlcpcb'));
        $words[] = Link::to(self::url((int) $revision), __('Reorder page', 'taxapijlcpcb'));

        return [...$parts, 'JLCPCB: ' . implode(' · ', $words)];
    }

    /** The revision's fields by role (D-1394); null while the modeller has no role table or a role is not set here. */
    private static function fields(): ?RevisionFields
    {
        if (! method_exists(\Taxmod\WordPress\ModelDoor::class, 'roles')) {
            return null;
        }

        try {
            $roles = \Taxmod\WordPress\ModelDoor::roles();

            return RevisionFields::fromRoles($roles->node(...), $roles->field(...));
        } catch (\Taxmod\Core\Exception\RoleMissing) {
            return null;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $actions
     * @return array<int, array<string, mixed>>
     */
    public static function action(array $actions, int $revision): array
    {
        if (! current_user_can(self::PURCHASE_RIGHT) || self::fields() === null) {
            return $actions;
        }

        $actions[] = [
            'label' => __('Reorder at JLCPCB', 'taxapijlcpcb'),
            'url'   => self::url($revision),
            'title' => self::released($revision)
                ? __('Shows the board settings to type into the JLCPCB quote form', 'taxapijlcpcb')
                : __('This revision is not released yet. Release it in Development before it is ordered again.', 'taxapijlcpcb'),
        ];

        return $actions;
    }

    /** `taxmod_dev_released_revisions` ['revisions' => ids] → the released ones; null (no module «Entwicklung», or its switch off) means every one. */
    public const RELEASED_FILTER = 'taxmod_dev_released_revisions';

    public static function released(int $revision): bool
    {
        $answer = apply_filters(self::RELEASED_FILTER, null, ['revisions' => [$revision]]);

        return ! is_array($answer) || in_array($revision, array_map('intval', $answer), true);
    }

    /** The page of a revision: inside the logistics frame where the stock module draws it, else on its own. */
    public static function url(int $revision): string
    {
        return class_exists(\TaxmodStock\WordPress\Admin\ModulePage::class)
            ? add_query_arg(['page' => \TaxmodStock\WordPress\Admin\ModulePage::PAGE, 'module' => self::PAGE, 'record' => (string) $revision], admin_url('admin.php'))
            : add_query_arg(['page' => self::PAGE, 'record' => (string) $revision], admin_url('admin.php'));
    }

    /**
     * @param mixed $pages the logistics pages so far
     * @return list<array<string, mixed>>
     */
    public static function logisticsPage(mixed $pages): array
    {
        $pages   = is_array($pages) ? array_values($pages) : [];
        $pages[] = ['slug' => self::PAGE, 'label' => __('Reorder at JLCPCB', 'taxapijlcpcb'), 'area' => 'production', 'capability' => self::PURCHASE_RIGHT, 'hidden' => true,
            'render' => static fn (): string => self::render(isset($_GET['record']) ? absint(wp_unslash((string) $_GET['record'])) : 0)]; // phpcs:ignore WordPress.Security -- read-only page, escaped in render()

        return $pages;
    }

    /** A page without a menu entry: it is reached from the button only. */
    public static function register(): void
    {
        add_submenu_page('taxmod', __('Reorder at JLCPCB', 'taxapijlcpcb'), '', self::PURCHASE_RIGHT, self::PAGE, static function (): void {
            print self::render(isset($_GET['record']) ? absint(wp_unslash((string) $_GET['record'])) : 0); // phpcs:ignore WordPress.Security -- read-only page, escaped in render()
        });
        // Removed only when the menu is drawn: WordPress checks access to a page against the submenu, so removing the entry
        // here locked the page («nicht berechtigt», Prüftor live check 21.11.).
        add_action('admin_head', static fn () => remove_submenu_page('taxmod', self::PAGE));
    }

    private static function render(int $recordId): string
    {
        if (! current_user_can(self::PURCHASE_RIGHT)) {
            return '';
        }

        // D-1483: the revision's home is its page in Fertigung; where no module claims it, its Logistik page «Datensatz» (D-1666, Design-Crawl 09.12.).
        $home = apply_filters('taxmod_record_home', null, $recordId, (int) self::fields()?->node);
        $back = is_string($home) && $home !== '' ? $home : add_query_arg(['page' => 'taxmod-lager-datensatz', 'taxmod_open_record' => (string) $recordId], admin_url('admin.php'));

        try {
            $specs = self::specs($recordId);
        } catch (\RuntimeException $failure) {
            return self::framed($recordId, $back, '', '', '<div class="notice notice-error inline"><p>' . esc_html($failure->getMessage()) . '</p></div>');
        }

        // Stefan 26.12.2026: a revision is released before it is built or ordered — the module «Entwicklung» answers which are.
        if (! self::released($recordId)) {
            return self::framed($recordId, $back, $specs->name, '<div class="notice notice-warning inline"><p>'
                . esc_html__('This revision is not released yet. Release it in Development before it is ordered again.', 'taxapijlcpcb') . '</p></div>', '');
        }

        $rows = [
            __('Layers', 'taxapijlcpcb')            => $specs->layers === null ? null : (string) $specs->layers,
            __('PCB thickness (mm)', 'taxapijlcpcb') => $specs->thicknessMm,
            __('Solder mask colour', 'taxapijlcpcb') => $specs->solderMaskColour,
            // Stefan 01.01.2027: in the form's word («LeadFree HASL»); empty is lead-free, his usual choice.
            __('Surface finish', 'taxapijlcpcb')     => (string) (array_column(QuoteWords::of($specs, 1), 'value', 'key')['surface'] ?? '') . ($specs->surfaceFinish === null ? ' *' : ''),
            __('Outer copper (oz)', 'taxapijlcpcb')  => $specs->outerCopperOz,
            __('Inner copper (oz)', 'taxapijlcpcb')  => $specs->innerCopperOz,
        ];

        $facts = [];

        foreach ($rows as $label => $value) {
            $facts[] = [esc_html($label), $value === null ? '<span class="description">—</span>' : '<code>' . esc_html($value) . '</code>'];
        }

        // D-1308: the act in the bar beside «Zurück», D-1409: the facts in the shared read-only table.
        return self::framed(
            $recordId,
            $back,
            $specs->name,
            $specs->isEmpty() ? '<div class="notice notice-warning inline"><p>' . esc_html__('This revision holds no manufacturing settings yet. Fill them in the record first.', 'taxapijlcpcb') . '</p></div>' : '',
            Table::plain([], $facts)
                . '<p>' . esc_html__('Upload the Gerber file in the quote form, type in these values, then order and pay at JLCPCB as usual. Nothing is ordered from here.', 'taxapijlcpcb') . '</p>'
                . self::prepared($recordId, $specs),
            ListPage::button(__('Open the JLCPCB quote form', 'taxapijlcpcb'), self::QUOTE_URL, true, attributes: ['target' => '_blank', 'rel' => 'noopener noreferrer'])
        );
    }

    /**
     * 2.0 item 45 (provisional): «Bestellung vorbereiten» — the board as JLC's order API takes it, from the revision and the size and
     * quantity typed here. A preview only: it sends nothing. Price and order follow once JLC's documents of upload and quote are here.
     */
    private static function prepared(int $recordId, BoardSpecs $specs): string
    {
        $width  = isset($_GET['jlc_width']) ? PcbParam::number(sanitize_text_field(wp_unslash((string) $_GET['jlc_width']))) : null; // phpcs:ignore WordPress.Security -- read-only preview
        $length = isset($_GET['jlc_length']) ? PcbParam::number(sanitize_text_field(wp_unslash((string) $_GET['jlc_length']))) : null; // phpcs:ignore WordPress.Security -- read-only preview
        $qty    = isset($_GET['jlc_qty']) ? absint(wp_unslash((string) $_GET['jlc_qty'])) : 5; // phpcs:ignore WordPress.Security -- read-only preview
        // B27 (Stefan 23.12.): serial numbers stay off unless ticked here; prefix and first number as JLC takes them.
        $wanted = isset($_GET['jlc_serial']); // phpcs:ignore WordPress.Security -- read-only preview
        $prefix = isset($_GET['jlc_serial_prefix']) ? sanitize_text_field(wp_unslash((string) $_GET['jlc_serial_prefix'])) : ''; // phpcs:ignore WordPress.Security -- read-only preview
        $first  = isset($_GET['jlc_serial_first']) ? sanitize_text_field(wp_unslash((string) $_GET['jlc_serial_first'])) : '001'; // phpcs:ignore WordPress.Security -- read-only preview
        $serial = $wanted ? new SerialQr($prefix, $first) : null;
        $out    = PcbParam::from($specs, $width, $length, $qty, $serial);
        $form   = 'taxapijlcpcb-prepare';
        $keep   = class_exists(\TaxmodStock\WordPress\Admin\ModulePage::class) ? ['page' => \TaxmodStock\WordPress\Admin\ModulePage::PAGE, 'module' => self::PAGE] : ['page' => self::PAGE];
        $hidden = '';

        foreach ($keep + ['record' => (string) $recordId] as $name => $value) {
            $hidden .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }

        $rows = [];

        foreach ($out['param'] as $key => $value) {
            $rows[] = ['<code>' . esc_html($key) . '</code>', esc_html(is_bool($value) ? ($value ? 'true' : 'false') : (is_array($value) ? (string) wp_json_encode($value) : (string) $value))];
        }

        $missing = $out['missing'] === [] ? '' : '<div class="notice notice-warning inline"><p>' . esc_html(sprintf(/* translators: %s: list of JLC parameter names */ __('Still missing for an order: %s', 'taxapijlcpcb'), implode(', ', $out['missing']))) . '</p></div>';

        return '<h3>' . esc_html__('Prepare an order (preview, sends nothing)', 'taxapijlcpcb') . '</h3>'
            . '<form method="get" id="' . esc_attr($form) . '" action="' . esc_url(admin_url('admin.php')) . '">' . $hidden . '</form>'
            . '<p>' . ListPage::field(\Taxmod\Core\Description\InputKind::Decimal, 'jlc_width', $width === null ? '' : (string) $width, ['form' => $form, 'label' => __('Width (mm)', 'taxapijlcpcb')])
            . ' ' . ListPage::field(\Taxmod\Core\Description\InputKind::Decimal, 'jlc_length', $length === null ? '' : (string) $length, ['form' => $form, 'label' => __('Length (mm)', 'taxapijlcpcb')])
            . ' ' . ListPage::field(\Taxmod\Core\Description\InputKind::Number, 'jlc_qty', (string) $qty, ['form' => $form, 'min' => '1', 'label' => __('Quantity', 'taxapijlcpcb')])
            . ' ' . ListPage::button(__('Show the order', 'taxapijlcpcb'), '', false, '', '', $form) . '</p>'
            . '<p><label>' . ListPage::field(\Taxmod\Core\Description\InputKind::Tick, 'jlc_serial', '1', ['form' => $form, 'checked' => $wanted]) . ' ' . esc_html__('Print a serial number (2D code) on each board', 'taxapijlcpcb') . '</label>'
            . ' ' . ListPage::field(\Taxmod\Core\Description\InputKind::Line, 'jlc_serial_prefix', $prefix, ['form' => $form, 'size' => 19, 'label' => __('Prefix', 'taxapijlcpcb')])
            . ' ' . ListPage::field(\Taxmod\Core\Description\InputKind::Line, 'jlc_serial_first', $first, ['form' => $form, 'size' => 6, 'label' => __('First number', 'taxapijlcpcb')]) . '</p>'
            . self::serialPreview($serial, $qty)
            . $missing . Table::plain([], $rows)
            . '<p class="description">' . esc_html__('Getting a price and ordering over the API follow once JLCPCB\'s documents for the Gerber upload and the quote are here. An order will only ever be placed by your own click with a confirmation.', 'taxapijlcpcb') . '</p>';
    }

    /** B27: the numbers the boards will carry, so they can be written to the pieces at the test (lot «Seriennummer»). */
    private static function serialPreview(?SerialQr $serial, int $quantity): string
    {
        $serials = $serial?->serials($quantity) ?? [];

        if ($serials === []) {
            return '';
        }

        $shown = count($serials) > 3 ? [reset($serials), '…', end($serials)] : $serials;

        /* translators: %s: the serial numbers, e.g. «A-001 … A-005» */
        return '<p class="description">' . esc_html(sprintf(__('Serial numbers: %s', 'taxapijlcpcb'), implode(' ', $shown))) . '</p>';
    }

    /** D-1373, G16, D-1665: the page kind «Satz» — head «Reorder at JLCPCB – board», the way back first in the bar. */
    private static function framed(int $revision, string $back, string $name, string $summary, string $details, string $bar = ''): string
    {
        return Screen::record(__('Reorder at JLCPCB', 'taxapijlcpcb'), [
            'kind'      => __('Reorder at JLCPCB', 'taxapijlcpcb'),
            'name'      => $name,
            'back'      => $back,
            'backLabel' => __('Back to the revision', 'taxapijlcpcb'),
            // Stefan 2026-12-18: the head every record page has — the revision's number, path, fields and board pictures.
            'head'      => ['record' => $revision],
            'summary'   => $summary,
            'bar'       => $bar,
            'details'   => $details,
        ], Plugin::VERSION);
    }

    private static function specs(int $recordId): BoardSpecs
    {
        if (! class_exists(\Taxmod\WordPress\ModelDoor::class)) {
            throw new \RuntimeException(__('The Taxonomy Modeller does not answer — is it active?', 'taxapijlcpcb'));
        }

        $fields = self::fields() ?? throw new \RuntimeException(__('The Taxonomy Modeller does not know where board revisions are kept — update it or set the roles.', 'taxapijlcpcb'));
        $door   = \Taxmod\WordPress\ModelDoor::shared();
        $values = self::read(static fn (): array => $door->records($fields->node))[$recordId] ?? null;

        if ($values === null) {
            throw new \RuntimeException(__('This record is not a board revision.', 'taxapijlcpcb'));
        }

        $labels = [];

        foreach ($fields->choiceNodes as $node) {
            foreach (self::read(static fn (): array => $door->records($node)) as $id => $choice) {
                if (isset($choice[$fields->name][0])) {
                    $labels[$id] = $choice[$fields->name][0];
                }
            }
        }

        // Live-Check 19: thickness, colour and finish are stored as ids of constants and unit values; the modeller words them.
        $relations = [$fields->thickness, $fields->solderMask, $fields->surface, $fields->outerCopper, $fields->innerCopper];
        $words     = [];

        foreach (method_exists($door, 'fieldWords') ? $door->fieldWords([$recordId], $relations) : [] as $relation => $byRecord) {
            if (is_array($byRecord) && isset($byRecord[$recordId])) {
                $words[(int) $relation] = (string) $byRecord[$recordId];
            }
        }

        return BoardSpecs::fromValues($values, $labels, $fields, $words);
    }

    /**
     * Through the modeller's one door (D-1186); a refusal is worded for this page.
     *
     * @param callable(): array<int, array<int, list<string>>> $read
     * @return array<int, array<int, list<string>>>
     */
    private static function read(callable $read): array
    {
        try {
            return $read();
        } catch (\Taxmod\Core\Exception\ModelDoorRefused $refused) {
            throw new \RuntimeException($refused->getMessage());
        }
    }
}
