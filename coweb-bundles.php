<?php
/**
 * Plugin Name: CoWeb Bundles — חבילות מוצרים
 * Description: מוצר שהוא חבילה של מוצרים אחרים (גם וריאציות): רשימת התכולה במסך המוצר, טבלת "מה בחבילה" עם החיסכון בעמוד המוצר, תג חיסכון בקטגוריה, התכולה בסל ובהזמנה, ואזהרה כשהחבילה יקרה מהרכיבים שלה.
 * Version:     1.1.0
 * Author:      Coweb
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: coweb-bundles
 */

defined( 'ABSPATH' ) || exit;

define( 'COWEB_BUNDLES_VERSION', '1.1.0' );
define( 'COWEB_BUNDLES_DIR', plugin_dir_path( __FILE__ ) );
define( 'COWEB_BUNDLES_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Coweb\\Bundles\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$file = COWEB_BUNDLES_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\Coweb\Bundles\ProductType::init();
		\Coweb\Bundles\Display::init();
		if ( is_admin() ) {
			\Coweb\Bundles\Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\Coweb\Bundles\Cli::register();
		}
	}
);
