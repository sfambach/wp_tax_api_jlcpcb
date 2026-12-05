<?php declare(strict_types=1);

namespace TaxApiJlcpcb\WordPress;

use TaxApiJlcpcb\Core\Api\JlcApiException;
use TaxApiJlcpcb\Core\Orders\OrderDetailQuery;
use TaxApiJlcpcb\Core\Orders\OrderDetails;
use TaxApiJlcpcb\Core\Orders\OrderItem;

/**
 * Stefan 05.12.2026 «Preise alle nachtragen»: the amounts of JLCPCB orders over MCP, read only — the same detail call as
 * the tab's «Details» probe, for several order numbers at once. It writes nothing; prices go into the model as a
 * data package through the usual write path. The address is never read out.
 */
final class OrderDetailsAbility
{
    public const NAME = 'taxmod-jlcpcb/order-details';
    public const MAX  = 40;

    public function register(): void
    {
        if (! function_exists('wp_register_ability')) {
            return;
        }

        wp_register_ability(self::NAME, [
            'label'               => __('JLCPCB order details', 'taxapijlcpcb'),
            'description'         => __('Reads the amounts of JLCPCB orders (W… numbers, up to 40) from the JLC API, as the «Details» probe of the JLCPCB tab does: per board order the file, count, fee and status; shipping, customs, total and every money or count field JLC sends, in USD. Writes nothing; the address is never read out. An order the API does not know answers its error.', 'taxapijlcpcb'),
            'category'            => 'taxmod',
            'input_schema'        => [
                'type'                 => 'object',
                'properties'           => [
                    'batches' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^W\d{14,16}$'], 'minItems' => 1, 'maxItems' => self::MAX],
                ],
                'required'             => ['batches'],
                'additionalProperties' => false,
            ],
            'execute_callback'    => fn (mixed $input = null): mixed => $this->run(is_array($input) ? $input : []),
            // The same right as the tab and its probe (D-1585).
            'permission_callback' => static fn (): bool => current_user_can(Plugin::CAPABILITY),
            'meta'                => ['public' => true, 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|\WP_Error
     */
    public function run(array $input): array|\WP_Error
    {
        $client = JlcpcbSource::client();

        if ($client === null) {
            return new \WP_Error('taxapijlcpcb_no_keys', __('The JLCPCB keys are missing.', 'taxapijlcpcb'));
        }

        $query  = new OrderDetailQuery($client);
        $orders = [];

        foreach (array_slice(array_unique(array_map('strval', (array) ($input['batches'] ?? []))), 0, self::MAX) as $batch) {
            $batch = trim($batch);

            if (preg_match('/^W\d{14,16}$/', $batch) !== 1) {
                $orders[$batch] = ['error' => __('Not a JLCPCB order number.', 'taxapijlcpcb')];
                continue;
            }

            try {
                $orders[$batch] = self::answer($query->batch($batch));
            } catch (JlcApiException $failure) {
                $orders[$batch] = ['error' => $failure->getMessage()];
            }
        }

        return ['currency' => 'USD', 'orders' => $orders];
    }

    /** @return array<string, mixed> */
    public static function answer(OrderDetails $details): array
    {
        return [
            'date'     => $details->orderDate(wp_timezone()),
            'items'    => array_map(static fn (OrderItem $item): array => [
                'file' => $item->gerberName, 'count' => $item->count, 'fee' => $item->fee, 'status' => $item->status, 'code' => $item->orderCode,
            ], $details->items),
            'carriage' => $details->shippingCost,
            'customs'  => $details->customsDuty,
            'stencils' => $details->stencilOrders,
            'total'    => $details->total(),
            'money'    => array_filter($details->probeFields, static fn (string $path): bool => preg_match('/money|fee|price|amount|cost|tariff|tax|discount|coupon|count|num/i', $path) === 1, ARRAY_FILTER_USE_KEY),
        ];
    }
}
