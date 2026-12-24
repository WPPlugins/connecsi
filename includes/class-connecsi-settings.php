<?php
/**
 * The plugin's own settings: the store id Connecsi gave it, the per-store secret and the connection state.
 * Nothing here is sent anywhere by itself.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings stored in wp_options (never autoloaded).
 */
final class Connecsi_Settings {
	const STORE_ID = 'connecsi_store_id';
	const SECRET   = 'connecsi_store_secret';
	const STATUS   = 'connecsi_status';   // '' (never connected) | 'pending' (approval not finished) | 'connected'.
	const DISMISSED = 'connecsi_dismissed_notices';
	// The key for the scrambled customer reference (plan W3, Mohit 12 Dec). Made once, NEVER leaves this store (Connecsi cannot
	// turn a reference back into a customer number), kept across disconnect/reconnect so returning customers stay recognised;
	// removed only on uninstall.
	const CUSTOMER_KEY = 'connecsi_customer_key';

	/** @return string */
	public static function store_id() {
		return (string) get_option( self::STORE_ID, '' );
	}

	/** @return string */
	public static function secret() {
		return (string) get_option( self::SECRET, '' );
	}

	/** @return string */
	public static function status() {
		return (string) get_option( self::STATUS, '' );
	}

	/** @return bool */
	public static function is_connected() {
		return 'connected' === self::status() && '' !== self::store_id() && '' !== self::secret();
	}

	/**
	 * A new 256-bit secret. Kept on this store and on Connecsi only; it signs every message in both directions.
	 *
	 * @return string 64 hex characters.
	 */
	public static function new_secret() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * @param string $store_id Connecsi's id for this store.
	 * @param string $secret   The per-store secret.
	 * @param string $status   pending | connected.
	 */
	public static function save( $store_id, $secret, $status ) {
		update_option( self::STORE_ID, sanitize_text_field( $store_id ), false );
		update_option( self::SECRET, preg_replace( '/[^a-f0-9]/', '', $secret ), false );
		update_option( self::STATUS, in_array( $status, array( 'pending', 'connected' ), true ) ? $status : '', false );
	}

	/** @param string $status pending | connected. */
	public static function set_status( $status ) {
		update_option( self::STATUS, in_array( $status, array( 'pending', 'connected' ), true ) ? $status : '', false );
	}

	/** @return string 64 hex characters, created on first use. */
	public static function customer_key() {
		$k = (string) get_option( self::CUSTOMER_KEY, '' );
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $k ) ) {
			$k = bin2hex( random_bytes( 32 ) );
			update_option( self::CUSTOMER_KEY, $k, false );
		}
		return $k;
	}

	/** Forget the connection (disconnect). The customer key stays (see CUSTOMER_KEY); uninstall removes it too. */
	public static function clear() {
		delete_option( self::STORE_ID );
		delete_option( self::SECRET );
		delete_option( self::STATUS );
		delete_option( self::DISMISSED );
	}

	/**
	 * Is WooCommerce's own order attribution on? Without it, link tracking cannot work and only codes match (plan W4).
	 *
	 * @return bool
	 */
	public static function attribution_on() {
		return 'yes' === get_option( 'woocommerce_feature_order_attribution_enabled', 'yes' );
	}
}
