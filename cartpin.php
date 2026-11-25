<?php
/**
 * Plugin Name:          CartPin – Sticky Add to Cart Bar for WooCommerce
 * Plugin URI:           https://wordpress.org/plugins/cartpin/
 * Description:          Keeps the WooCommerce Add to cart button on screen. A slim bar with the product, price and button slides in when shoppers scroll past the real button.
 * Version:              1.0.4
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Plugin Nest
 * Author URI:           https://profiles.wordpress.org/pluginnest/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          cartpin
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package StickyAddToCartBar
 */

defined( 'ABSPATH' ) || exit;

define( 'SATCBAR_VERSION', '1.0.4' );
define( 'SATCBAR_FILE', __FILE__ );
define( 'SATCBAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SATCBAR_URL', plugin_dir_url( __FILE__ ) );

require_once SATCBAR_DIR . 'includes/class-plugin.php';

// Tell WooCommerce we work with its order tables (HPOS) and with the block cart and checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SATCBAR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SATCBAR_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'StickyAddToCartBar\Plugin', 'instance' ) );
