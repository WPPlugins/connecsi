<?php
/**
 * Uninstall = Disconnect (plan W8): the Connecsi codes are switched off, Connecsi is told (it deletes its read-only key
 * and stops), and every setting this plugin stored is removed. Sales already imported stay in Connecsi; the store owner
 * can delete them from Connecsi. On a multisite network this runs for every site.
 *
 * Left on purpose: the switched-off codes themselves (drafts, so the store keeps their order history; they carry the meta
 * _connecsi_code_id / _connecsi_disabled).
 *
 * @package Connecsi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'CONNECSI_API_BASE' ) ) {
	define( 'CONNECSI_API_BASE', 'https://jjyyfjqirqxxqdglywfw.supabase.co/functions/v1' );
}
if ( ! defined( 'CONNECSI_VERSION' ) ) {
	define( 'CONNECSI_VERSION', '0.1.4' );
}
require_once __DIR__ . '/includes/class-connecsi-settings.php';
require_once __DIR__ . '/includes/class-connecsi-signer.php';
require_once __DIR__ . '/includes/class-connecsi-api.php';

/**
 * Remove everything this plugin stored on the current site.
 */
function connecsi_uninstall_site() {
	if ( '' !== Connecsi_Settings::secret() ) {
		Connecsi_Api::call( 'uninstalled', array(), array( 'timeout' => 5 ) );
	}

	// Switch off our own codes only (tagged); the store's own coupons are never touched.
	$connecsi_ids = get_posts(
		array(
			'post_type'      => 'shop_coupon',
			'post_status'    => 'any',
			'meta_key'       => '_connecsi_code_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only this plugin's own codes.
			'fields'         => 'ids',
			'posts_per_page' => -1,
		)
	);
	foreach ( $connecsi_ids as $connecsi_id ) {
		wp_update_post(
			array(
				'ID'          => $connecsi_id,
				'post_status' => 'draft',
			)
		);
		update_post_meta( $connecsi_id, '_connecsi_disabled', time() );
	}

	Connecsi_Settings::clear();
	delete_option( Connecsi_Settings::CUSTOMER_KEY );

	// The used-instruction markers (options connecsi_i_*, at most 10 minutes old; see Connecsi_Instructions::claim()).
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes this plugin's own rows on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'connecsi_i_' ) . '%' ) );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'connecsi' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $connecsi_site_id ) {
		switch_to_blog( $connecsi_site_id );
		connecsi_uninstall_site();
		restore_current_blog();
	}
} else {
	connecsi_uninstall_site();
}
