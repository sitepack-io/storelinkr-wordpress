<?php

if (!defined('ABSPATH')) {
    // Exit if accessed directly
    exit;
}

/**
 * Stores the SEO data StoreLinkr sends for a product in the post meta of Yoast SEO, Rank Math and
 * SEOPress. All three are written whether or not the plugin is active, so the data is already there
 * when a shop switches to another SEO plugin.
 */
class StoreLinkrSeoHelper
{

    public const FIELD_TITLE = 'title';
    public const FIELD_DESCRIPTION = 'description';
    public const FIELD_FOCUS_KEYWORD = 'focus_keyword';
    public const FIELD_CANONICAL_URL = 'canonical_url';

    /**
     * The meta keys per SEO plugin for every text field StoreLinkr sends.
     */
    public const TEXT_META_KEYS = [
        self::FIELD_TITLE => [
            '_yoast_wpseo_title',
            'rank_math_title',
            '_seopress_titles_title',
        ],
        self::FIELD_DESCRIPTION => [
            '_yoast_wpseo_metadesc',
            'rank_math_description',
            '_seopress_titles_desc',
        ],
        self::FIELD_FOCUS_KEYWORD => [
            '_yoast_wpseo_focuskw',
            'rank_math_focus_keyword',
            '_seopress_analysis_target_kw',
        ],
        self::FIELD_CANONICAL_URL => [
            '_yoast_wpseo_canonical',
            'rank_math_canonical_url',
            '_seopress_robots_canonical',
        ],
    ];

    public const YOAST_NOINDEX_META_KEY = '_yoast_wpseo_meta-robots-noindex';
    public const YOAST_NOINDEX_VALUE = '1';

    public const RANK_MATH_ROBOTS_META_KEY = 'rank_math_robots';
    public const RANK_MATH_NOINDEX_VALUE = 'noindex';
    public const RANK_MATH_INDEX_VALUE = 'index';

    public const SEOPRESS_NOINDEX_META_KEY = '_seopress_robots_index';
    // SEOPress stores the "do not index" checkbox, so 'yes' means noindex.
    public const SEOPRESS_NOINDEX_VALUE = 'yes';

    /**
     * Called only when StoreLinkr sent the seo key. From then on StoreLinkr owns these fields: an
     * empty value removes the meta, so a value cleared in StoreLinkr is cleared in the shop as well.
     *
     * @param WC_Product|WC_Product_Variable $product
     * @param array $seo
     * @return void
     */
    public static function applyToProduct($product, array $seo): void
    {
        foreach (self::TEXT_META_KEYS as $field => $metaKeys) {
            $value = self::sanitizeValue($field, $seo[$field] ?? null);

            foreach ($metaKeys as $metaKey) {
                if ($value === '') {
                    $product->delete_meta_data($metaKey);
                    continue;
                }

                $product->update_meta_data($metaKey, $value);
            }
        }

        self::applyNoindex($product, self::isNoindex($seo['noindex'] ?? false));
    }

    public static function sanitizeValue(string $field, $value): string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return '';
        }

        if ($field === self::FIELD_CANONICAL_URL) {
            return trim((string)esc_url_raw(trim((string)$value)));
        }

        return trim((string)sanitize_text_field((string)$value));
    }

    /**
     * @param WC_Product|WC_Product_Variable $product
     * @param bool $noindex
     * @return void
     */
    private static function applyNoindex($product, bool $noindex): void
    {
        if ($noindex) {
            $product->update_meta_data(self::YOAST_NOINDEX_META_KEY, self::YOAST_NOINDEX_VALUE);
            $product->update_meta_data(self::SEOPRESS_NOINDEX_META_KEY, self::SEOPRESS_NOINDEX_VALUE);
        } else {
            $product->delete_meta_data(self::YOAST_NOINDEX_META_KEY);
            $product->delete_meta_data(self::SEOPRESS_NOINDEX_META_KEY);
        }

        // Rank Math keeps all robots directives (nofollow, noarchive, ...) in one array, only the
        // noindex entry belongs to StoreLinkr. Its editor treats index and noindex as one choice, so
        // index goes when noindex is set.
        $robots = $product->get_meta(self::RANK_MATH_ROBOTS_META_KEY, true);
        $robots = (is_array($robots)) ? $robots : [];
        $removed = ($noindex)
            ? [self::RANK_MATH_NOINDEX_VALUE, self::RANK_MATH_INDEX_VALUE]
            : [self::RANK_MATH_NOINDEX_VALUE];
        $robots = array_values(array_filter(
            $robots,
            fn($directive) => !in_array($directive, $removed, true)
        ));

        if ($noindex) {
            $robots[] = self::RANK_MATH_NOINDEX_VALUE;
        }

        if ($robots === []) {
            $product->delete_meta_data(self::RANK_MATH_ROBOTS_META_KEY);

            return;
        }

        $product->update_meta_data(self::RANK_MATH_ROBOTS_META_KEY, $robots);
    }

    private static function isNoindex($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null || is_array($value) || is_object($value)) {
            return false;
        }

        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }

}
