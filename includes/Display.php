<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * Shows a bundle's contents wherever the customer meets the product:
 *   - product page: a "מה בחבילה" table between the short description and the
 *     add-to-cart button, plus a savings line versus buying the parts separately
 *   - shop / category cards: a "חיסכון P%" badge on the image
 *   - cart / checkout / mini-cart: a "החבילה כוללת" line under the item name
 *   - order items (checkout and admin-created): visible meta shown in the admin
 *     order screen, "my account" and every order email, plus a hidden snapshot
 *
 * CSS class names keep the `cdb-` prefix of the plugin this came from (cdbox-advisor),
 * because the CDBox theme and its chat guide map style and point at them.
 */
final class Display
{
    /** Same label the older plugin wrote, so orders from before the move still display alike. */
    public const META_LABEL    = 'החבילה כוללת';
    public const META_SNAPSHOT = '_coweb_bundle_snapshot';
    private const STYLE_HANDLE = 'coweb-bundles';

    public static function init(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_action('woocommerce_single_product_summary', [self::class, 'render_summary'], 25);
        add_action('woocommerce_before_shop_loop_item_title', [self::class, 'render_loop_badge'], 9);
        add_filter('woocommerce_post_class', [self::class, 'loop_post_class'], 10, 2);
        add_filter('woocommerce_get_item_data', [self::class, 'cart_item_data'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'checkout_line_item'], 10, 4);
        add_action('woocommerce_ajax_add_order_item_meta', [self::class, 'admin_line_item'], 10, 3);
        add_filter('woocommerce_order_item_display_meta_value', [self::class, 'display_meta_value'], 10, 2);
    }

    // ---- product page ------------------------------------------------------

    /**
     * On every front-end page: the contents list also shows in the cart, the checkout review
     * and the mini-cart widget (refreshed by AJAX, so a mid-page enqueue would miss it).
     */
    public static function enqueue(): void
    {
        self::enqueue_style();
    }

    /** Safe to call mid-page: styles enqueued after the head are printed in the footer. */
    private static function enqueue_style(): void
    {
        $file = COWEB_BUNDLES_DIR . 'assets/css/bundle.css';
        wp_enqueue_style(self::STYLE_HANDLE, COWEB_BUNDLES_URL . 'assets/css/bundle.css', [], COWEB_BUNDLES_VERSION . '.' . (string) @filemtime($file));
    }

    public static function render_summary(): void
    {
        global $product;
        if (!$product instanceof \WC_Product) {
            return;
        }
        $rows = Contents::rows($product->get_id());
        if ($rows === []) {
            return;
        }
        self::enqueue_style();
        echo self::template('bundle-contents', [ // phpcs:ignore WordPress.Security.EscapeOutput
            'rows'       => $rows,
            'components' => Contents::components_total($rows),
            'bundle'     => (float) wc_get_price_to_display($product),
            'savings'    => Contents::savings($product, $rows),
        ]);
    }

    /** Theme override first (yourtheme/coweb-bundles/NAME.php), then the plugin's own. */
    public static function template(string $name, array $ctx): string
    {
        $file = locate_template('coweb-bundles/' . $name . '.php') ?: COWEB_BUNDLES_DIR . 'templates/' . $name . '.php';
        if (!is_file($file)) {
            return '';
        }
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    // ---- shop / category cards ---------------------------------------------

    /** "חיסכון 11%" badge on the card image of a bundle that beats its parts. */
    public static function render_loop_badge(): void
    {
        global $product;
        if (!$product instanceof \WC_Product || !Contents::is_bundle($product->get_id())) {
            return;
        }
        $savings = Contents::savings($product);
        if ($savings['percent'] <= 0) {
            return;
        }
        self::enqueue_style();
        printf('<span class="cdb-savings-badge">חיסכון %d%%</span>', (int) $savings['percent']);
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    public static function loop_post_class(array $classes, $product): array
    {
        if ($product instanceof \WC_Product && Contents::is_bundle($product->get_id())) {
            $classes[] = 'cdb-bundle-card';
        }
        return $classes;
    }

    // ---- cart --------------------------------------------------------------

    /**
     * @param array<int,array<string,mixed>> $item_data
     * @param array<string,mixed>            $cart_item
     * @return array<int,array<string,mixed>>
     */
    public static function cart_item_data(array $item_data, array $cart_item): array
    {
        $pid = (int) ($cart_item['product_id'] ?? 0);
        if (!Contents::is_bundle($pid)) {
            return $item_data;
        }
        $lines = Contents::lines($pid);
        $item_data[] = [
            'key'     => self::META_LABEL,
            'value'   => implode(', ', $lines),
            // A list, not <br>: some themes hide every <br> inside a form (the cart page).
            'display' => '<ul class="cdb-bundle-cart-list"><li>' . implode('</li><li>', array_map('esc_html', $lines)) . '</li></ul>',
        ];
        return $item_data;
    }

    // ---- orders ------------------------------------------------------------

    /** Checkout: snapshot the contents onto the order line. */
    public static function checkout_line_item(\WC_Order_Item_Product $item, string $cart_item_key, array $values, \WC_Order $order): void
    {
        self::attach($item, (int) ($values['product_id'] ?? 0));
    }

    /** Admin "add item(s)": same snapshot for manually created orders. */
    public static function admin_line_item($item_id, $item, $order): void
    {
        if ($item instanceof \WC_Order_Item_Product && self::attach($item, (int) $item->get_product_id())) {
            $item->save();
        }
    }

    private static function attach(\WC_Order_Item_Product $item, int $product_id): bool
    {
        if (!Contents::is_bundle($product_id)) {
            return false;
        }
        $rows = Contents::rows($product_id);
        $item->add_meta_data(self::META_LABEL, implode("\n", Contents::lines($product_id)), true);
        $item->add_meta_data(self::META_SNAPSHOT, array_map(static fn(array $r) => [
            'product_id' => $r['product_id'],
            'qty'        => $r['qty'],
            'name'       => $r['name'],
            'variation'  => $r['variation'],
        ], $rows), true);
        return true;
    }

    /** One row per line in the admin order screen, "my account" and emails. */
    public static function display_meta_value($value, $meta)
    {
        if (is_object($meta) && isset($meta->key) && $meta->key === self::META_LABEL) {
            return nl2br(esc_html((string) $meta->value));
        }
        return $value;
    }
}
