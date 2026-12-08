<?php

if (!defined('ABSPATH')) {
    // Exit if accessed directly
    exit;
}

/**
 * Reads the battery options StoreLinkr sends as the accu_opties metafield of an e-bike, for example
 * from CycleSoftware. Every option is a battery the bike can be ordered with: one is included in the
 * price, the others cost extra.
 */
class StoreLinkrBatteryOptionsHelper
{

    public const META_KEY = 'storelinkr_accu_opties';

    public const REQUEST_FIELD = 'storelinkr_battery';

    public const CART_ITEM_KEY = 'storelinkr_battery';

    public const ORDER_ITEM_BARCODE = '_storelinkr_battery_barcode';

    public const ORDER_ITEM_SURCHARGE = '_storelinkr_battery_surcharge';

    public const ORDER_ITEM_UNIT_PRICE = '_storelinkr_battery_unit_price';

    public const ORDER_ITEM_INCLUDED = '_storelinkr_battery_included';

    public const ORDER_ITEM_LABEL = '_storelinkr_battery_label';

    /**
     * All battery options of a product or variation, in the order StoreLinkr sent them.
     *
     * @param WC_Product|WC_Product_Variation|null $product
     * @return list<array{key: string, label: string, barcode: ?string, surcharge: float, included: bool}>
     */
    public static function getOptions($product): array
    {
        if (!is_object($product) || !method_exists($product, 'get_meta')) {
            return [];
        }

        return self::parseOptions($product->get_meta(self::META_KEY, true));
    }

    /**
     * Only a product with at least two batteries offers a choice.
     *
     * @param WC_Product|WC_Product_Variation|null $product
     */
    public static function hasChoice($product): bool
    {
        return count(self::getOptions($product)) >= 2;
    }

    /**
     * @param mixed $value the raw JSON of the metafield
     * @return list<array{key: string, label: string, barcode: ?string, surcharge: float, included: bool}>
     */
    public static function parseOptions($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (!is_array($value)) {
            return [];
        }

        $options = [];
        $keys = [];

        foreach (array_values($value) as $position => $battery) {
            if (!is_array($battery)) {
                continue;
            }

            $barcode = self::text($battery['barcode'] ?? null);
            $key = ($barcode !== null) ? $barcode : 'option-' . $position;

            if (isset($keys[$key])) {
                continue;
            }

            $included = ($battery['included_in_base_price'] ?? false) === true;
            $surchargeCents = (is_numeric($battery['additional_costs_cents'] ?? null))
                ? max(0, (int)$battery['additional_costs_cents'])
                : 0;

            $options[] = [
                'key' => $key,
                'label' => self::buildLabel($battery, $position),
                'barcode' => $barcode,
                'surcharge' => ($included === true) ? 0.0 : $surchargeCents / 100.0,
                'included' => $included,
            ];
            $keys[$key] = true;
        }

        return $options;
    }

    /**
     * The battery a shopper gets without choosing: the one included in the price, else the first.
     */
    public static function defaultOption(array $options): ?array
    {
        foreach ($options as $option) {
            if ($option['included'] === true) {
                return $option;
            }
        }

        return $options[0] ?? null;
    }

    public static function findOption(array $options, string $key): ?array
    {
        foreach ($options as $option) {
            if ($option['key'] === $key) {
                return $option;
            }
        }

        return null;
    }

    /**
     * For example "Bosch PowerTube 625 Wh".
     */
    public static function buildLabel(array $battery, int $position = 0): string
    {
        $parts = array_filter([
            self::text($battery['brand'] ?? null),
            self::text($battery['model'] ?? null),
        ]);

        $capacity = $battery['capacity_wh'] ?? null;
        if (is_numeric($capacity) && (float)$capacity > 0) {
            $parts[] = ((float)$capacity + 0) . ' Wh';
        }

        if ($parts === []) {
            $barcode = self::text($battery['barcode'] ?? null);

            return ($barcode !== null) ? $barcode : sprintf('#%d', $position + 1);
        }

        return implode(' ', $parts);
    }

    /**
     * Splits a battery upgrade off its order line, so StoreLinkr receives the battery as its own line
     * with its own barcode, the way a shopper who adds the battery product would order it. The bike
     * keeps the rest of the amounts. Discounts and VAT are shared in proportion to the prices.
     *
     * @param array $line the order line as the StoreLinkr orders endpoint returns it
     * @param array $battery barcode, surcharge, unit_price, included, label and an optional product
     * @return list<array> the bike line, followed by the battery line when it has to be split off
     */
    public static function splitOrderLine(array $line, array $battery): array
    {
        $barcode = self::text($battery['barcode'] ?? null);
        $surcharge = (float)($battery['surcharge'] ?? 0);
        $unitPrice = (float)($battery['unit_price'] ?? 0);

        if (
            $barcode === null
            || ($battery['included'] ?? false) === true
            || $unitPrice <= 0
            || $surcharge > $unitPrice
        ) {
            return [$line];
        }

        $share = $surcharge / $unitPrice;
        $batteryLine = [
            'item_id' => $line['item_id'] ?? null,
            'product_id' => $battery['product_id'] ?? ($line['product_id'] ?? null),
            'ean' => $barcode,
            'sku' => self::text($battery['sku'] ?? null) ?? $barcode,
            'name' => (string)($battery['label'] ?? $barcode),
            'quantity' => $line['quantity'] ?? 1,
            'item_metadata' => [],
            'product_metadata' => [],
            'product_image' => $battery['image'] ?? false,
        ];

        foreach (['price', 'price_incl_vat', 'subtotal', 'subtotal_incl_vat'] as $field) {
            $amount = (int)($line[$field] ?? 0);
            $batteryAmount = (int)round($amount * $share);

            $batteryLine[$field] = $batteryAmount;
            $line[$field] = $amount - $batteryAmount;
        }

        return [$line, $batteryLine];
    }

    private static function text($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string)$value);

        return ($value !== '') ? $value : null;
    }

}
