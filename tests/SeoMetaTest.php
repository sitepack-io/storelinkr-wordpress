<?php

use Mockery as M;
use PHPUnit\Framework\TestCase;

require_once STORELINKR_PLUGIN_DIR . 'helpers/class.storelinkr-seo-helper.php';
require_once STORELINKR_PLUGIN_DIR . 'mappers/class.storelinkr-woocommerce-mapper.php';

/**
 * StoreLinkr sends the SEO data of a product, which is stored in the meta of Yoast SEO, Rank Math
 * and SEOPress.
 */
class SeoMetaTest extends TestCase
{
    private const FULL_SEO = [
        'title' => 'Bosch brake pads front | Example shop',
        'description' => 'Bosch brake pads for the front axle, shipped today.',
        'focus_keyword' => 'bosch brake pads',
        'canonical_url' => 'https://example.com/brake-pads',
        'noindex' => true,
    ];

    protected function tearDown(): void
    {
        M::close();
        parent::tearDown();
    }

    public function testExistingSeoMetaIsUntouchedWithoutTheSeoKey(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();
        $product->update_meta_data('_yoast_wpseo_title', 'Written by the merchant');
        $product->update_meta_data('rank_math_robots', ['nofollow']);
        $product->update_meta_data('_seopress_robots_index', 'yes');

        StoreLinkrWooCommerceMapper::convertRequestToProduct($product, [
            'name' => 'Brake pads',
            'salesPrice' => 4995,
        ]);

        self::assertSame('Written by the merchant', $product->get_meta('_yoast_wpseo_title', true));
        self::assertSame(['nofollow'], $product->get_meta('rank_math_robots', true));
        self::assertSame('yes', $product->get_meta('_seopress_robots_index', true));
    }

    public function testValuesAreWrittenForAllThreeSeoPlugins(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();

        StoreLinkrWooCommerceMapper::convertRequestToProduct($product, [
            'name' => 'Brake pads',
            'salesPrice' => 4995,
            'seo' => self::FULL_SEO,
        ]);

        self::assertSame([
            '_yoast_wpseo_title' => 'Bosch brake pads front | Example shop',
            'rank_math_title' => 'Bosch brake pads front | Example shop',
            '_seopress_titles_title' => 'Bosch brake pads front | Example shop',
            '_yoast_wpseo_metadesc' => 'Bosch brake pads for the front axle, shipped today.',
            'rank_math_description' => 'Bosch brake pads for the front axle, shipped today.',
            '_seopress_titles_desc' => 'Bosch brake pads for the front axle, shipped today.',
            '_yoast_wpseo_focuskw' => 'bosch brake pads',
            'rank_math_focus_keyword' => 'bosch brake pads',
            '_seopress_analysis_target_kw' => 'bosch brake pads',
            '_yoast_wpseo_canonical' => 'https://example.com/brake-pads',
            'rank_math_canonical_url' => 'https://example.com/brake-pads',
            '_seopress_robots_canonical' => 'https://example.com/brake-pads',
            '_yoast_wpseo_meta-robots-noindex' => '1',
            '_seopress_robots_index' => 'yes',
            'rank_math_robots' => ['noindex'],
        ], $this->seoMeta($product));
    }

    public function testEmptyAndNullValuesDeleteTheMeta(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();
        StoreLinkrSeoHelper::applyToProduct($product, self::FULL_SEO);

        StoreLinkrSeoHelper::applyToProduct($product, [
            'title' => 'New title',
            'description' => '',
            'focus_keyword' => null,
            'canonical_url' => '   ',
            'noindex' => false,
        ]);

        self::assertSame([
            '_yoast_wpseo_title' => 'New title',
            'rank_math_title' => 'New title',
            '_seopress_titles_title' => 'New title',
        ], $this->seoMeta($product));
    }

    public function testAMissingFieldInsideTheSeoKeyDeletesTheMeta(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();
        StoreLinkrSeoHelper::applyToProduct($product, self::FULL_SEO);

        StoreLinkrSeoHelper::applyToProduct($product, ['title' => 'Only a title']);

        self::assertSame([
            '_yoast_wpseo_title' => 'Only a title',
            'rank_math_title' => 'Only a title',
            '_seopress_titles_title' => 'Only a title',
        ], $this->seoMeta($product));
    }

    public function testValuesAreSanitized(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();

        StoreLinkrSeoHelper::applyToProduct($product, [
            'title' => '  Brake pads  ',
            'canonical_url' => 'javascript:alert(1)',
        ]);

        self::assertSame('Brake pads', $product->get_meta('_yoast_wpseo_title', true));
        self::assertNull($product->get_meta('_yoast_wpseo_canonical', true));
        self::assertNull($product->get_meta('rank_math_canonical_url', true));
    }

    public function testNoindexKeepsTheOtherRankMathRobotsValues(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();
        $product->update_meta_data('rank_math_robots', ['index', 'nofollow', 'noarchive']);

        StoreLinkrSeoHelper::applyToProduct($product, ['noindex' => true]);

        self::assertSame(['nofollow', 'noarchive', 'noindex'], $product->get_meta('rank_math_robots', true));
        self::assertSame('1', $product->get_meta('_yoast_wpseo_meta-robots-noindex', true));
        self::assertSame('yes', $product->get_meta('_seopress_robots_index', true));

        StoreLinkrSeoHelper::applyToProduct($product, ['noindex' => true]);
        self::assertSame(['nofollow', 'noarchive', 'noindex'], $product->get_meta('rank_math_robots', true));

        StoreLinkrSeoHelper::applyToProduct($product, ['noindex' => false]);

        self::assertSame(['nofollow', 'noarchive'], $product->get_meta('rank_math_robots', true));
        self::assertNull($product->get_meta('_yoast_wpseo_meta-robots-noindex', true));
        self::assertNull($product->get_meta('_seopress_robots_index', true));
    }

    public function testTheRankMathRobotsKeyIsDeletedWhenNothingIsLeft(): void
    {
        $product = new StoreLinkrSeoTestSimpleProduct();
        $product->update_meta_data('rank_math_robots', ['noindex']);

        StoreLinkrSeoHelper::applyToProduct($product, ['noindex' => false]);

        self::assertNull($product->get_meta('rank_math_robots', true));
    }

    public function testTheVariableProductOfAVariantGetsTheSeoData(): void
    {
        $parent = new StoreLinkrSeoTestVariableProduct();

        StoreLinkrWooCommerceMapper::convertRequestToProduct($parent, [
            'name' => 'Brake pads',
            'seo' => self::FULL_SEO,
        ]);

        self::assertSame('Bosch brake pads front | Example shop', $parent->get_meta('_yoast_wpseo_title', true));
        self::assertSame(['noindex'], $parent->get_meta('rank_math_robots', true));
    }

    public function testAVariationNeverGetsSeoData(): void
    {
        $variation = new StoreLinkrSeoTestVariation();

        StoreLinkrWooCommerceMapper::convertRequestToProduct($variation, [
            'name' => 'Brake pads front',
            'salesPrice' => 4995,
            'options' => ['Axle' => 'Front'],
            'seo' => self::FULL_SEO,
        ]);

        self::assertSame([], $this->seoMeta($variation));
    }

    public function testTheVariantRequestPassesTheTopLevelSeoKeyToTheParent(): void
    {
        require_once STORELINKR_PLUGIN_DIR . 'class.storelinkr-rest-api.php';

        $params = [
            'name' => 'Brake pads',
            'variant' => ['name' => 'Brake pads'],
            'seo' => self::FULL_SEO,
        ];
        $request = M::mock('WP_REST_Request');
        $request->shouldReceive('get_param')->andReturnUsing(fn($key) => $params[$key] ?? null);

        $method = new ReflectionMethod(StoreLinkrRestApi::class, 'convertRequestToArray');
        $data = $method->invoke(new StoreLinkrRestApi('test'), $request, 'variant');

        self::assertSame(self::FULL_SEO, $data['seo']);
    }

    private function seoMeta(object $product): array
    {
        $keys = array_merge(...array_values(StoreLinkrSeoHelper::TEXT_META_KEYS));
        $keys[] = StoreLinkrSeoHelper::YOAST_NOINDEX_META_KEY;
        $keys[] = StoreLinkrSeoHelper::SEOPRESS_NOINDEX_META_KEY;
        $keys[] = StoreLinkrSeoHelper::RANK_MATH_ROBOTS_META_KEY;

        return array_intersect_key($product->allMeta(), array_flip($keys));
    }
}

/**
 * In memory meta for the product stubs of the bootstrap.
 */
trait StoreLinkrSeoTestMetaStore
{
    private array $meta = [];

    public function update_meta_data($key, $value, $meta_id = 0)
    {
        $this->meta[$key] = $value;
    }

    public function delete_meta_data($key)
    {
        unset($this->meta[$key]);
    }

    public function get_meta($key, $single = false)
    {
        return $this->meta[$key] ?? null;
    }

    public function allMeta(): array
    {
        return $this->meta;
    }

    public function __call($name, $arguments)
    {
        return null;
    }
}

class StoreLinkrSeoTestSimpleProduct extends WC_Product_Simple
{
    use StoreLinkrSeoTestMetaStore;
}

class StoreLinkrSeoTestVariableProduct extends WC_Product_Variable
{
    use StoreLinkrSeoTestMetaStore;
}

class StoreLinkrSeoTestVariation extends WC_Product_Variation
{
    use StoreLinkrSeoTestMetaStore;
}
