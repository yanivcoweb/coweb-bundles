<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * Product edit screen, product type "חבילה": a "חבילה" tab in the product data box. Each row
 * is a product (any type but a bundle) picked with WooCommerce's own product search, then,
 * for a variable product, one of its variations, and a quantity. Under the rows: the parts'
 * value, the bundle price and the saving; a notice warns when the bundle is dearer than its parts.
 */
final class Admin
{
    private const NONCE      = 'coweb_bundles_save';
    private const AJAX_NONCE = 'coweb_bundles_variations';
    private const PANEL      = 'coweb_bundle_product_data';

    public static function init(): void
    {
        add_filter('woocommerce_product_data_tabs', [self::class, 'tab']);
        add_action('woocommerce_product_data_panels', [self::class, 'panel']);
        add_action('woocommerce_process_product_meta', [self::class, 'save'], 20);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue'], 20); // after WooCommerce registers its admin styles
        add_action('admin_notices', [self::class, 'price_notice']);
        add_action('admin_notices', [self::class, 'skipped_notice']);
        add_action('wp_ajax_coweb_bundles_variations', [self::class, 'ajax_variations']);
    }

    /** @param array<string,array<string,mixed>> $tabs */
    public static function tab(array $tabs): array
    {
        $tabs['coweb_bundle'] = [
            'label'    => 'חבילה',
            'target'   => self::PANEL,
            'class'    => ['show_if_' . Contents::TYPE],
            'priority' => 5,
        ];
        return $tabs;
    }

    public static function enqueue(string $hook): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') {
            return;
        }
        $js = COWEB_BUNDLES_DIR . 'assets/js/admin.js';
        wp_enqueue_script('coweb-bundles-admin', COWEB_BUNDLES_URL . 'assets/js/admin.js', ['jquery', 'wc-enhanced-select', 'wc-admin-product-meta-boxes'], COWEB_BUNDLES_VERSION . '.' . (string) @filemtime($js), true);
        wp_localize_script('coweb-bundles-admin', 'cowebBundlesAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::AJAX_NONCE),
            'type'    => Contents::TYPE,
            'i18n'    => [
                'pick'    => 'בחרו וריאציה…',
                'loading' => 'טוען וריאציות…',
                'none'    => 'למוצר הזה אין וריאציות זמינות',
            ],
        ]);
        wp_add_inline_style('woocommerce_admin_styles', '
            #woocommerce-product-data ul.wc-tabs li.coweb_bundle_options a::before { content: "\f480"; }
            #coweb_bundle_product_data .coweb-bundles-inner { padding: 12px; }
            #coweb_bundle_product_data .coweb-bundles-table td { vertical-align: top; }
            #coweb_bundle_product_data .coweb-bundles-variation { width: 100%; margin-top: 6px; }
            #coweb_bundle_product_data .coweb-bundles-variation[hidden] { display: none; }
        ');
    }

    public static function panel(): void
    {
        global $post;
        $post_id = $post instanceof \WP_Post ? (int) $post->ID : 0;
        echo '<div id="' . esc_attr(self::PANEL) . '" class="panel woocommerce_options_panel hidden"><div class="coweb-bundles-inner">';
        wp_nonce_field(self::NONCE, '_coweb_bundles_nonce');
        echo '<p class="description" style="margin:0 0 8px">בחרו את המוצרים שבחבילה. למוצר עם וריאציות בוחרים גם וריאציה (למשל מידה וצבע של קרטון). הרשימה מוצגת ללקוח בעמוד המוצר עם המחירים והחיסכון, בסל ובהזמנה. המחיר, המלאי והמשלוח של החבילה נקבעים בטאבים הרגילים.</p>';
        echo '<table class="widefat striped coweb-bundles-table"><thead><tr><th>מוצר</th><th style="width:110px">כמות</th><th style="width:60px"></th></tr></thead><tbody>';
        foreach (Contents::get($post_id) as $row) {
            self::row_html($row['product_id'], $row['qty']);
        }
        echo '</tbody></table>';
        echo '<p><button type="button" class="button coweb-bundles-add">+ הוספת מוצר</button></p>';
        echo '<script type="text/template" id="coweb-bundles-row">';
        self::row_html(0, 1);
        echo '</script>';
        self::render_summary($post_id);
        echo '</div></div>';
    }

    /**
     * One row. A stored variation shows as its parent in the product picker with the
     * variation chosen in the select under it.
     */
    private static function row_html(int $stored_id, int $qty): void
    {
        $product_id   = 0;
        $variation_id = 0;
        $label        = '';
        $stored       = $stored_id > 0 ? wc_get_product($stored_id) : null;
        if ($stored instanceof \WC_Product && $stored->is_type('variation')) {
            $variation_id = $stored_id;
            $product_id   = $stored->get_parent_id();
            $parent       = wc_get_product($product_id);
            $label        = $parent instanceof \WC_Product ? self::label($parent) . self::status_note($parent) : sprintf('מוצר #%d', $product_id);
        } elseif ($stored instanceof \WC_Product) {
            $product_id = $stored_id;
            $label      = self::label($stored) . self::status_note($stored);
        } elseif ($stored_id > 0) {
            $product_id = $stored_id;
            $label      = sprintf('מוצר #%d (לא קיים יותר)', $stored_id);
        }

        echo '<tr><td>';
        printf(
            '<select class="wc-product-search coweb-bundles-product" style="width:100%%" name="coweb_bundle_product[]" data-placeholder="חיפוש מוצר…" data-action="woocommerce_json_search_products" data-exclude_type="%s" data-allow_clear="true">',
            esc_attr(Contents::TYPE)
        );
        if ($product_id > 0) {
            printf('<option value="%d" selected>%s</option>', $product_id, esc_html($label));
        }
        echo '</select>';

        $variations = $product_id > 0 ? self::variations($product_id) : null;
        printf('<select class="coweb-bundles-variation" name="coweb_bundle_variation[]"%s>', $variations === null ? ' hidden' : '');
        echo '<option value="0">בחרו וריאציה…</option>';
        foreach ($variations ?? [] as $v) {
            printf('<option value="%d"%s>%s</option>', $v['id'], selected($v['id'], $variation_id, false), esc_html($v['label']));
        }
        echo '</select></td>';
        printf('<td><input type="number" min="1" step="1" name="coweb_bundle_qty[]" value="%d" style="width:90px"></td>', max(1, $qty));
        echo '<td><button type="button" class="button-link coweb-bundles-remove" aria-label="הסרה">הסרה</button></td></tr>';
    }

    /**
     * The variations of a variable product as [id, label], or null for any other product.
     *
     * @return array<int,array{id:int,label:string}>|null
     */
    private static function variations(int $product_id): ?array
    {
        $product = wc_get_product($product_id);
        if (!$product instanceof \WC_Product || !$product->is_type('variable')) {
            return null;
        }
        $out = [];
        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product($child_id);
            if (!$variation instanceof \WC_Product_Variation) {
                continue;
            }
            $label = Contents::variation_summary($variation);
            $sku   = $variation->get_sku();
            $price = $variation->get_price();
            $out[] = [
                'id'    => (int) $child_id,
                'label' => ($label !== '' ? $label : '#' . $child_id)
                    . ($sku !== '' ? ' · ' . $sku : '')
                    . ($price !== '' ? ' · ' . html_entity_decode(wp_strip_all_tags(wc_price((float) $price)), ENT_QUOTES, 'UTF-8') : '')
                    . ($variation->get_status() !== 'publish' ? ' — וריאציה כבויה' : ''),
            ];
        }
        return $out;
    }

    public static function ajax_variations(): void
    {
        check_ajax_referer(self::AJAX_NONCE, 'nonce');
        if (!current_user_can('edit_products')) {
            wp_send_json_error(null, 403);
        }
        $variations = self::variations(isset($_GET['product']) ? absint($_GET['product']) : 0);
        wp_send_json_success(['variable' => $variations !== null, 'variations' => $variations ?? []]);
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
        $product = $product_id > 0 ? wc_get_product($product_id) : null;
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
        $type = isset($_POST['product-type']) ? sanitize_title(wp_unslash($_POST['product-type'])) : '';
        if ($type !== Contents::TYPE) {
            // The tab exists only on a bundle: another type has no contents.
            if (Contents::get($post_id) !== []) {
                Contents::set($post_id, []);
            }
            return;
        }
        $ids   = array_map('intval', (array) wp_unslash($_POST['coweb_bundle_product'] ?? []));
        $vars  = array_map('intval', (array) wp_unslash($_POST['coweb_bundle_variation'] ?? []));
        $qtys  = array_map('intval', (array) wp_unslash($_POST['coweb_bundle_qty'] ?? []));
        $rows  = [];
        $skipped = [];
        foreach ($ids as $i => $pid) {
            if ($pid <= 0 || $pid === $post_id) {
                continue; // empty row, or the bundle itself
            }
            $component = wc_get_product($pid);
            if (!$component instanceof \WC_Product || $component->is_type(Contents::TYPE)) {
                continue; // a bundle never holds another bundle
            }
            if ($component->is_type('variable')) {
                $vid       = $vars[$i] ?? 0;
                $variation = $vid > 0 ? wc_get_product($vid) : null;
                if (!$variation instanceof \WC_Product_Variation || $variation->get_parent_id() !== $pid) {
                    $skipped[] = self::label($component); // sold only through one of its variations
                    continue;
                }
                $pid = $vid;
            }
            $rows[] = ['product_id' => $pid, 'qty' => max(1, $qtys[$i] ?? 1)];
        }
        Contents::set($post_id, $rows);
        if ($skipped !== []) {
            set_transient('coweb_bundles_skipped_' . get_current_user_id(), $skipped, 120);
        }
    }

    /** After a save: rows of a variable product with no variation chosen were not kept. */
    public static function skipped_notice(): void
    {
        $key     = 'coweb_bundles_skipped_' . get_current_user_id();
        $skipped = get_transient($key);
        if (!is_array($skipped) || $skipped === []) {
            return;
        }
        delete_transient($key);
        printf(
            '<div class="notice notice-error is-dismissible"><p><strong>לא נשמרו בחבילה:</strong> %s — למוצר עם וריאציות צריך לבחור וריאציה.</p></div>',
            esc_html(implode(', ', $skipped))
        );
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
