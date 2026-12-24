<?php
/**
 * Connecsi → this store: ONE REST route, /wp-json/connecsi/v1/instruction. It does nothing unless the request is signed
 * with this store's secret, is less than 5 minutes old and carries an id it has not seen before. What it can be asked:
 *   ping, activate, status          the connection itself
 *   code.check / create / disable / read   Connecsi's own discount codes (plan W5)
 *   store.facts                     store name, country, currency and products for Helix (plan W2): names, categories,
 *                                   prices; no customer or order detail, only a 30-day sales total
 *   disconnect                      plan W8, started on the Connecsi side
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * The instruction endpoint.
 */
final class Connecsi_Instructions {
	/** Option-name prefix of the used-instruction markers (see claim()). */
	const MARKER = 'connecsi_i_';

	public static function init() {
		Connecsi_Coupons::init();
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'connecsi/v1',
			'/instruction',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				// Server-to-server: no WordPress user. The signature IS the permission check.
				'permission_callback' => array( __CLASS__, 'authorised' ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $req The request.
	 * @return bool|WP_Error
	 */
	public static function authorised( $req ) {
		$secret = Connecsi_Settings::secret();
		$store  = Connecsi_Settings::store_id();
		if ( '' === $secret || '' === $store || ! hash_equals( $store, (string) $req->get_header( 'x_connecsi_store' ) ) ) {
			return new WP_Error( 'connecsi_unknown_store', 'Not connected.', array( 'status' => 401 ) );
		}
		$ok = Connecsi_Signer::verify( $secret, (string) $req->get_header( 'x_connecsi_time' ), (string) $req->get_header( 'x_connecsi_signature' ), $req->get_body(), time() );
		if ( ! $ok ) {
			return new WP_Error( 'connecsi_bad_signature', 'Bad signature.', array( 'status' => 401 ) );
		}
		$body = json_decode( $req->get_body(), true );
		$id   = is_array( $body ) && isset( $body['id'] ) ? (string) $body['id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $id ) ) {
			return new WP_Error( 'connecsi_bad_request', 'Missing instruction id.', array( 'status' => 400 ) );
		}
		// Accepted once: a replayed instruction (same id) inside the 5-minute window is refused, also when copies arrive at the same time.
		if ( ! self::claim( $id ) ) {
			return new WP_Error( 'connecsi_replay', 'Instruction already received.', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Marks an instruction id as used, in ONE statement: an INSERT IGNORE on the options table, whose option_name is a unique
	 * key. Of any number of concurrent requests with the same id, exactly one inserts the row (1 row affected) and every other
	 * one affects 0 rows and is refused. The same pattern as WordPress core's WP_Upgrader::create_lock(). A check-then-write
	 * (get_transient + set_transient) would let two simultaneous copies both pass the check.
	 *
	 * The row holds its expiry time and is never read through the options cache; expired rows are removed here, a few at a time.
	 *
	 * @param string $id The instruction id (already validated: 8-64 of A-Z a-z 0-9 _ -).
	 * @return bool True for the first request with this id.
	 */
	private static function claim( $id ) {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic insert-if-absent; the options API has no such call (add_option checks, then writes).
		$claimed = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
				self::MARKER . md5( $id ),
				(string) ( $now + 2 * Connecsi_Signer::WINDOW )
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- housekeeping of this plugin's own marker rows.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( option_value AS UNSIGNED ) < %d LIMIT 50",
				$wpdb->esc_like( self::MARKER ) . '%',
				$now
			)
		);
		return 1 === (int) $claimed;
	}

	/**
	 * @param WP_REST_Request $req The request (already authorised).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( $req ) {
		$body = json_decode( $req->get_body(), true );
		$kind = isset( $body['kind'] ) ? (string) $body['kind'] : '';
		$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		switch ( $kind ) {
			case 'ping':
			case 'status':
				return self::ok( self::status() );
			case 'activate':
				// Connecsi has finished the set-up (approval + account): from now on orders are sent.
				Connecsi_Settings::set_status( 'connected' );
				return self::ok( self::status() );
			case 'code.check':
				return self::ok( Connecsi_Coupons::check( (string) ( $data['code'] ?? '' ), (string) ( $data['code_id'] ?? '' ) ) );
			case 'code.create':
				$r = Connecsi_Coupons::create( (string) ( $data['code_id'] ?? '' ), isset( $data['spec'] ) && is_array( $data['spec'] ) ? $data['spec'] : array() );
				return is_wp_error( $r ) ? self::fail( $r ) : self::ok( $r );
			case 'code.disable':
				return self::ok( array( 'found' => Connecsi_Coupons::disable( (string) ( $data['code_id'] ?? '' ) ) ) );
			case 'code.read':
				$r = Connecsi_Coupons::read( (string) ( $data['code_id'] ?? '' ) );
				return $r ? self::ok( $r ) : self::fail( new WP_Error( 'not_found', 'No such code of ours.' ), 404 );
			case 'store.facts':
				return self::ok( self::facts( isset( $data['limit'] ) ? (int) $data['limit'] : 30 ) );
			case 'disconnect':
				Connecsi_Coupons::disable_all();
				Connecsi_Settings::clear();
				return self::ok( array( 'disconnected' => true ) );
		}
		return self::fail( new WP_Error( 'unknown_kind', 'Unknown instruction.' ), 400 );
	}

	/** @return array */
	private static function status() {
		return array(
			'status'         => Connecsi_Settings::status(),
			'plugin_version' => CONNECSI_VERSION,
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'attribution_on' => Connecsi_Settings::attribution_on(),
			'currency'       => get_woocommerce_currency(),
		);
	}

	/**
	 * Store facts for Helix, the same shape as the Shopify app's StoreFacts.
	 *
	 * @param int $limit Products to list (at most 100).
	 * @return array
	 */
	public static function facts( $limit ) {
		$products = array();
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => max( 1, min( 100, $limit ) ), 'orderby' => 'popularity' ) ) as $p ) {
			$cats = array();
			foreach ( wc_get_product_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) ) as $name ) {
				$cats[] = wp_specialchars_decode( $name, ENT_QUOTES );
			}
			$products[] = array(
				'id'         => (string) $p->get_id(),
				'title'      => wp_specialchars_decode( $p->get_name(), ENT_QUOTES ),
				'categories' => $cats,
				'price'      => (string) $p->get_price(),
			);
		}
		$ships_to = array();
		if ( WC()->countries ) {
			$ships_to = array_keys( WC()->countries->get_shipping_countries() );
		}
		return array(
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'country'   => WC()->countries ? WC()->countries->get_base_country() : '',
			'currency'  => get_woocommerce_currency(),
			'ships_to'  => array_slice( $ships_to, 0, 250 ),
			'products'  => $products,
			'sales_30d' => self::sales_30d(),
		);
	}

	/** @return string The total of paid orders in the last 30 days (one number; no order is listed). */
	private static function sales_30d() {
		$ids   = wc_get_orders(
			array(
				'status'       => Connecsi_Payload::PAID,
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
				'limit'        => 2000,
				'return'       => 'ids',
				'type'         => 'shop_order',
			)
		);
		$total = 0.0;
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( $o ) {
				$total += (float) $o->get_total() - (float) $o->get_total_refunded();
			}
		}
		return number_format( $total, 2, '.', '' );
	}

	/**
	 * @param array $data Answer.
	 * @return WP_REST_Response
	 */
	private static function ok( array $data ) {
		return new WP_REST_Response( array_merge( array( 'ok' => true ), $data ), 200 );
	}

	/**
	 * @param WP_Error $e      The error.
	 * @param int      $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function fail( WP_Error $e, $status = 422 ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => $e->get_error_code(), 'message' => $e->get_error_message() ), $status );
	}
}
