<?php

use Mockery as M;
use PHPUnit\Framework\TestCase;

/**
 * StoreLinkr reads every stock location post back, trashed ones included, to match its remote ids.
 */
class ListStockLocationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once STORELINKR_PLUGIN_DIR . 'class.storelinkr-rest-api.php';

        update_option(StoreLinkrAdmin::STORELINKR_API_KEY, 'test-key');
        update_option(StoreLinkrAdmin::STORELINKR_API_SECRET, 'test-secret');
        $GLOBALS['mockGetPosts'] = [
            (object)['ID' => '12', 'post_title' => 'Warehouse', 'post_status' => 'publish'],
            (object)['ID' => '15', 'post_title' => 'Old shop', 'post_status' => 'trash'],
        ];
        unset($GLOBALS['getPostsArgs']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['mockGetPosts'], $GLOBALS['getPostsArgs']);
        M::close();
        parent::tearDown();
    }

    public function testEveryStockLocationIsListedWithItsStatus(): void
    {
        $api = new StoreLinkrRestApi('test');

        $response = $api->renderListStockLocations($this->request('test-key', 'test-secret'));

        $this->assertSame([
            'status' => 'success',
            'locations' => [
                ['id' => 12, 'title' => 'Warehouse', 'status' => 'publish'],
                ['id' => 15, 'title' => 'Old shop', 'status' => 'trash'],
            ],
        ], $response);
        $this->assertSame('sl_stock_location', $GLOBALS['getPostsArgs']['post_type']);
        $this->assertSame(['any', 'trash'], $GLOBALS['getPostsArgs']['post_status']);
        $this->assertSame(-1, $GLOBALS['getPostsArgs']['numberposts']);
        $this->assertSame('ID', $GLOBALS['getPostsArgs']['orderby']);
    }

    public function testAWrongSecretReturnsAnErrorInsteadOfAList(): void
    {
        $api = new StoreLinkrRestApi('test');

        $response = $api->renderListStockLocations($this->request('test-key', 'wrong'));

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertArrayNotHasKey('getPostsArgs', $GLOBALS);
    }

    private function request(string $key, string $secret): WP_REST_Request
    {
        $request = M::mock('WP_REST_Request');
        $request->shouldReceive('get_header')->with('x-api-key')->andReturn($key);
        $request->shouldReceive('get_header')->with('x-api-secret')->andReturn($secret);

        return $request;
    }
}
