<?php

use PHPUnit\Framework\TestCase;

require_once STORELINKR_PLUGIN_DIR . 'helpers/class.storelinkr-battery-options-helper.php';

/**
 * Covers the battery choice built from the accu_opties metafield of an e-bike.
 */
class BatteryOptionsTest extends TestCase
{
    private const OPTIONS = '[
        {"barcode":"4054289004295","brand":"Bosch","model":"PowerPack","capacity_wh":500,"included_in_base_price":true,"additional_costs_cents":0},
        {"barcode":"4054289004318","brand":"Bosch","model":"PowerTube","capacity_wh":625,"included_in_base_price":false,"additional_costs_cents":15000},
        {"barcode":"4054289004318","brand":"Bosch","model":"PowerTube","capacity_wh":625,"included_in_base_price":false,"additional_costs_cents":15000},
        {"barcode":null,"brand":"Bosch","model":"PowerTube","capacity_wh":750,"included_in_base_price":false,"additional_costs_cents":30000}
    ]';

    public function testOptionsAreReadFromTheMetafield(): void
    {
        $options = StoreLinkrBatteryOptionsHelper::parseOptions(self::OPTIONS);

        self::assertCount(3, $options);
        self::assertSame([
            'key' => '4054289004295',
            'label' => 'Bosch PowerPack 500 Wh',
            'barcode' => '4054289004295',
            'surcharge' => 0.0,
            'included' => true,
        ], $options[0]);
        self::assertSame(150.0, $options[1]['surcharge']);
        self::assertSame('option-3', $options[2]['key']);
        self::assertNull($options[2]['barcode']);
    }

    public function testTheIncludedBatteryIsTheDefault(): void
    {
        $options = StoreLinkrBatteryOptionsHelper::parseOptions(
            '[{"barcode":"1","additional_costs_cents":5000},{"barcode":"2","included_in_base_price":true}]'
        );

        self::assertSame('2', StoreLinkrBatteryOptionsHelper::defaultOption($options)['key']);
        self::assertNull(StoreLinkrBatteryOptionsHelper::findOption($options, '3'));
    }

    public function testInvalidMetafieldGivesNoOptions(): void
    {
        self::assertSame([], StoreLinkrBatteryOptionsHelper::parseOptions('not json'));
        self::assertSame([], StoreLinkrBatteryOptionsHelper::parseOptions(null));
    }

    public function testBatteryUpgradeBecomesItsOwnOrderLine(): void
    {
        $line = [
            'item_id' => 12,
            'product_id' => 100,
            'ean' => '8712345678906',
            'sku' => 'BIKE-1',
            'name' => 'Sparta c-Grid',
            'quantity' => 1,
            'price' => 252066,
            'price_incl_vat' => 304900,
            'subtotal' => 252066,
            'subtotal_incl_vat' => 304900,
            'item_metadata' => [],
            'product_metadata' => [],
            'product_image' => false,
        ];

        $lines = StoreLinkrBatteryOptionsHelper::splitOrderLine($line, [
            'barcode' => '4054289004318',
            'surcharge' => 150.0,
            'unit_price' => 3049.0,
            'included' => false,
            'label' => 'Bosch PowerTube 625 Wh',
        ]);

        self::assertCount(2, $lines);
        self::assertSame('4054289004318', $lines[1]['ean']);
        self::assertSame('4054289004318', $lines[1]['sku']);
        self::assertSame(15000, $lines[1]['price_incl_vat']);
        self::assertSame(289900, $lines[0]['price_incl_vat']);
        self::assertSame(304900, $lines[0]['subtotal_incl_vat'] + $lines[1]['subtotal_incl_vat']);
        self::assertSame(252066, $lines[0]['price'] + $lines[1]['price']);
    }

    public function testIncludedBatteryStaysOnTheBikeLine(): void
    {
        $line = ['product_id' => 100, 'quantity' => 1, 'price_incl_vat' => 289900];

        self::assertSame([$line], StoreLinkrBatteryOptionsHelper::splitOrderLine($line, [
            'barcode' => '4054289004295',
            'surcharge' => 0.0,
            'unit_price' => 2899.0,
            'included' => true,
        ]));
    }
}
