<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * A bundle is any product whose meta `_coweb_bundle_contents` lists at least one row:
 * [ ['product_id' => int, 'qty' => int], ... ]. A row's product is what the customer
 * would buy on its own: a simple product or a variation.
 *
 * Other plugins read bundles only through this class (or the meta key).
 */
final class Contents
{
    public const META = '_coweb_bundle_contents';
    /** The "חבילה" product type (see ProductType). */
    public const TYPE = 'coweb_bundle';

    /**
     * The stored rows, cleaned.
     *
     * @return array<int,array{product_id:int,qty:int}>
     */
    public static function get(int $product_id): array
    {
        $stored = get_post_meta($product_id, self::META, true);
        return is_array($stored) ? self::clean($stored) : [];
    }

    /** @param array<int,array<string,mixed>> $rows */
    public static function set(int $product_id, array $rows): void
    {
        $rows = self::clean($rows);
        if ($rows === []) {
            delete_post_meta($product_id, self::META);
        } else {
            update_post_meta($product_id, self::META, $rows);
        }
        do_action('coweb_bundles_saved', $product_id, $rows);
    }

    public static function is_bundle(int $product_id): bool
    {
        return $product_id > 0 && self::get($product_id) !== [];
    }

    /**
     * @param array<int,mixed> $rows
     * @return array<int,array{product_id:int,qty:int}>
     */
    private static function clean(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $pid = (int) (is_array($row) ? ($row['product_id'] ?? 0) : 0);
            $qty = (int) (is_array($row) ? ($row['qty'] ?? 0) : 0);
            if ($pid > 0 && $qty > 0) {
                $out[] = ['product_id' => $pid, 'qty' => $qty];
            }
        }
        return $out;
    }

    /**
     * The rows with live product data. `product` is null when the component no longer
     * exists; price fields are null then. `variation` is a variation's chosen options
     * ("דו גלי, רגיל, חום, 400/300/300 מ"מ"), '' for any other product.
     *
     * @return array<int,array{product_id:int,qty:int,product:?\WC_Product,name:string,variation:string,unit_price:?float,line_total:?float,permalink:?string,thumb:string}>
     */
    public static function rows(int $product_id): array
    {
        $rows = [];
        foreach (self::get($product_id) as $row) {
            $pid     = $row['product_id'];
            $qty     = $row['qty'];
            $product = wc_get_product($pid);
            if (!$product instanceof \WC_Product) {
                $rows[] = [
                    'product_id' => $pid, 'qty' => $qty, 'product' => null,
                    'name' => sprintf('מוצר #%d', $pid), 'variation' => '', 'unit_price' => null, 'line_total' => null,
                    'permalink' => null, 'thumb' => '',
                ];
                continue;
            }
            $unit = (float) wc_get_price_to_display($product);
            $rows[] = [
                'product_id' => $pid,
                'qty'        => $qty,
                'product'    => $product,
                'name'       => $product->get_name(),
                'variation'  => self::variation_summary($product),
                'unit_price' => $unit > 0 ? $unit : null,
                'line_total' => $unit > 0 ? (float) wc_get_price_to_display($product, ['qty' => $qty]) : null,
                'permalink'  => $product->is_visible() ? $product->get_permalink() : null,
                'thumb'      => $product->get_image('woocommerce_gallery_thumbnail', ['loading' => 'lazy']),
            ];
        }
        return $rows;
    }

    /** "דו גלי, רגיל, חום, 400/300/300 מ"מ" for a variation, '' for any other product. */
    public static function variation_summary(\WC_Product $product): string
    {
        if (!$product->is_type('variation')) {
            return '';
        }
        return trim((string) wc_get_formatted_variation($product, true, false, false));
    }

    /**
     * "80 × קרטון חד גלי / דו גלי (דו גלי, רגיל, חום, 600/400/400 מ"מ)" per row — the
     * plain-text form used in the cart, order meta, emails and by other plugins.
     *
     * @return string[]
     */
    public static function lines(int $product_id): array
    {
        $lines = [];
        foreach (self::rows($product_id) as $row) {
            $lines[] = sprintf('%d × %s', $row['qty'], $row['name'] . ($row['variation'] !== '' ? ' (' . $row['variation'] . ')' : ''));
        }
        return $lines;
    }

    /** Sum of the components at the prices the customer sees, or null when any is missing or unpriced. */
    public static function components_total(array $rows): ?float
    {
        if ($rows === []) {
            return null;
        }
        $total = 0.0;
        foreach ($rows as $row) {
            if ($row['line_total'] === null) {
                return null;
            }
            $total += $row['line_total'];
        }
        return round($total, 2);
    }

    /**
     * Savings versus buying the components separately. Zeros when the bundle is not
     * cheaper or a component is missing or unpriced, so callers can simply hide the line.
     *
     * @return array{amount:float,percent:int}
     */
    public static function savings(\WC_Product $product, ?array $rows = null): array
    {
        $rows       = $rows ?? self::rows($product->get_id());
        $components = self::components_total($rows);
        $bundle     = (float) wc_get_price_to_display($product);
        if ($components === null || $components <= 0 || $bundle <= 0) {
            return ['amount' => 0.0, 'percent' => 0];
        }
        $amount = round($components - $bundle, 2);
        if ($amount <= 0) {
            return ['amount' => 0.0, 'percent' => 0];
        }
        return ['amount' => $amount, 'percent' => (int) round($amount / $components * 100)];
    }

    /**
     * How much dearer the bundle is than its parts bought separately, or null when it
     * is not (or cannot be judged: a component missing or unpriced, or no bundle price).
     */
    public static function price_above_parts(\WC_Product $product, ?array $rows = null): ?float
    {
        $rows       = $rows ?? self::rows($product->get_id());
        $components = self::components_total($rows);
        $bundle     = (float) wc_get_price_to_display($product);
        if ($components === null || $bundle <= 0) {
            return null;
        }
        $diff = round($bundle - $components, 2);
        return $diff > 0 ? $diff : null;
    }

    /**
     * Every bundle, any status.
     *
     * @return int[]
     */
    public static function bundle_ids(): array
    {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s AND p.post_type = 'product' AND p.post_status NOT IN ('trash','auto-draft')
             ORDER BY pm.post_id",
            self::META
        ));
        return array_values(array_filter(array_map('intval', $ids), [self::class, 'is_bundle']));
    }
}
