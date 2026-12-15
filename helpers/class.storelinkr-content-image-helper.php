<?php

if (!defined('ABSPATH')) {
    // Exit if accessed directly
    exit;
}

require_once(STORELINKR_PLUGIN_DIR . 'helpers/class.storelinkr-image-helper.php');

/**
 * Descriptions from StoreLinkr can contain images on our CDN, an old PIM or other external hosts. The webshop
 * must not hotlink those, so every external image is imported once into the media library and the description
 * points at the local copy. The source url is kept on the attachment, so the same image is reused by every
 * product and every next export instead of being downloaded again.
 */
class StoreLinkrContentImageHelper
{
    public const SOURCE_URL_META = '_storelinkr_source_url';

    /**
     * Source url => attachment id, or false when the import failed in this request.
     *
     * @var array<string, int|false>
     */
    private static array $attachments = [];

    /** @var string[]|null */
    private static ?array $ownHosts = null;

    /**
     * Returns the html with every external image replaced by its media library copy. An image that cannot be
     * imported keeps its original tag; this never throws, so a description is always saved.
     *
     * @param callable|null $logger Receives a message for every image that could not be imported
     */
    public static function localizeImages(?string $html, ?callable $logger = null): string
    {
        $html = (string)$html;
        if ($html === '' || stripos($html, '<img') === false) {
            return $html;
        }

        $result = preg_replace_callback(
            '/<img\b[^>]*>/i',
            static function (array $match) use ($logger): string {
                try {
                    return self::localizeImageTag($match[0], $logger);
                } catch (Throwable $exception) {
                    self::log($logger, sprintf('StoreLinkr description image skipped: %s', $exception->getMessage()));

                    return $match[0];
                }
            },
            $html
        );

        return is_string($result) ? $result : $html;
    }

    /**
     * Forget the lookups of this request. Only meant for tests.
     */
    public static function resetCache(): void
    {
        self::$attachments = [];
        self::$ownHosts = null;
    }

    private static function localizeImageTag(string $tag, ?callable $logger): string
    {
        $src = self::attributeValue($tag, 'src');
        if ($src === null) {
            return $tag;
        }

        $sourceUrl = self::absoluteUrl(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($sourceUrl === null || self::isOwnHost($sourceUrl)) {
            return $tag;
        }

        $alt = self::attributeValue($tag, 'alt');
        $attachmentId = self::attachmentForSource($sourceUrl, $alt !== null ? html_entity_decode($alt) : '', $logger);
        if ($attachmentId === null) {
            return $tag;
        }

        $localUrl = wp_get_attachment_url($attachmentId);
        if (empty($localUrl)) {
            return $tag;
        }

        $tag = self::removeAttribute($tag, 'srcset');
        $tag = self::removeAttribute($tag, 'sizes');
        $tag = self::setAttribute($tag, 'src', (string)$localUrl);

        return self::setAttribute($tag, 'class', self::imageClass(self::attributeValue($tag, 'class'), $attachmentId));
    }

    private static function attachmentForSource(string $sourceUrl, string $alt, ?callable $logger): ?int
    {
        if (array_key_exists($sourceUrl, self::$attachments)) {
            return self::$attachments[$sourceUrl] === false ? null : self::$attachments[$sourceUrl];
        }

        $attachmentId = self::findAttachment($sourceUrl);
        if ($attachmentId === null) {
            try {
                $attachmentId = self::importImage($sourceUrl, $alt);
            } catch (Throwable $exception) {
                self::log($logger, sprintf('StoreLinkr description image not imported: %s', $exception->getMessage()));
                self::$attachments[$sourceUrl] = false;

                return null;
            }
        }

        self::$attachments[$sourceUrl] = $attachmentId;

        return $attachmentId;
    }

    private static function findAttachment(string $sourceUrl): ?int
    {
        $ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'ASC',
            'meta_key' => self::SOURCE_URL_META,
            'meta_value' => $sourceUrl,
        ]);

        if (empty($ids)) {
            return null;
        }

        $id = (int)current($ids);

        return $id > 0 ? $id : null;
    }

    private static function importImage(string $sourceUrl, string $alt): int
    {
        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $response = wp_remote_get($sourceUrl, [
            'timeout' => 20,
            'headers' => [
                'Accept' => 'image/webp,image/apng,image/*,*/*;q=0.8',
            ],
        ]);

        $imageContent = StoreLinkrImageHelper::imageContentFromResponse($response, $sourceUrl);
        $imageType = StoreLinkrImageHelper::detectImageType($imageContent);
        if ($imageType === null) {
            throw new Exception(sprintf('Image content is not a valid image for url %s', $sourceUrl));
        }

        $upload = wp_upload_bits(self::fileName($sourceUrl, $imageType['extension']), null, $imageContent);
        if (!empty($upload['error'])) {
            throw new Exception(sprintf('Error while uploading image %s: %s', $sourceUrl, $upload['error']));
        }

        $title = sanitize_text_field($alt !== '' ? $alt : pathinfo(self::urlPath($sourceUrl), PATHINFO_FILENAME));
        $mediaId = wp_insert_attachment([
            'post_mime_type' => $imageType['mime'],
            'post_title' => $title,
            'post_content' => '',
            'post_status' => 'inherit',
            'guid' => $upload['url'],
        ], $upload['file']);

        if (is_wp_error($mediaId) || empty($mediaId)) {
            throw new Exception(sprintf(
                'Image error for url %s: %s',
                $sourceUrl,
                is_wp_error($mediaId) ? $mediaId->get_error_message() : 'no attachment created'
            ));
        }

        wp_update_attachment_metadata($mediaId, wp_generate_attachment_metadata($mediaId, $upload['file']));
        update_post_meta($mediaId, self::SOURCE_URL_META, $sourceUrl);
        if ($alt !== '') {
            update_post_meta($mediaId, '_wp_attachment_image_alt', sanitize_text_field($alt));
        }

        return (int)$mediaId;
    }

    private static function fileName(string $sourceUrl, string $extension): string
    {
        $name = sanitize_file_name(pathinfo(self::urlPath($sourceUrl), PATHINFO_FILENAME));
        if ($name === '') {
            $name = 'storelinkr-image';
        }

        return sprintf('%s-%s.%s', $name, substr(md5($sourceUrl), 0, 8), $extension);
    }

    private static function urlPath(string $url): string
    {
        return rawurldecode((string)parse_url($url, PHP_URL_PATH));
    }

    /**
     * Only absolute http(s) urls (or protocol relative ones) point at another host; relative and data urls
     * are left alone.
     */
    private static function absoluteUrl(string $src): ?string
    {
        $src = trim($src);
        if (str_starts_with($src, '//')) {
            $src = 'https:' . $src;
        }

        if (!preg_match('#^https?://#i', $src) || empty(parse_url($src, PHP_URL_HOST))) {
            return null;
        }

        return $src;
    }

    private static function isOwnHost(string $url): bool
    {
        return in_array(self::normalizeHost((string)parse_url($url, PHP_URL_HOST)), self::ownHosts(), true);
    }

    /**
     * @return string[]
     */
    private static function ownHosts(): array
    {
        if (self::$ownHosts !== null) {
            return self::$ownHosts;
        }

        $urls = [home_url(), site_url()];
        $uploadDir = wp_get_upload_dir();
        if (!empty($uploadDir['baseurl'])) {
            $urls[] = $uploadDir['baseurl'];
        }

        $hosts = [];
        foreach ($urls as $url) {
            $host = self::normalizeHost((string)parse_url((string)$url, PHP_URL_HOST));
            if ($host !== '') {
                $hosts[] = $host;
            }
        }

        return self::$ownHosts = array_values(array_unique($hosts));
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function imageClass(?string $current, int $attachmentId): string
    {
        $classes = preg_split('/\s+/', trim(html_entity_decode((string)$current)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $classes = array_filter($classes, static fn (string $class) => !preg_match('/^wp-image-\d+$/', $class));
        $classes[] = 'wp-image-' . $attachmentId;

        return implode(' ', array_values(array_unique($classes)));
    }

    private static function attributePattern(string $name): string
    {
        return '/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
    }

    private static function attributeValue(string $tag, string $name): ?string
    {
        if (!preg_match(self::attributePattern($name), $tag, $match, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        return $match[1] ?? $match[2] ?? $match[3] ?? '';
    }

    private static function removeAttribute(string $tag, string $name): string
    {
        return (string)preg_replace(self::attributePattern($name), '', $tag);
    }

    private static function setAttribute(string $tag, string $name, string $value): string
    {
        $attribute = sprintf(' %s="%s"', $name, esc_attr($value));
        if (preg_match(self::attributePattern($name), $tag)) {
            return (string)preg_replace_callback(
                self::attributePattern($name),
                static fn () => $attribute,
                $tag,
                1
            );
        }

        return (string)preg_replace('/^<img\b/i', '<img' . $attribute, $tag, 1);
    }

    private static function log(?callable $logger, string $message): void
    {
        if ($logger !== null) {
            $logger($message);

            return;
        }

        error_log($message);
    }
}
