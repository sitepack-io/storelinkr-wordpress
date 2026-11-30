<?php

use PHPUnit\Framework\TestCase;

/**
 * The invoice gets the buyer's name when StoreLinkr sends one apart from the recipient.
 */
class BillingNameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once STORELINKR_PLUGIN_DIR . 'services/class.storelinkr-woocommerce.php';
    }

    public function testTheBillingNameIsUsedWhenSent(): void
    {
        $this->assertSame(['Sam', 'Payer'], StoreLinkrWooCommerceService::billingName([
            'first_name' => 'Alex',
            'last_name' => 'Recipient',
            'billing_first_name' => 'Sam',
            'billing_last_name' => 'Payer',
        ]));
    }

    public function testWithoutBillingNameTheRecipientIsUsed(): void
    {
        $this->assertSame(['Alex', 'Recipient'], StoreLinkrWooCommerceService::billingName([
            'first_name' => 'Alex',
            'last_name' => 'Recipient',
        ]));
    }

    public function testEmptyBillingFieldsFallBackToTheRecipient(): void
    {
        $this->assertSame(['Alex', 'Recipient'], StoreLinkrWooCommerceService::billingName([
            'first_name' => 'Alex',
            'last_name' => 'Recipient',
            'billing_first_name' => '',
            'billing_last_name' => null,
        ]));
    }

    public function testOnlyABillingLastNameKeepsTheBillingName(): void
    {
        $this->assertSame(['', 'Payer'], StoreLinkrWooCommerceService::billingName([
            'first_name' => 'Alex',
            'last_name' => 'Recipient',
            'billing_last_name' => 'Payer',
        ]));
    }

    public function testNoNameAtAllGivesEmptyStrings(): void
    {
        $this->assertSame(['', ''], StoreLinkrWooCommerceService::billingName([]));
    }
}
