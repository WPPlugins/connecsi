<?php
/**
 * Plan W3: each paid order and each refund is sent to Connecsi within minutes, in the background (WooCommerce's own
 * Action Scheduler), never during checkout. A failed send is retried a few times; Connecsi's hourly read of the store is
 * the backup, and Connecsi records each order once however often it arrives.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order and refund hooks.
 */
final class Connecsi_Orders {
	const HOOK    = 'connecsi_push';
	const GROUP   = 'connecsi';
	const RETRIES = array( 300, 900, 3600, 10800 );

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status' ), 20, 3 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 20, 2 );
		add_action( self::HOOK, array( __CLASS__, 'push' ), 10, 3 );
	}

	/**
	 * @param int    $order_id Order id.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status( $order_id, $from, $to ) {
		if ( in_array( $to, Connecsi_Payload::PAID, true ) ) {
			self::queue( 'purchase', (int) $order_id, 0 );
		}
	}

	/**
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 */
	public static function on_refund( $order_id, $refund_id ) {
		self::queue( 'refund', (int) $order_id, (int) $refund_id );
	}

	/**
	 * @param string $kind      purchase | refund.
	 * @param int    $order_id  Order id.
	 * @param int    $refund_id Refund id (0 for a purchase).
	 */
	private static function queue( $kind, $order_id, $refund_id ) {
		if ( ! Connecsi_Settings::is_connected() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$args = array( $kind, $order_id, $refund_id );
		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		}
	}

	/**
	 * Action Scheduler job: build the record (allow-list only) and send it.
	 *
	 * @param string $kind      purchase | refund.
	 * @param int    $order_id  Order id.
	 * @param int    $refund_id Refund id.
	 * @param int    $attempt   Retry count (passed back in by the retry schedule).
	 */
	public static function push( $kind, $order_id, $refund_id, $attempt = 0 ) {
		if ( ! Connecsi_Settings::is_connected() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$record = 'refund' === $kind
			? Connecsi_Payload::refund( $order, wc_get_order( $refund_id ) )
			: Connecsi_Payload::purchase( $order, Connecsi_Settings::customer_key() );
		if ( ! $record ) {
			return;
		}
		$res = Connecsi_Api::call( 'orders', array( 'records' => array( $record ) ) );
		if ( is_wp_error( $res ) ) {
			$status = (int) ( $res->get_error_data()['status'] ?? 0 );
			// 401/403/404 = this store is not (or no longer) connected on Connecsi's side: retrying would not help.
			if ( in_array( $status, array( 401, 403, 404 ), true ) ) {
				return;
			}
			if ( $attempt < count( self::RETRIES ) && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + self::RETRIES[ $attempt ], self::HOOK, array( $kind, $order_id, $refund_id, $attempt + 1 ), self::GROUP );
			}
		}
	}
}
