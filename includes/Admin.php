<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * Product edit screen: the "תכולת החבילה" box (product or variation + quantity per row,
 * searched with WooCommerce's own product picker) and a warning when the bundle costs
 * more than its parts bought separately.
 */
final class Admin
{
    private const NONCE = 'coweb_bundles_save';

    public static function init(): void
    {
        add_action('add_meta_boxes_product', [self::class, 'add_box']);
        add_action('woocommerce_process_product_meta', [self::class, 'save'], 20);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('admin_notices', [self::class, 'price_notice']);
    }

    public static function add_box(\WP_Post $post): void
    {
        $product = wc_get_product($post->ID);
        if ($product instanceof \WC_Product && $product->is_type('variable') && !Contents::is_bundle($post->ID)) {
            return; // a variable product is sold through its variations, never as one bundle
        }
        add_meta_box('coweb-bundles', 'תכולת החבילה', [self::class, 'render'], 'product', 'normal', 'high');
    }

    public static function enqueue(string $hook): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') {
            return;
        }
        $js = COWEB_BUNDLES_DIR . 'assets/js/admin.js';
        wp_enqueue_script('coweb-bundles-admin', COWEB_BUNDLES_URL . 'assets/js/admin.js', ['jquery', 'wc-enhanced-select'], COWEB_BUNDLES_VERSION . '.' . (string) @filemtime($js), true);
    }

    public static function render(\WP_Post $post): void
    {
        wp_nonce_field(self::NONCE, '_coweb_bundles_nonce');
        $rows = Contents::get((int) $post->ID);
        echo '<p class="description">אם המוצר הזה הוא חבילה, הוסיפו כאן את המוצרים שבה (אפשר לבחור גם וריאציה מסוימת, למשל מידה וצבע של קרטון). הרשימה מוצגת ללקוח בעמוד המוצר עם המחירים והחיסכון, בסל ובהזמנה. מוצר רגיל: השאירו ריק.</p>';
        echo '<table class="widefat striped coweb-bundles-table" style="margin-top:8px"><thead><tr><th>מוצר</th><th style="width:110px">כמות</th><th style="width:60px"></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            self::row_html($row['product_id'], $row['qty']);
        }
        echo '</tbody></table>';
        echo '<p><button type="button" class="button coweb-bundles-add">+ הוספת מוצר</button></p>';
        echo '<script type="text/template" id="coweb-bundles-row">';
        self::row_html(0, 1);
        echo '</script>';
        self::render_summary((int) $post->ID);
    }

    private static function row_html(int $product_id, int $qty): void
    {
        $label = '';
        if ($product_id > 0) {
            $product = wc_get_product($product_id);
            $label   = $product instanceof \WC_Product
                ? self::label($product) . self::status_note($product)
                : sprintf('מוצר #%d (לא קיים יותר)', $product_id);
        }
        echo '<tr><td>';
        echo '<select class="wc-product-search" style="width:100%" name="coweb_bundle_product[]" data-placeholder="חיפוש מוצר או וריאציה…" data-action="woocommerce_json_search_products_and_variations" data-exclude_type="variable" data-allow_clear="true">';
        if ($product_id > 0) {
            printf('<option value="%d" selected>%s</option>', $product_id, esc_html($label));
        }
        echo '</select></td>';
        printf('<td><input type="number" min="1" step="1" name="coweb_bundle_qty[]" value="%d" style="width:90px"></td>', max(1, $qty));
        echo '<td><button type="button" class="button-link coweb-bundles-remove" aria-label="הסרה">הסרה</button></td></tr>';
    }

    /**
     * WooCommerce's own picker label ("שם (מק"ט)" and, for a variation, its options), with a
     * separator: WooCommerce puts the options in a <span> right after the SKU, so stripping
     * the tags would glue them together.
     */
    public static function label(\WC_Product $product): string
    {
        $html = str_replace('<span class="description">', ' — <span class="description">', $product->get_formatted_name());
        return trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'));
    }

    /** " — טיוטה" when the component is not on sale on its own. */
    private static function status_note(\WC_Product $product): string
    {
        $id     = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        $status = get_post_status($id);
        if ($product->is_type('variation') && $product->get_status() !== 'publish') {
            return ' — וריאציה כבויה';
        }
        return $status === 'publish' ? '' : ' — ' . ($status === 'draft' ? 'טיוטה' : (string) $status);
    }

    /** Parts versus bundle price, under the rows. */
    private static function render_summary(int $product_id): void
    {
        $product = wc_get_product($product_id);
        $rows    = Contents::rows($product_id);
        if (!$product instanceof \WC_Product || $rows === []) {
            return;
        }
        $parts = Contents::components_total($rows);
        if ($parts === null) {
            echo '<p><strong>שימו לב:</strong> לחלק מהמוצרים ברשימה אין מחיר או שהם לא קיימים, לכן לא מוצג החיסכון ללקוח.</p>';
            return;
        }
        $bundle  = (float) wc_get_price_to_display($product);
        $savings = Contents::savings($product, $rows);
        printf(
            '<p>שווי הרכיבים בנפרד: <strong>%s</strong> · מחיר החבילה: <strong>%s</strong> · %s</p>',
            wp_kses_post(wc_price($parts)),
            wp_kses_post(wc_price($bundle)),
            $savings['amount'] > 0
                ? sprintf('הלקוח חוסך %s (%d%%)', wp_kses_post(wc_price($savings['amount'])), (int) $savings['percent'])
                : '<span style="color:#b32d2e">החבילה לא זולה מהרכיבים, לכן הלקוח לא רואה חיסכון</span>'
        );
    }

    public static function save(int $post_id): void
    {
        if (!isset($_POST['_coweb_bundles_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_coweb_bundles_nonce'])), self::NONCE)) {
            return;
        }
        if (!current_user_can('edit_product', $post_id)) {
            return;
        }
        $ids  = array_map('intval', (array) wp_unslash($_POST['coweb_bundle_product'] ?? []));
        $qtys = array_map('intval', (array) wp_unslash($_POST['coweb_bundle_qty'] ?? []));
        $rows = [];
        foreach ($ids as $i => $pid) {
            if ($pid <= 0 || $pid === $post_id) {
                continue; // a bundle cannot contain itself
            }
            $component = wc_get_product($pid);
            if (!$component instanceof \WC_Product || $component->is_type('variable')) {
                continue; // a variable product is bought through one of its variations
            }
            $rows[] = ['product_id' => $pid, 'qty' => max(1, $qtys[$i] ?? 1)];
        }
        Contents::set($post_id, $rows);
    }

    /** Product edit screen: warn when the bundle is dearer than its parts. */
    public static function price_notice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') {
            return;
        }
        $id = isset($_GET['post']) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
        $product = $id > 0 ? wc_get_product($id) : null;
        if (!$product instanceof \WC_Product || !Contents::is_bundle($id)) {
            return;
        }
        $diff = Contents::price_above_parts($product);
        if ($diff === null) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p><strong>החבילה יקרה מהרכיבים שלה</strong> — מחיר החבילה גבוה ב-%s מקנייה של כל מוצר בנפרד, ולכן הלקוח לא רואה חיסכון. הורידו את מחיר החבילה או בדקו את התכולה.</p></div>',
            wp_kses_post(wc_price($diff))
        );
    }
}
