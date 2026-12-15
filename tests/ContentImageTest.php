<?php

use PHPUnit\Framework\TestCase;

require_once STORELINKR_PLUGIN_DIR . 'helpers/class.storelinkr-content-image-helper.php';
require_once STORELINKR_PLUGIN_DIR . 'mappers/class.storelinkr-woocommerce-mapper.php';

if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code($response)
    {
        return $response['response']['code'] ?? '';
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body($response)
    {
        return $response['body'] ?? '';
    }
}

if (!function_exists('home_url')) {
    function home_url($path = '')
    {
        return 'https://www.shop.example' . $path;
    }
}

if (!function_exists('site_url')) {
    function site_url($path = '')
    {
        return 'https://shop.example' . $path;
    }
}

if (!function_exists('wp_get_upload_dir')) {
    function wp_get_upload_dir()
    {
        return ['baseurl' => 'https://media.shop.example/wp-content/uploads'];
    }
}

/**
 * Downloads are recorded in $GLOBALS['contentImageDownloads'] and answered from
 * $GLOBALS['contentImageResponses'][$url], a 404 when the url is not registered.
 */
if (!function_exists('wp_remote_get')) {
    function wp_remote_get($url, $args = [])
    {
        $GLOBALS['contentImageDownloads'][] = $url;

        return $GLOBALS['contentImageResponses'][$url] ?? ['response' => ['code' => 404], 'body' => ''];
    }
}

if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name($name)
    {
        return preg_replace('/[^A-Za-z0-9_\-.]/', '', (string)$name);
    }
}

if (!function_exists('wp_upload_bits')) {
    function wp_upload_bits($name, $deprecated, $bits)
    {
        return [
            'file' => '/uploads/2026/12/' . $name,
            'url' => 'https://shop.example/wp-content/uploads/2026/12/' . $name,
            'error' => false,
        ];
    }
}

/**
 * Attachments are kept in $GLOBALS['contentImageAttachments'][$id] = ['url' => ..., 'post' => ...].
 */
if (!function_exists('wp_insert_attachment')) {
    function wp_insert_attachment($attachment, $file = false, $parentId = 0)
    {
        $id = 500 + count($GLOBALS['contentImageAttachments'] ?? []);
        $GLOBALS['contentImageAttachments'][$id] = ['url' => $attachment['guid'], 'post' => $attachment];

        return $id;
    }
}

if (!function_exists('wp_generate_attachment_metadata')) {
    function wp_generate_attachment_metadata($attachmentId, $file)
    {
        return [];
    }
}

if (!function_exists('wp_update_attachment_metadata')) {
    function wp_update_attachment_metadata($attachmentId, $data)
    {
        return true;
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta($postId, $key, $value, $prevValue = '')
    {
        $GLOBALS['postMeta'][$postId][$key] = [$value];

        return true;
    }
}

if (!function_exists('wp_get_attachment_url')) {
    function wp_get_attachment_url($attachmentId = 0)
    {
        return $GLOBALS['contentImageAttachments'][$attachmentId]['url'] ?? false;
    }
}

/**
 * Descriptions must not hotlink our CDN or other external hosts: external images are imported once into the
 * media library and reused.
 */
class ContentImageTest extends TestCase
{
    private const CDN_URL = 'https://cdn.storelinkr.com/site/abc/brake-pads.png';
    private const PIM_URL = 'https://antilopepim.kinsta.cloud/media/frame.png';

    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();
        StoreLinkrContentImageHelper::resetCache();
        $GLOBALS['contentImageDownloads'] = [];
        $GLOBALS['contentImageAttachments'] = [];
        $GLOBALS['contentImageResponses'] = [
            self::CDN_URL => ['response' => ['code' => 200], 'body' => self::png()],
            self::PIM_URL => ['response' => ['code' => 200], 'body' => self::png()],
        ];
        $GLOBALS['mockGetPosts'] = [];
        unset($GLOBALS['getPostsArgs']);
        $this->log = [];
    }

    protected function tearDown(): void
    {
        StoreLinkrContentImageHelper::resetCache();
        unset(
            $GLOBALS['contentImageDownloads'],
            $GLOBALS['contentImageAttachments'],
            $GLOBALS['contentImageResponses'],
            $GLOBALS['mockGetPosts'],
            $GLOBALS['getPostsArgs']
        );
        parent::tearDown();
    }

    public function testAnExternalCdnImageIsReplacedByTheMediaLibraryCopy(): void
    {
        $html = '<p>Front axle</p><img class="aligncenter" src="' . self::CDN_URL . '" alt="Brake pads" width="600" height="400">';

        $result = $this->localize($html);

        self::assertSame(
            '<p>Front axle</p><img class="aligncenter wp-image-500" '
            . 'src="https://shop.example/wp-content/uploads/2026/12/brake-pads-' . substr(md5(self::CDN_URL), 0, 8) . '.png" '
            . 'alt="Brake pads" width="600" height="400">',
            $result
        );
        self::assertSame([self::CDN_URL], $GLOBALS['contentImageDownloads']);
        self::assertSame([self::CDN_URL], $GLOBALS['postMeta'][500][StoreLinkrContentImageHelper::SOURCE_URL_META]);
        self::assertSame(['Brake pads'], $GLOBALS['postMeta'][500]['_wp_attachment_image_alt']);
        self::assertSame([], $this->log);
    }

    public function testTheSameSourceIsDownloadedOnceAcrossDescriptions(): void
    {
        $first = $this->localize('<img src="' . self::CDN_URL . '">');
        $second = $this->localize('<div><img src="' . self::CDN_URL . '" alt="Other product"></div>');

        self::assertStringContainsString('wp-image-500', $first);
        self::assertStringContainsString('wp-image-500', $second);
        self::assertSame([self::CDN_URL], $GLOBALS['contentImageDownloads']);
        self::assertCount(1, $GLOBALS['contentImageAttachments']);
    }

    public function testAnImageImportedInAnEarlierRequestIsFoundByItsSourceUrl(): void
    {
        $GLOBALS['contentImageAttachments'][77] = ['url' => 'https://shop.example/wp-content/uploads/2025/01/frame.png'];
        $GLOBALS['mockGetPosts'] = [77];

        $result = $this->localize('<img src="' . self::PIM_URL . '">');

        self::assertSame(
            '<img class="wp-image-77" src="https://shop.example/wp-content/uploads/2025/01/frame.png">',
            $result
        );
        self::assertSame([], $GLOBALS['contentImageDownloads']);
        self::assertSame(StoreLinkrContentImageHelper::SOURCE_URL_META, $GLOBALS['getPostsArgs']['meta_key']);
        self::assertSame(self::PIM_URL, $GLOBALS['getPostsArgs']['meta_value']);
        self::assertSame('attachment', $GLOBALS['getPostsArgs']['post_type']);
    }

    public function testImagesOnTheOwnHostAreLeftAlone(): void
    {
        $html = '<img src="https://shop.example/wp-content/uploads/a.jpg">'
            . '<img src="https://www.shop.example/b.jpg" srcset="https://www.shop.example/b-300.jpg 300w">'
            . '<img src="https://media.shop.example/wp-content/uploads/c.jpg">'
            . '<img src="/wp-content/uploads/d.jpg">'
            . '<img src="data:image/png;base64,AAAA">';

        self::assertSame($html, $this->localize($html));
        self::assertSame([], $GLOBALS['contentImageDownloads']);
        self::assertArrayNotHasKey('getPostsArgs', $GLOBALS);
    }

    public function testAFailedDownloadKeepsTheOriginalTag(): void
    {
        $missing = 'https://cdn.storelinkr.com/site/abc/missing.jpg';
        $html = '<p>Text</p><img src="' . $missing . '" alt="Gone"><img src="' . self::CDN_URL . '">';

        $result = $this->localize($html);

        self::assertStringStartsWith('<p>Text</p><img src="' . $missing . '" alt="Gone">', $result);
        self::assertStringContainsString('wp-image-500', $result);
        self::assertCount(1, $this->log);
        self::assertStringContainsString('HTTP 404', $this->log[0]);
        self::assertCount(1, $GLOBALS['contentImageAttachments']);

        // Within the same request a failed url is not downloaded again
        $this->localize('<img src="' . $missing . '">');
        self::assertSame([$missing, self::CDN_URL], $GLOBALS['contentImageDownloads']);
    }

    public function testRunningTheSameDescriptionAgainGivesTheSameHtmlAndNoNewAttachments(): void
    {
        $html = '<p><img src="' . self::CDN_URL . '" alt="Pads"> and <img src=\'' . self::PIM_URL . '\'></p>';

        $first = $this->localize($html);
        self::assertCount(2, $GLOBALS['contentImageAttachments']);

        // The next export sends the same description again, in a new request
        StoreLinkrContentImageHelper::resetCache();
        $GLOBALS['mockGetPosts'] = [500];
        $again = $this->localize('<img src="' . self::CDN_URL . '" alt="Pads">');
        self::assertStringContainsString($again, $first);

        // Running the result through the helper changes nothing
        self::assertSame($first, $this->localize($first));
        self::assertCount(2, $GLOBALS['contentImageAttachments']);
        self::assertCount(2, $GLOBALS['contentImageDownloads']);
    }

    public function testSrcsetAndSizesOfTheSourceAreRemoved(): void
    {
        $html = '<img srcset="' . self::CDN_URL . '?w=300 300w, ' . self::CDN_URL . '?w=600 600w" '
            . 'sizes="(max-width: 600px) 100vw, 600px" src="' . self::CDN_URL . '" class="wp-image-12 photo" />';

        $result = $this->localize($html);

        self::assertStringNotContainsString('srcset', $result);
        self::assertStringNotContainsString('sizes', $result);
        self::assertStringNotContainsString('cdn.storelinkr.com', $result);
        self::assertStringContainsString('class="photo wp-image-500"', $result);
        self::assertStringEndsWith(' />', $result);
    }

    public function testADescriptionWithoutImagesIsReturnedAsIs(): void
    {
        self::assertSame('<p>No images</p>', $this->localize('<p>No images</p>'));
        self::assertSame('', $this->localize(null));
        self::assertArrayNotHasKey('getPostsArgs', $GLOBALS);
    }

    public function testTheMapperStoresTheLocalisedDescriptions(): void
    {
        $product = new StoreLinkrContentImageTestProduct();

        StoreLinkrWooCommerceMapper::convertRequestToProduct($product, [
            'name' => 'Brake pads',
            'shortDescription' => '<img src="' . self::PIM_URL . '">',
            'longDescription' => '<img src="' . self::CDN_URL . '">',
        ], ['overwrite_product_prices' => false]);

        self::assertStringContainsString('wp-image-501', $product->description);
        self::assertStringContainsString('wp-image-500', $product->shortDescription);
        self::assertStringNotContainsString('cdn.storelinkr.com', $product->description);
    }

    public function testNoImagesAreImportedWhenTheDescriptionIsNotOverwritten(): void
    {
        $product = new StoreLinkrContentImageTestProduct();

        StoreLinkrWooCommerceMapper::convertRequestToProduct($product, [
            'name' => 'Brake pads',
            'shortDescription' => '<img src="' . self::PIM_URL . '">',
            'longDescription' => '<img src="' . self::CDN_URL . '">',
        ], [
            'overwrite_product_prices' => false,
            'overwrite_short_description' => false,
            'overwrite_long_description' => false,
        ]);

        self::assertNull($product->description);
        self::assertNull($product->shortDescription);
        self::assertSame([], $GLOBALS['contentImageDownloads']);
    }

    private function localize(?string $html): string
    {
        return StoreLinkrContentImageHelper::localizeImages($html, function (string $message): void {
            $this->log[] = $message;
        });
    }

    private static function png(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );
    }
}

class StoreLinkrContentImageTestProduct extends WC_Product_Simple
{
    public ?string $description = null;
    public ?string $shortDescription = null;

    public function set_description($description): void
    {
        $this->description = $description;
    }

    public function set_short_description($description): void
    {
        $this->shortDescription = $description;
    }
}
