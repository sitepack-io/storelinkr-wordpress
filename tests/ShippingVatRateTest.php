<?php

use PHPUnit\Framework\TestCase;

/**
 * StoreLinkr gets the VAT rate WooCommerce charged on shipping, so the shipping line is booked with that rate.
 */
class ShippingVatRateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once STORELINKR_PLUGIN_DIR . 'services/class.storelinkr-woocommerce.php';
    }

    public function testTheRateOfTheShippingTaxLineIsUsed(): void
    {
        $this->assertSame(21.0, StoreLinkrWooCommerceService::shippingVatRate(620, 130, [21.0]));
    }

    public function testAForeignRateIsPassedOn(): void
    {
        $this->assertSame(19.0, StoreLinkrWooCommerceService::shippingVatRate(630, 120, ['19.0000']));
    }

    public function testShippingWithoutTaxHasRateZero(): void
    {
        $this->assertSame(0.0, StoreLinkrWooCommerceService::shippingVatRate(750, 0, []));
    }

    public function testNoShippingCostsHasNoRate(): void
    {
        $this->assertNull(StoreLinkrWooCommerceService::shippingVatRate(0, 0, []));
    }

    public function testWithoutRateLinesTheEffectiveRateIsUsed(): void
    {
        $this->assertSame(21.0, StoreLinkrWooCommerceService::shippingVatRate(1000, 210, []));
    }

    public function testMixedRatesGiveTheEffectiveRate(): void
    {
        $this->assertSame(15.0, StoreLinkrWooCommerceService::shippingVatRate(1000, 150, [21.0, 9.0]));
    }
}
