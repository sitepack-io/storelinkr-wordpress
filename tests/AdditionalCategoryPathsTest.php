<?php

use Mockery as M;
use PHPUnit\Framework\TestCase;

require_once STORELINKR_PLUGIN_DIR . 'services/class.storelinkr-woocommerce.php';
require_once STORELINKR_PLUGIN_DIR . 'class.storelinkr-rest-api.php';

if (!class_exists('WP_Term')) {
    class WP_Term
    {
        public int $term_id = 0;
        public int $parent = 0;
    }
}

/**
 * A product that StoreLinkr places in more than one category tree is added to the main path and to every
 * extra tree; each tree is found or created by its names, under its own parent.
 */
class AdditionalCategoryPathsTest extends TestCase
{
    public function testWithoutExtraTreesOnlyTheMainPathIsUsed(): void
    {
        $service = new AdditionalCategoryPathsTestService();

        $ids = $service->resolveCategoryIds([
            'category_path' => ['main' => 'Stromer', 'sub' => 'Accessories', 'subSub' => 'ST3'],
        ]);

        $this->assertSame([1, 2, 3], $ids);
    }

    public function testEveryExtraTreeIsAddedWithItsParents(): void
    {
        $service = new AdditionalCategoryPathsTestService();

        $ids = $service->resolveCategoryIds([
            'category_path' => ['main' => 'Stromer', 'sub' => 'Accessories', 'subSub' => 'ST3'],
            'additional_category_paths' => [
                ['main' => 'Stromer', 'sub' => 'Accessories', 'subSub' => 'ST5'],
                ['main' => 'Parts', 'sub' => null, 'subSub' => null, 'subSubSub' => null, 'subSubSubSub' => null],
            ],
        ]);

        // Stromer and Accessories are shared and appear once; ST5 sits under the same Accessories
        $this->assertSame([1, 2, 3, 4, 5], $ids);
        $this->assertSame(['Stromer@0', 'Accessories@1', 'ST3@2', 'ST5@2', 'Parts@0'], array_keys($service->terms));
    }

    public function testInvalidExtraTreesAreSkipped(): void
    {
        $service = new AdditionalCategoryPathsTestService();

        $ids = $service->resolveCategoryIds([
            'category_path' => ['main' => 'Stromer'],
            'additional_category_paths' => [
                ['main' => '', 'sub' => 'Orphan'],
                'Parts',
                null,
            ],
        ]);

        $this->assertSame([1], $ids);
    }

    public function testExtraTreesAreAddedToACategoryId(): void
    {
        $service = new AdditionalCategoryPathsTestService();
        $service->existing = [40 => 30, 30 => 0];

        $ids = $service->resolveCategoryIds([
            'categoryId' => 40,
            'additional_category_paths' => [['main' => 'Parts']],
        ]);

        $this->assertSame([40, 30, 1], $ids);
    }

    public function testAnOlderStoreLinkrWithoutTheFieldKeepsTheMainPath(): void
    {
        $service = new AdditionalCategoryPathsTestService();

        $ids = $service->resolveCategoryIds([
            'category_path' => ['main' => 'Stromer'],
            'additional_category_paths' => null,
        ]);

        $this->assertSame([1], $ids);
    }

    public function testExtraTreesWithoutAMainCategoryLeaveTheCategoriesAlone(): void
    {
        $service = new AdditionalCategoryPathsTestService();

        $this->assertNull($service->resolveCategoryIds([
            'additional_category_paths' => [['main' => 'Parts']],
        ]));
        $this->assertSame([], $service->terms);
    }

    public function testTheRestRequestPassesTheExtraTreesOn(): void
    {
        $paths = [['main' => 'Stromer', 'sub' => 'ST5']];
        $request = M::mock('WP_REST_Request');
        $request->shouldReceive('get_param')->andReturnUsing(
            static fn (string $name) => $name === 'additional_category_paths' ? $paths : null
        );

        $method = new ReflectionMethod(StoreLinkrRestApi::class, 'convertRequestToArray');
        $data = $method->invoke(new StoreLinkrRestApi('test'), $request);

        $this->assertSame($paths, $data['additional_category_paths']);
    }

    protected function tearDown(): void
    {
        M::close();
        parent::tearDown();
    }
}

class AdditionalCategoryPathsTestService extends StoreLinkrWooCommerceService
{
    /** @var array<string, WP_Term> */
    public array $terms = [];

    /** @var array<int, int> category id => parent id */
    public array $existing = [];

    public function createCategory(string $source, string $name, string $parentId): WP_Term
    {
        $key = $name . '@' . ((int)$parentId);
        if (!isset($this->terms[$key])) {
            $term = new WP_Term();
            $term->term_id = count($this->terms) + 1;
            $term->parent = (int)$parentId;
            $this->terms[$key] = $term;
        }

        return $this->terms[$key];
    }

    public function findCategory(int $id)
    {
        return isset($this->existing[$id]) ? (object)['term_id' => $id, 'parent' => $this->existing[$id]] : null;
    }
}
