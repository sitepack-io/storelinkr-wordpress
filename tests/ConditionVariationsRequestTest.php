<?php

use Mockery as M;
use PHPUnit\Framework\TestCase;

/**
 * StoreLinkr sends "conditions" for an EAN in stock in more than one condition. The parent then keeps no SKU,
 * stock or condition of its own: those belong to the variations.
 */
class ConditionVariationsRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once STORELINKR_PLUGIN_DIR . 'class.storelinkr-rest-api.php';
    }

    protected function tearDown(): void
    {
        M::close();
        parent::tearDown();
    }

    public function testConditionsAreOnlyReadWithVariations(): void
    {
        $this->assertNull($this->conditions(null));
        $this->assertNull($this->conditions(['attribute' => 'Conditie', 'variations' => []]));

        $conditions = ['attribute' => 'Conditie', 'variations' => [['uuid' => 'a', 'condition' => 'as new']]];
        $this->assertSame($conditions, $this->conditions($conditions));
    }

    public function testTheParentOfAConditionProductKeepsNoSkuStockOrCondition(): void
    {
        $data = [
            'sku' => 'B07',
            'ean' => '9789083042626',
            'condition' => 'new',
            'conditionDescription' => '',
            'stockLocations' => [],
            'updateStock' => true,
            'name' => 'Book',
        ];

        $parent = $this->invoke('withoutConditionFields', $data, ['variations' => [['uuid' => 'a']]]);

        $this->assertSame(['ean' => '9789083042626', 'updateStock' => false, 'name' => 'Book'], $parent);
        $this->assertSame($data, $this->invoke('withoutConditionFields', $data, null));
    }

    public function testTheParentGetsTheStockOfAllConditionsPerLocation(): void
    {
        $total = ['locations' => [['uuid' => 'loc-1', 'name' => 'Warehouse', 'quantity' => 4]]];

        $parent = $this->invoke(
            'withoutConditionFields',
            ['sku' => 'B07', 'stockLocations' => ['locations' => [['uuid' => 'loc-1', 'quantity' => 3]]]],
            ['variations' => [['uuid' => 'a']], 'stockLocations' => $total]
        );

        $this->assertSame($total, $parent['stockLocations']);
        $this->assertArrayNotHasKey('sku', $parent);
    }

    private function conditions(?array $conditions): ?array
    {
        $request = M::mock('WP_REST_Request');
        $request->shouldReceive('get_param')->with('conditions')->andReturn($conditions);

        return $this->invoke('conditionsFromRequest', $request);
    }

    private function invoke(string $method, ...$arguments)
    {
        $reflection = new ReflectionMethod(StoreLinkrRestApi::class, $method);

        return $reflection->invoke(new StoreLinkrRestApi('test'), ...$arguments);
    }
}
