<?php
/**
 * Calls from this store to Connecsi. Every call is signed with the per-store secret and goes to ONE endpoint
 * (CONNECSI_API_BASE/woo-plugin). Nothing is called before an admin clicks "Connect to Connecsi".
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Connecsi API client (WordPress HTTP API only).
 */
final class Connecsi_Api {

	/**
	 * Send one signed request.
	 *
	 * @param string $action  register | orders | disconnect | paused | resumed | uninstalled | status.
	 * @param array  $data    Body fields.
	 * @param array  $opts    secret, store_id (override the saved ones, used by register), timeout, blocking.
	 * @return array|WP_Error Decoded JSON body on 2xx.
	 */
	public static function call( $action, array $data = array(), array $opts = array() ) {
		$secret   = isset( $opts['secret'] ) ? $opts['secret'] : Connecsi_Settings::secret();
		$store_id = isset( $opts['store_id'] ) ? $opts['store_id'] : Connecsi_Settings::store_id();
		if ( '' === $secret ) {
			return new WP_Error( 'connecsi_not_connected', __( 'This store is not connected to Connecsi.', 'connecsi' ) );
		}
		$body = wp_json_encode( array_merge( array( 'action' => $action ), $data ) );
		$time = time();
		$res  = wp_remote_post(
			trailingslashit( CONNECSI_API_BASE ) . 'woo-plugin',
			array(
				'timeout'  => isset( $opts['timeout'] ) ? (int) $opts['timeout'] : 15,
				'blocking' => isset( $opts['blocking'] ) ? (bool) $opts['blocking'] : true,
				'headers'  => array(
					'Content-Type'         => 'application/json',
					'X-Connecsi-Store'     => $store_id,
					'X-Connecsi-Time'      => (string) $time,
					'X-Connecsi-Signature' => Connecsi_Signer::sign( $secret, $time, $body ),
					'X-Connecsi-Plugin'    => CONNECSI_VERSION,
				),
				'body'     => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( isset( $opts['blocking'] ) && ! $opts['blocking'] ) {
			return array();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$err = is_array( $json ) && isset( $json['error'] ) ? (string) $json['error'] : 'http_' . $code;
			return new WP_Error( 'connecsi_' . sanitize_key( $err ), $err, array( 'status' => $code ) );
		}
		return is_array( $json ) ? $json : array();
	}

	/**
	 * The facts Connecsi needs to set the store up (plan W1): name, address, country, currency, versions, and the
	 * connecting admin's email for the new account's owner. No order, customer or product data.
	 *
	 * @return array
	 */
	public static function store_facts() {
		$user = wp_get_current_user();
		return array(
			'store_url'      => untrailingslashit( home_url() ),
			'store_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'country'        => WC()->countries ? WC()->countries->get_base_country() : '',
			'currency'       => get_woocommerce_currency(),
			'owner_email'    => $user && $user->exists() ? $user->user_email : '',
			'owner_name'     => $user && $user->exists() ? $user->display_name : '',
			'wp_user'        => $user && $user->exists() ? (int) $user->ID : 0,
			'admin_url'      => admin_url( 'admin.php?page=connecsi' ),
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => CONNECSI_VERSION,
			'attribution_on' => Connecsi_Settings::attribution_on(),
			'locale'         => get_user_locale(),
		);
	}

	/**
	 * "Connect to Connecsi": a new secret, sent once to Connecsi over HTTPS and kept there as PENDING until WooCommerce's own
	 * read-only approval on THIS store comes back. Connecsi answers with the address of that approval screen. A reinstall
	 * registers again and Connecsi reconnects the same team.
	 *
	 * @return string|WP_Error The address to send the admin to.
	 */
	public static function register() {
		$secret = Connecsi_Settings::new_secret();
		$res    = self::call( 'register', array_merge( self::store_facts(), array( 'secret' => $secret ) ), array( 'secret' => $secret, 'store_id' => '' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['store_id'] ) || empty( $res['next_url'] ) ) {
			return new WP_Error( 'connecsi_bad_answer', __( 'Connecsi did not answer as expected. Please try again.', 'connecsi' ) );
		}
		Connecsi_Settings::save( (string) $res['store_id'], $secret, 'pending' );
		return (string) $res['next_url'];
	}

	/** Deactivation: tell Connecsi the store is paused (best effort; deactivation never waits on it). */
	public static function notify_paused() {
		if ( Connecsi_Settings::is_connected() ) {
			self::call( 'paused', array(), array( 'timeout' => 3, 'blocking' => false ) );
		}
	}

	/** Reactivation: tell Connecsi the store is back. */
	public static function notify_resumed() {
		if ( Connecsi_Settings::is_connected() ) {
			self::call( 'resumed', array( 'facts' => array( 'plugin_version' => CONNECSI_VERSION ) ), array( 'timeout' => 3, 'blocking' => false ) );
		}
	}
}
