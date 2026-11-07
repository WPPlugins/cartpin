<?php
/**
 * Runs when the plugin is deleted. Removes settings only when the shop asked for it.
 *
 * @package StickyAddToCartBar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$satcbar_options = get_option( 'satcbar_options', array() );

if ( is_array( $satcbar_options ) && ! empty( $satcbar_options['delete_data'] ) ) {
	delete_option( 'satcbar_options' );
	delete_post_meta_by_key( '_satcbar_hide' );
}
