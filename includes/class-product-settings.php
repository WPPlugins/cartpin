<?php
/**
 * Per-product switch on the product edit screen.
 *
 * @package StickyAddToCartBar
 */

namespace StickyAddToCartBar;

defined( 'ABSPATH' ) || exit;

/**
 * "Hide the sticky bar on this product" checkbox (Product data → Advanced).
 */
class Product_Settings {

	/**
	 * Product meta key.
	 */
	const META = '_satcbar_hide';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_advanced', array( __CLASS__, 'field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
	}

	/**
	 * Whether the shop hid the bar on a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function is_hidden( $product ) {
		return 'yes' === $product->get_meta( self::META );
	}

	/**
	 * Prints the checkbox.
	 */
	public static function field() {
		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => self::META,
				'label'       => __( 'Sticky add to cart bar', 'cartpin' ),
				'description' => __( 'Hide the sticky bar on this product', 'cartpin' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Saves the checkbox (WooCommerce checks the nonce and rights before this runs).
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public static function save( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the product form nonce.
		$hide = isset( $_POST[ self::META ] ) && 'yes' === sanitize_key( wp_unslash( $_POST[ self::META ] ) );
		if ( $hide ) {
			$product->update_meta_data( self::META, 'yes' );
		} else {
			$product->delete_meta_data( self::META );
		}
	}
}
