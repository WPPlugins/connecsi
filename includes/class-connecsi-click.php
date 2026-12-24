<?php
/**
 * The creator-link click ID (Mohit, 19 Dec 2026). A shopper who arrives through a creator's Connecsi link carries
 * utm_source=connecsi and utm_content=<click ID> in the address. The plugin keeps that click ID in a first-party cookie on
 * this store's own domain, ONLY after the shopper has accepted marketing cookies on the store's cookie banner (read through the
 * WP Consent API; without a consent plugin that supports it, no cookie is ever set). At checkout the click ID is saved on the
 * order, and sent with it. A sale with a creator's discount code still goes to that creator; the click credits a sale only when
 * no creator code is on the order, and only inside the deal's click window (Connecsi decides, not the store).
 *
 * The cookie holds only a random click ID (it names a click, not a person). Last click wins: a new creator link replaces it.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Click ID: kept after consent, saved on the order.
 */
final class Connecsi_Click {
	const COOKIE  = 'connecsi_click';
	const META    = '_connecsi_click_id';
	const PATTERN = '/^cnx_[0-9a-f]{24}$/';
	// The longest click window a deal can have; Connecsi applies the deal's own window (default 30 days) to each order.
	const DAYS = 180;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'script' ) );
		// Classic and block checkout, each after the order exists.
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'save' ) );
		// Tell the WP Consent API which cookie this is and that the plugin waits for consent.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( CONNECSI_FILE ), '__return_true' );
		add_action( 'init', array( __CLASS__, 'cookie_info' ) );
	}

	/**
	 * A valid click ID, lower case, or ''.
	 *
	 * @param mixed $v A value from an address or a cookie.
	 * @return string
	 */
	public static function valid( $v ) {
		$v = is_string( $v ) ? strtolower( trim( $v ) ) : '';
		return preg_match( self::PATTERN, $v ) ? $v : '';
	}

	/**
	 * Whether the shopper ACCEPTED marketing cookies on the store's banner. Stricter than wp_has_consent() alone, which answers
	 * yes when no banner manages consent, and in opt-out regions before the shopper chose: here only an explicit "allow" counts.
	 * No consent plugin = no.
	 *
	 * @return bool
	 */
	public static function consented() {
		if ( ! function_exists( 'wp_has_consent' ) || ! class_exists( 'WP_Consent_API' ) || ! wp_has_consent( 'marketing', plugin_basename( CONNECSI_FILE ) ) ) {
			return false;
		}
		$name = WP_Consent_API::$config->consent_cookie_prefix() . '_marketing';
		return isset( $_COOKIE[ $name ] ) && 'allow' === sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
	}

	/**
	 * The small storefront script. It runs in the browser, so a cached page still works; it does nothing unless the address
	 * carries a Connecsi creator link's own tags. It depends on the WP Consent API's own script, so without that plugin it is
	 * not added at all (adding it with a missing dependency makes WordPress log a notice on every storefront page).
	 */
	public static function script() {
		if ( is_admin() || ! function_exists( 'wp_has_consent' ) ) {
			return;
		}
		wp_register_script( 'connecsi-click', plugins_url( 'assets/click.js', CONNECSI_FILE ), array( 'wp-consent-api' ), CONNECSI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'connecsi-click', 'window.connecsiClick = ' . wp_json_encode( array( 'name' => self::COOKIE, 'days' => self::DAYS ) ) . ';', 'before' );
		wp_enqueue_script( 'connecsi-click' );
	}

	/**
	 * Save the click ID on a new order, if the shopper still consents and the cookie holds a valid one.
	 *
	 * @param WC_Order $order The order just created.
	 */
	public static function save( $order ) {
		if ( ! $order instanceof WC_Order || ! self::consented() || ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}
		$id = self::valid( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		if ( '' !== $id ) {
			$order->update_meta_data( self::META, $id );
			$order->save_meta_data();
		}
	}

	/**
	 * The cookie, described for consent plugins that list cookies (WP Consent API).
	 */
	public static function cookie_info() {
		if ( function_exists( 'wp_add_cookie_info' ) ) {
			wp_add_cookie_info(
				self::COOKIE,
				'Connecsi',
				'marketing',
				/* translators: %d: number of days */
				sprintf( __( '%d days', 'connecsi' ), self::DAYS ),
				__( 'Remembers which creator link brought the visit, so the creator can be credited for a sale.', 'connecsi' ),
				'',
				false,
				false
			);
		}
	}
}
