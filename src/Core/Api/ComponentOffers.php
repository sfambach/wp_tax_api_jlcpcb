<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Api;

/**
 * LCSC offers from JLCPCB's parts data: JLC and LCSC are one group and share the part codes (C25804 …), so the component
 * detail of the Open API (the call the connection test already makes) brings stock and price breaks of a C-number. Read
 * into the offers of the purchasing page of Taxmod Stock (filter `taxmod_supplier_offers`, D-1027 E6).
 *
 * Only a C-number is looked up — the Open API has no keyword search. The field names of the answer are not documented
 * where we can read them; the reader takes the usual spellings and leaves the price empty when it finds none (2026-12-05,
 * first live answer still to be seen). JLC answers in US dollars.
 *
 * ```mermaid
 * flowchart LR
 *   Q["C-Nummer"] --> D["POST component/getComponentDetailByCode"] --> O["Angebot LCSC: Preis für Menge, Lager"]
 * ```
 */
final class ComponentOffers
{
    public const MERCHANT = 'LCSC';
    public const PATH     = ConnectionTest::DETAIL_PATH;

    private const LISTS  = ['componentPrices', 'prices', 'priceList', 'componentPriceList', 'jlcPrices', 'priceLadder'];
    private const FROM   = ['startNumber', 'qFrom', 'from', 'startQty', 'minQty', 'quantity', 'ladder'];
    private const PRICE  = ['productPrice', 'price', 'unitPrice', 'usdPrice', 'productPriceUsd'];
    private const STOCK  = ['stockCount', 'stock', 'stockNumber', 'inventory', 'canPresaleNumber'];
    private const MAKER  = ['componentBrandEn', 'brandNameEn', 'brandName', 'componentBrand', 'manufacturer'];
    private const NUMBER = ['componentModelEn', 'componentModel', 'model', 'mpn'];
    private const TEXT   = ['describe', 'description', 'componentName', 'componentNameEn'];

    /** The C-number in a query — alone or among words (`C25804`, `10k 0603 C25804`); null when there is none. */
    public static function code(string $query): ?string
    {
        return preg_match('/(?<![A-Za-z0-9])([Cc]\d{2,9})(?![A-Za-z0-9])/', trim($query), $m) === 1 ? strtoupper($m[1]) : null;
    }

    /** @return array<string, list<string>> */
    public static function payload(string $code): array
    {
        return ['componentCodes' => [$code]];
    }

    /**
     * @param mixed $data the `data` member of the answer
     * @return list<array{merchant: string, number: string, maker: string, maker_number: string, description: string, stock: int, price: string|null, currency: string, min: int, mult: int, url: string}>
     */
    public static function offers(mixed $data, int $quantity): array
    {
        if (is_array($data) && isset($data['componentDetailResponseVOList']) && is_array($data['componentDetailResponseVOList'])) {
            $data = $data['componentDetailResponseVOList'];
        }

        $out = [];

        foreach (is_array($data) ? (array_is_list($data) ? $data : [$data]) : [] as $part) {
            $code = is_array($part) ? strtoupper(self::first($part, ['componentCode', 'lcscPart', 'code'])) : '';

            if ($code === '') {
                continue;
            }

            $breaks = self::breaks($part);
            $out[]  = [
                'merchant'     => self::MERCHANT,
                'number'       => $code,
                'maker'        => self::first($part, self::MAKER),
                'maker_number' => self::first($part, self::NUMBER),
                'description'  => self::first($part, self::TEXT),
                'stock'        => (int) self::first($part, self::STOCK),
                'price'        => self::pick($breaks, $quantity),
                'currency'     => $breaks === [] ? '' : 'USD',
                'min'          => max(1, (int) (self::first($part, ['minPurchaseNum', 'minBuyNumber', 'minOrderQty']) ?: 1)),
                'mult'         => 1,
                'url'          => 'https://www.lcsc.com/product-detail/' . $code . '.html',
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $part
     * @return list<array{0: int, 1: string}>
     */
    private static function breaks(array $part): array
    {
        foreach (self::LISTS as $list) {
            $breaks = [];

            foreach (is_array($part[$list] ?? null) ? $part[$list] : [] as $row) {
                $price = is_array($row) ? self::first($row, self::PRICE) : '';

                if (is_numeric($price)) {
                    $breaks[] = [max(1, (int) self::first($row, self::FROM)), $price];
                }
            }

            if ($breaks !== []) {
                return $breaks;
            }
        }

        return [];
    }

    /** @param list<array{0: int, 1: string}> $breaks */
    private static function pick(array $breaks, int $quantity): ?string
    {
        $reached = null;
        $lowest  = null;

        foreach ($breaks as $break) {
            if ($break[0] <= $quantity && ($reached === null || $break[0] >= $reached[0])) {
                $reached = $break;
            }

            if ($lowest === null || $break[0] < $lowest[0]) {
                $lowest = $break;
            }
        }

        $chosen = $reached ?? $lowest;

        return $chosen === null ? null : rtrim(rtrim(number_format((float) $chosen[1], 6, '.', ''), '0'), '.');
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $keys
     */
    private static function first(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if ((is_string($row[$key] ?? null) || is_int($row[$key] ?? null) || is_float($row[$key] ?? null)) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '';
    }
}
