<?php

if (!defined('ABSPATH')) {
    // Exit if accessed directly
    exit;
}

/**
 * Lets the shopper pick the battery of an e-bike on the product page. The options come from the
 * accu_opties metafield StoreLinkr writes on the product or variation. A battery upgrade raises the
 * price of the bike in the cart and lands on the order, where StoreLinkr reads it back as its own
 * order line with the battery barcode.
 *
 * Shops that build their own battery choice can turn this off with the
 * storelinkr_battery_choice_enabled filter.
 */
class StoreLinkrBatteryChoice
{

    public function init(): void
    {
        if ((bool)apply_filters('storelinkr_battery_choice_enabled', true) === false) {
            return;
        }

        add_action('woocommerce_before_add_to_cart_button', [$this, 'renderChoice'], 5);
        add_filter('woocommerce_available_variation', [$this, 'addVariationOptions'], 10, 3);
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validateChoice'], 10, 4);
        add_filter('woocommerce_add_cart_item_data', [$this, 'addCartItemData'], 10, 3);
        add_filter('woocommerce_add_cart_item', [$this, 'applySurcharge'], 20);
        add_filter('woocommerce_get_cart_item_from_session', [$this, 'applySurcharge'], 20);
        add_filter('woocommerce_get_item_data', [$this, 'showInCart'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'addToOrderItem'], 10, 3);
        add_filter('woocommerce_order_item_get_formatted_meta_data', [$this, 'hideOrderItemMeta']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueScripts']);
    }

    public function renderChoice(): void
    {
        global $product;

        if (!$product instanceof WC_Product) {
            return;
        }

        $options = [];
        if (!$product->is_type('variable')) {
            if (!StoreLinkrBatteryOptionsHelper::hasChoice($product)) {
                return;
            }

            $options = $this->selectOptions($product);
        } elseif (!$this->anyVariationHasChoice($product)) {
            return;
        }

        $hidden = ($options === []) ? ' style="display:none"' : '';

        echo '<div class="storelinkr-battery-choice"' . $hidden . '>';
        echo '<label for="storelinkr-battery">' . esc_html__('Battery', 'storelinkr') . '</label>';
        echo '<select name="' . esc_attr(StoreLinkrBatteryOptionsHelper::REQUEST_FIELD) . '" id="storelinkr-battery">';

        foreach ($options as $option) {
            echo '<option value="' . esc_attr($option['key']) . '"' . selected($option['selected'], true, false) . '>';
            echo esc_html($option['text']);
            echo '</option>';
        }

        echo '</select>';
        echo '</div>';
    }

    /**
     * Every variation carries its own batteries, the script fills the select once a variation is chosen.
     */
    public function addVariationOptions(array $data, $product, $variation): array
    {
        $data['storelinkr_batteries'] = (StoreLinkrBatteryOptionsHelper::hasChoice($variation))
            ? $this->selectOptions($variation)
            : [];

        return $data;
    }

    public function validateChoice($passed, $productId, $quantity, $variationId = 0)
    {
        $key = $this->requestedKey();
        if ($key === null) {
            // Added without the product page, for example from a category page: the standard battery.
            return $passed;
        }

        $product = wc_get_product(!empty($variationId) ? $variationId : $productId);
        $options = StoreLinkrBatteryOptionsHelper::getOptions($product);

        if (count($options) >= 2 && StoreLinkrBatteryOptionsHelper::findOption($options, $key) === null) {
            wc_add_notice(__('Please choose a battery for this bike.', 'storelinkr'), 'error');

            return false;
        }

        return $passed;
    }

    public function addCartItemData($cartItemData, $productId, $variationId = 0)
    {
        $product = wc_get_product(!empty($variationId) ? $variationId : $productId);
        $options = StoreLinkrBatteryOptionsHelper::getOptions($product);

        if (count($options) < 2) {
            return $cartItemData;
        }

        $key = $this->requestedKey();
        $option = ($key !== null) ? StoreLinkrBatteryOptionsHelper::findOption($options, $key) : null;
        if ($option === null) {
            $option = StoreLinkrBatteryOptionsHelper::defaultOption($options);
        }

        if ($option !== null) {
            // Part of the cart item data, so the same bike with another battery becomes its own cart line.
            $cartItemData[StoreLinkrBatteryOptionsHelper::CART_ITEM_KEY] = $option;
        }

        return $cartItemData;
    }

    public function applySurcharge($cartItem)
    {
        $battery = $cartItem[StoreLinkrBatteryOptionsHelper::CART_ITEM_KEY] ?? null;
        if (!is_array($battery) || empty($battery['surcharge']) || !isset($cartItem['data'])) {
            return $cartItem;
        }

        $product = $cartItem['data'];
        if (!$product instanceof WC_Product) {
            return $cartItem;
        }

        $product->set_price((float)$product->get_price('edit') + (float)$battery['surcharge']);

        return $cartItem;
    }

    public function showInCart($itemData, $cartItem)
    {
        $battery = $cartItem[StoreLinkrBatteryOptionsHelper::CART_ITEM_KEY] ?? null;
        if (!is_array($battery)) {
            return $itemData;
        }

        $itemData[] = [
            'key' => __('Battery', 'storelinkr'),
            'value' => esc_html($this->optionText($battery)),
        ];

        return $itemData;
    }

    public function addToOrderItem($item, $cartItemKey, $values): void
    {
        $battery = $values[StoreLinkrBatteryOptionsHelper::CART_ITEM_KEY] ?? null;
        if (!is_array($battery) || !$item instanceof WC_Order_Item_Product) {
            return;
        }

        $item->add_meta_data(__('Battery', 'storelinkr'), $this->optionText($battery), true);
        $item->add_meta_data(StoreLinkrBatteryOptionsHelper::ORDER_ITEM_LABEL, (string)($battery['label'] ?? ''), true);
        $item->add_meta_data(StoreLinkrBatteryOptionsHelper::ORDER_ITEM_BARCODE, (string)($battery['barcode'] ?? ''), true);
        $item->add_meta_data(StoreLinkrBatteryOptionsHelper::ORDER_ITEM_SURCHARGE, (string)($battery['surcharge'] ?? 0), true);
        $item->add_meta_data(StoreLinkrBatteryOptionsHelper::ORDER_ITEM_INCLUDED, !empty($battery['included']) ? '1' : '0', true);

        if (isset($values['data']) && $values['data'] instanceof WC_Product) {
            $item->add_meta_data(
                StoreLinkrBatteryOptionsHelper::ORDER_ITEM_UNIT_PRICE,
                (string)$values['data']->get_price('edit'),
                true
            );
        }
    }

    /**
     * The barcode and amounts are for StoreLinkr, the shopper and the shop only see the chosen battery.
     */
    public function hideOrderItemMeta($formattedMeta)
    {
        $hidden = [
            StoreLinkrBatteryOptionsHelper::ORDER_ITEM_BARCODE,
            StoreLinkrBatteryOptionsHelper::ORDER_ITEM_SURCHARGE,
            StoreLinkrBatteryOptionsHelper::ORDER_ITEM_UNIT_PRICE,
            StoreLinkrBatteryOptionsHelper::ORDER_ITEM_INCLUDED,
            StoreLinkrBatteryOptionsHelper::ORDER_ITEM_LABEL,
        ];

        foreach ($formattedMeta as $id => $meta) {
            if (isset($meta->key) && in_array($meta->key, $hidden, true)) {
                unset($formattedMeta[$id]);
            }
        }

        return $formattedMeta;
    }

    public function enqueueScripts(): void
    {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }

        wp_enqueue_script(
            'storelinkr-battery-choice',
            plugins_url('/assets/storelinkr_battery_choice.js', STORELINKR_PLUGIN_FILE),
            ['jquery'],
            STORELINKR_VERSION,
            true
        );
    }

    /**
     * @param WC_Product|WC_Product_Variation $product
     * @return list<array{key: string, text: string, selected: bool}>
     */
    private function selectOptions($product): array
    {
        $options = StoreLinkrBatteryOptionsHelper::getOptions($product);
        $default = StoreLinkrBatteryOptionsHelper::defaultOption($options);

        return array_map(fn (array $option): array => [
            'key' => $option['key'],
            'text' => $this->optionText($option),
            'selected' => $default !== null && $option['key'] === $default['key'],
        ], $options);
    }

    private function optionText(array $option): string
    {
        if (!empty($option['surcharge'])) {
            $price = html_entity_decode(wp_strip_all_tags(wc_price((float)$option['surcharge'])));

            /* translators: 1: battery name, 2: extra price */
            return sprintf(__('%1$s (+ %2$s)', 'storelinkr'), $option['label'], $price);
        }

        if (!empty($option['included'])) {
            /* translators: %s: battery name */
            return sprintf(__('%s (included)', 'storelinkr'), $option['label']);
        }

        return (string)$option['label'];
    }

    private function anyVariationHasChoice(WC_Product $product): bool
    {
        foreach ($product->get_children() as $variationId) {
            if (StoreLinkrBatteryOptionsHelper::hasChoice(wc_get_product($variationId))) {
                return true;
            }
        }

        return false;
    }

    private function requestedKey(): ?string
    {
        // Add to cart forms carry their own WooCommerce nonce handling, like the core quantity field.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
        $value = $_REQUEST[StoreLinkrBatteryOptionsHelper::REQUEST_FIELD] ?? null;

        if (!is_string($value)) {
            return null;
        }

        $value = sanitize_text_field(wp_unslash($value));

        return ($value !== '') ? $value : null;
    }

}
