<?php
/**
 * Plan W5: discount codes Connecsi manages (a creator's sales code, or a one-time gift code). They are created and
 * switched off ONLY on Connecsi's signed instruction, and only codes this plugin created are ever touched: each carries
 * the meta _connecsi_code_id. A store owner's own coupons are never read, changed or switched off.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coupon management through WooCommerce's own WC_Coupon (no direct database writes).
 */
final class Connecsi_Coupons {
	const TAG       = '_connecsi_code_id';
	const START_HOOK = 'connecsi_coupon_start';

	public static function init() {
		add_action( self::START_HOOK, array( __CLASS__, 'start' ), 10, 1 );
	}

	/**
	 * Is the code free to use? Taken by the owner's own coupon = not available (Connecsi asks for another).
	 *
	 * @param string $code    The code text.
	 * @param string $code_id Connecsi's id (a code that is already ours with this id counts as available).
	 * @return array{available: bool, ours: bool}
	 */
	public static function check( $code, $code_id = '' ) {
		$id = wc_get_coupon_id_by_code( wc_format_coupon_code( $code ) );
		if ( ! $id ) {
			return array( 'available' => true, 'ours' => false );
		}
		$tag = (string) get_post_meta( $id, self::TAG, true );
		return array( 'available' => '' !== $code_id && $tag === $code_id, 'ours' => '' !== $tag );
	}

	/**
	 * Create (or, for the same Connecsi id, update) a code.
	 *
	 * @param string $code_id Connecsi's id for the code.
	 * @param array  $spec    code, title, value {type: pct|fixed|free_shipping, amount}, product_ids[], min_order,
	 *                        usage_limit, once_per_customer, starts_at, ends_at (ISO 8601).
	 * @return array|WP_Error {coupon_id, status}
	 */
	public static function create( $code_id, array $spec ) {
		$code_id = sanitize_text_field( $code_id );
		$code    = wc_format_coupon_code( isset( $spec['code'] ) ? (string) $spec['code'] : '' );
		if ( '' === $code_id || '' === $code || strlen( $code ) > 100 ) {
			return new WP_Error( 'bad_request', 'code and code_id are required' );
		}
		$existing = self::find( $code_id );
		$check    = self::check( $code, $code_id );
		if ( ! $existing && ! $check['available'] ) {
			return new WP_Error( 'code_taken', 'This code is already used by another coupon in the store.' );
		}
		$value  = isset( $spec['value'] ) && is_array( $spec['value'] ) ? $spec['value'] : array();
		$type   = isset( $value['type'] ) ? (string) $value['type'] : '';
		$amount = isset( $value['amount'] ) ? (float) $value['amount'] : 0.0;
		if ( ! in_array( $type, array( 'pct', 'fixed', 'free_shipping' ), true ) || $amount < 0 || ( 'pct' === $type && $amount > 100 ) ) {
			return new WP_Error( 'bad_request', 'value must be pct 0-100, fixed >= 0 or free_shipping' );
		}

		$c = new WC_Coupon( $existing ? $existing : 0 );
		$c->set_code( $code );
		$c->set_description( sprintf( /* translators: %s: what the code is for, e.g. "creator · campaign" */ __( 'Created by Connecsi: %s', 'connecsi' ), sanitize_text_field( isset( $spec['title'] ) ? (string) $spec['title'] : '' ) ) );
		$c->set_discount_type( 'pct' === $type ? 'percent' : 'fixed_cart' );
		$c->set_amount( 'free_shipping' === $type ? 0 : $amount );
		$c->set_free_shipping( 'free_shipping' === $type );
		$c->set_product_ids( array_values( array_filter( array_map( 'absint', isset( $spec['product_ids'] ) ? (array) $spec['product_ids'] : array() ) ) ) );
		$c->set_minimum_amount( isset( $spec['min_order'] ) ? (float) $spec['min_order'] : '' );
		$c->set_usage_limit( isset( $spec['usage_limit'] ) ? absint( $spec['usage_limit'] ) : 0 );
		$c->set_usage_limit_per_user( ! empty( $spec['once_per_customer'] ) ? 1 : 0 );
		$c->set_individual_use( false );
		$c->set_date_expires( ! empty( $spec['ends_at'] ) ? strtotime( (string) $spec['ends_at'] ) : null );
		$c->update_meta_data( self::TAG, $code_id );
		// A code Connecsi switched off (store disconnected) and now asks for again: it is on again (read() and start() go by this mark).
		$c->delete_meta_data( '_connecsi_disabled' );
		$starts = ! empty( $spec['starts_at'] ) ? strtotime( (string) $spec['starts_at'] ) : 0;
		// WooCommerce coupons have no start date: a code that starts later stays a draft until then.
		$c->set_status( $starts > time() ? 'draft' : 'publish' );
		$id = $c->save();
		if ( ! $id ) {
			return new WP_Error( 'store_error', 'The coupon could not be saved.' );
		}
		if ( $starts > time() && function_exists( 'as_schedule_single_action' ) ) {
			as_unschedule_all_actions( self::START_HOOK, array( $code_id ), Connecsi_Orders::GROUP );
			as_schedule_single_action( $starts, self::START_HOOK, array( $code_id ), Connecsi_Orders::GROUP );
		}
		return array( 'coupon_id' => (string) $id, 'status' => $starts > time() ? 'scheduled' : 'active' );
	}

	/**
	 * A code that was scheduled to start: publish it now (if Connecsi has not switched it off meanwhile).
	 *
	 * @param string $code_id Connecsi's id.
	 */
	public static function start( $code_id ) {
		$id = self::find( $code_id );
		if ( $id && 'draft' === get_post_status( $id ) && ! get_post_meta( $id, '_connecsi_disabled', true ) ) {
			$c = new WC_Coupon( $id );
			$c->set_status( 'publish' );
			$c->save();
		}
	}

	/**
	 * Switch a code off (it stays in the store as a draft, so its history is kept).
	 *
	 * @param string $code_id Connecsi's id.
	 * @return bool true when a code of ours was found (already off counts).
	 */
	public static function disable( $code_id ) {
		$id = self::find( $code_id );
		if ( ! $id ) {
			return false;
		}
		$c = new WC_Coupon( $id );
		$c->update_meta_data( '_connecsi_disabled', time() );
		$c->set_status( 'draft' );
		$c->save();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::START_HOOK, array( $code_id ), Connecsi_Orders::GROUP );
		}
		return true;
	}

	/**
	 * @param string $code_id Connecsi's id.
	 * @return array|null {status: active|scheduled|disabled, code, usage_count}
	 */
	public static function read( $code_id ) {
		$id = self::find( $code_id );
		if ( ! $id ) {
			return null;
		}
		$c      = new WC_Coupon( $id );
		$status = get_post_meta( $id, '_connecsi_disabled', true ) ? 'disabled' : ( 'publish' === $c->get_status() ? 'active' : 'scheduled' );
		return array( 'status' => $status, 'code' => $c->get_code(), 'usage_count' => (int) $c->get_usage_count() );
	}

	/** Switch off every code this plugin created (disconnect, uninstall). */
	public static function disable_all() {
		foreach ( self::ours() as $id ) {
			self::disable( (string) get_post_meta( $id, self::TAG, true ) );
		}
	}

	/** @return int[] Ids of the coupons this plugin created. */
	public static function ours() {
		return get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
				'meta_key'       => self::TAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only our own codes, a handful per store.
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);
	}

	/**
	 * @param string $code_id Connecsi's id.
	 * @return int Coupon id, 0 when none of ours carries it.
	 */
	private static function find( $code_id ) {
		if ( '' === (string) $code_id ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
				'meta_key'       => self::TAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => (string) $code_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}
}
