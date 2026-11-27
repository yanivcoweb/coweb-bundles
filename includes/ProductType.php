<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * Registers the "חבילה" product type (slug `coweb_bundle`) and converts bundles saved
 * before 1.1.0 (simple products holding contents) to it once.
 */
final class ProductType
{
    private const DB_VERSION        = '1.1.0';
    private const DB_VERSION_OPTION = 'coweb_bundles_db_version';

    public static function init(): void
    {
        add_filter('woocommerce_product_class', [self::class, 'product_class'], 10, 2);
        add_filter('product_type_selector', [self::class, 'selector']);
        // Product page: the same quantity + "add to cart" form as a simple product.
        add_action('woocommerce_' . Contents::TYPE . '_add_to_cart', 'woocommerce_simple_add_to_cart', 30);
        add_action('init', [self::class, 'maybe_migrate'], 20);
    }

    /** @param string|false $classname */
    public static function product_class($classname, $product_type)
    {
        return $product_type === Contents::TYPE ? BundleProduct::class : $classname;
    }

    /** @param array<string,string> $types */
    public static function selector(array $types): array
    {
        $types[Contents::TYPE] = 'חבילה';
        return $types;
    }

    /** Bundles from before the product type: simple products with contents become "חבילה". */
    public static function maybe_migrate(): void
    {
        if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
            return;
        }
        $converted = self::convert_simple_bundles();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION, true);
        if ($converted !== []) {
            update_option('coweb_bundles_migrated_' . str_replace('.', '_', self::DB_VERSION), $converted, false);
        }
    }

    /** @return int[] the converted product ids */
    public static function convert_simple_bundles(): array
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s AND p.post_type = 'product' AND p.post_status <> 'auto-draft'",
            Contents::META
        ));
        $done = [];
        foreach (array_map('intval', $ids) as $id) {
            if (Contents::get($id) === [] || !has_term('simple', 'product_type', $id)) {
                continue;
            }
            wp_set_object_terms($id, Contents::TYPE, 'product_type');
            wc_delete_product_transients($id);
            clean_post_cache($id);
            $done[] = $id;
        }
        return $done;
    }
}
