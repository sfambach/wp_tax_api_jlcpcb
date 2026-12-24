<?php declare(strict_types=1);

namespace TaxApiJlcpcb\Core\Order;

use TaxApiJlcpcb\Core\Api\JlcApiException;
use TaxApiJlcpcb\Core\Api\JlcClient;

/**
 * PCB orders over JLC's Open API (2.0 item 45, provisional): the payload of «Create an order», a quote, and the order itself —
 * the order only with an {@see OrderConsent} for exactly that payload. The paths of upload and quote are not in the documents we
 * have (only «Create an order», the order queries and the batch list, /mnt/project-files/jlcpcb-api/); until they are, those two
 * are refused with a plain error instead of guessed.
 *
 * ```mermaid
 * flowchart LR
 *   D["draft(fileKey, pcbParam, Adresse)"] --> V["Vorschau"] --> K["Klick + Rückfrage → OrderConsent"] --> C["POST pcb/create"]
 * ```
 */
final class PcbOrdering
{
    public const CREATE_PATH = '/overseas/openapi/pcb/create';

    /**
     * @param string $quotePath  the quote's path once known from JLC's documents; '' refuses quotes
     * @param string $uploadPath the Gerber upload's path once known; '' refuses uploads
     */
    public function __construct(
        private readonly JlcClient $client,
        private readonly string $quotePath = '',
        private readonly string $uploadPath = '',
    ) {
    }

    /**
     * The body of «Create an order» for PCB only (orderType 1), billing = shipping address.
     *
     * @param array<string, mixed>  $pcbParam {@see PcbParam::from()}
     * @param array<string, string> $address  firstName, lastName, streetAddress, addressLine2, city, country, province, postalCode, cellOrMobileNumber
     * @return array<string, mixed>
     */
    public static function draft(string $fileKey, array $pcbParam, array $address, string $shippingMethod, string $taxNumber, string $batch = ''): array
    {
        $keys = ['firstName', 'lastName', 'companyName', 'streetAddress', 'addressLine2', 'city', 'country', 'province', 'postalCode', 'cellOrMobileNumber'];

        return ['fileKey' => $fileKey, 'orderType' => 1, 'pcbParam' => $pcbParam, 'shippingMethod' => $shippingMethod,
            'billingAddressFlag' => false, 'shippingAddress' => array_intersect_key($address, array_flip($keys)),
            'taxOrVATNumber' => $taxNumber] + ($batch !== '' ? ['batchNum' => $batch] : []);
    }

    /**
     * What the draft still lacks before it can be sent — never sent with a gap.
     *
     * @param array<string, mixed> $draft
     * @return list<string>
     */
    public static function gaps(array $draft): array
    {
        $gaps = [];

        foreach (['fileKey', 'shippingMethod', 'taxOrVATNumber'] as $key) {
            if (trim((string) ($draft[$key] ?? '')) === '') {
                $gaps[] = $key;
            }
        }

        foreach (['firstName', 'lastName', 'streetAddress', 'city', 'country', 'postalCode', 'cellOrMobileNumber'] as $key) {
            if (trim((string) ($draft['shippingAddress'][$key] ?? '')) === '') {
                $gaps[] = 'shippingAddress.' . $key;
            }
        }

        foreach (['layer', 'width', 'length', 'qty', 'thickness'] as $key) {
            if ((float) ($draft['pcbParam'][$key] ?? 0) <= 0) {
                $gaps[] = 'pcbParam.' . $key;
            }
        }

        return $gaps;
    }

    /**
     * Places the order. Refused without a consent for exactly this draft, and with any gap.
     *
     * @param array<string, mixed> $draft
     * @return array{orderId: string, batchNum: string, orderDate: string}
     */
    public function create(array $draft, ?OrderConsent $consent): array
    {
        if ($consent === null || ! $consent->covers($draft)) {
            throw new JlcApiException('Not ordered: this order has no confirmation of its own.');
        }

        if (($gaps = self::gaps($draft)) !== []) {
            throw new JlcApiException('Not ordered, missing: ' . implode(', ', $gaps));
        }

        $data = $this->client->post(self::CREATE_PATH, $draft);

        return ['orderId' => (string) ($data['orderId'] ?? ''), 'batchNum' => (string) ($data['batchNum'] ?? ''), 'orderDate' => (string) ($data['orderDate'] ?? '')];
    }

    /**
     * A price for the board; the answer as JLC gives it.
     *
     * @param array<string, mixed> $pcbParam
     */
    public function quote(string $fileKey, array $pcbParam): mixed
    {
        if ($this->quotePath === '') {
            throw new JlcApiException('The quote is not set up yet: its path is not in the JLC documents we have.');
        }

        return $this->client->post($this->quotePath, ['fileKey' => $fileKey, 'orderType' => 1, 'pcbParam' => $pcbParam]);
    }

    public function canQuote(): bool
    {
        return $this->quotePath !== '';
    }

    public function canUpload(): bool
    {
        return $this->uploadPath !== '';
    }
}
