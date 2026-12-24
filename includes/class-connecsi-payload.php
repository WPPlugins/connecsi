<?php
/**
 * What leaves the store about an order (plan W3), built field by field from an allow-list. ONLY: order or refund number,
 * dates, amounts (total, tax, shipping, discounts), the discount codes used, the creator-link click ID the shopper consented to
 * (0.1.2, Connecsi_Click), WooCommerce's order attribution
 * (source type, source, medium, campaign, content, referrer site, landing address) and, for a registered buyer, a scrambled
 * customer reference (Mohit 12 Dec): HMAC-SHA256 of WooCommerce's customer number with a key that never leaves the store, so the
 * number itself is never sent and Connecsi cannot turn the reference back into it (guest orders have none). No name, email,
 * address, phone, IP address, browser or device detail, customer note or line item is ever read into the payload.
 *
 * The landing address keeps only its path and the parameters the matching needs (cnx_cid, utm_*); every other query
 * parameter is dropped here, inside the store, before anything is sent. The referrer keeps only its host.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure mapping from a WooCommerce order to the payload.
 */
final class Connecsi_Payload {
	const PAID     = array( 'processing', 'completed', 'refunded' );
	const ATTR     = '_wc_order_attribution_';
	const ATTR_KEYS = array( 'source_type', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content' );
	const KEEP_QUERY = '/^(cnx_cid|utm_(source|medium|campaign|content|term|id))$/';

	/**
	 * The purchase record for a paid order, or null when the order is not paid.
	 *
	 * @param WC_Order $order        The order.
	 * @param string   $customer_key The store's customer-reference key (Connecsi_Settings::customer_key()).
	 * @return array|null
	 */
	public static function purchase( $order, $customer_key = '' ) {
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund || ! in_array( $order->get_status(), self::PAID, true ) ) {
			return null;
		}
		return array(
			'type'               => 'purchase',
			'order_id'           => (string) $order->get_id(),
			'order_number'       => (string) $order->get_order_number(),
			'status'             => $order->get_status(),
			'currency'           => $order->get_currency(),
			'created_at'         => self::date( $order->get_date_created() ),
			'paid_at'            => self::date( $order->get_date_paid() ),
			'modified_at'        => self::date( $order->get_date_modified() ),
			'total'              => self::money( $order->get_total() ),
			'total_tax'          => self::money( $order->get_total_tax() ),
			'shipping_total'     => self::money( $order->get_shipping_total() ),
			'shipping_tax'       => self::money( $order->get_shipping_tax() ),
			'discount_total'     => self::money( $order->get_discount_total() ),
			'prices_include_tax' => (bool) $order->get_prices_include_tax(),
			'codes'              => self::codes( $order ),
			'attribution'        => self::attribution( $order ),
			'customer_ref'       => self::customer_ref( (int) $order->get_customer_id(), $customer_key ),
		);
	}

	/**
	 * The scrambled customer reference: 64 hex, or null for a guest (or without a key).
	 *
	 * @param int    $customer_id  WooCommerce's customer number (0 = guest).
	 * @param string $customer_key The store-only key.
	 * @return string|null
	 */
	public static function customer_ref( $customer_id, $customer_key ) {
		if ( $customer_id <= 0 || ! preg_match( '/^[0-9a-f]{64}$/', (string) $customer_key ) ) {
			return null;
		}
		return hash_hmac( 'sha256', 'customer:' . $customer_id, $customer_key );
	}

	/**
	 * One refund on an order.
	 *
	 * @param WC_Order        $order  The parent order.
	 * @param WC_Order_Refund $refund The refund.
	 * @return array|null
	 */
	public static function refund( $order, $refund ) {
		if ( ! $order instanceof WC_Order || ! $refund instanceof WC_Order_Refund ) {
			return null;
		}
		return array(
			'type'         => 'refund',
			'order_id'     => (string) $order->get_id(),
			'order_number' => (string) $order->get_order_number(),
			'refund_id'    => (string) $refund->get_id(),
			'currency'     => $order->get_currency(),
			'refunded_at'  => self::date( $refund->get_date_created() ),
			// WooCommerce stores a refund's amount as a positive number; tax and shipping parts let Connecsi scale it.
			'amount'       => self::money( $refund->get_amount() ),
			'refund_tax'   => self::money( abs( (float) $refund->get_total_tax() ) ),
			'refund_shipping' => self::money( abs( (float) $refund->get_shipping_total() ) ),
			'order_total'  => self::money( $order->get_total() ),
			'order_tax'    => self::money( $order->get_total_tax() ),
			'order_shipping' => self::money( $order->get_shipping_total() ),
		);
	}

	/**
	 * @param WC_Order $order The order.
	 * @return string[] Coupon codes, lower-case as WooCommerce stores them, at most 20.
	 */
	public static function codes( $order ) {
		$out = array();
		foreach ( $order->get_coupon_codes() as $code ) {
			$code = trim( (string) $code );
			if ( '' !== $code ) {
				$out[] = substr( $code, 0, 100 );
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 20 );
	}

	/**
	 * WooCommerce's own order attribution, reduced (plan W4). Empty when the store has attribution switched off.
	 *
	 * @param WC_Order $order The order.
	 * @return array
	 */
	public static function attribution( $order ) {
		$out = array();
		foreach ( self::ATTR_KEYS as $k ) {
			$v = (string) $order->get_meta( self::ATTR . $k );
			if ( '' !== $v && '(none)' !== $v ) {
				$out[ $k ] = substr( sanitize_text_field( $v ), 0, 200 );
			}
		}
		$landing = self::landing( (string) $order->get_meta( self::ATTR . 'session_entry' ) );
		if ( '' !== $landing ) {
			$out['landing'] = $landing;
		}
		// The click ID saved at checkout after the shopper's consent (Connecsi_Click); WooCommerce's attribution is the fallback.
		$click = (string) $order->get_meta( '_connecsi_click_id' );
		if ( preg_match( '/^cnx_[0-9a-f]{24}$/', $click ) ) {
			$out['click_id'] = $click;
		}
		$ref = (string) $order->get_meta( self::ATTR . 'referrer' );
		$host = '' !== $ref ? wp_parse_url( $ref, PHP_URL_HOST ) : '';
		if ( $host ) {
			$out['referrer_host'] = strtolower( substr( $host, 0, 200 ) );
		}
		return $out;
	}

	/**
	 * A landing address with only its path and the matching parameters.
	 *
	 * @param string $url The session entry (landing page) WooCommerce recorded.
	 * @return string
	 */
	public static function landing( $url ) {
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$keep = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			foreach ( $q as $k => $v ) {
				if ( is_string( $v ) && preg_match( self::KEEP_QUERY, (string) $k ) ) {
					$keep[ $k ] = substr( $v, 0, 200 );
				}
			}
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$out  = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . strtolower( $parts['host'] ) . $path;
		return substr( $keep ? $out . '?' . http_build_query( $keep ) : $out, 0, 500 );
	}

	/**
	 * @param WC_DateTime|null $d A WooCommerce date.
	 * @return string|null ISO 8601 in UTC.
	 */
	private static function date( $d ) {
		return $d ? gmdate( 'Y-m-d\TH:i:s\Z', $d->getTimestamp() ) : null;
	}

	/**
	 * @param mixed $v An amount.
	 * @return string Two decimals, dot separator.
	 */
	private static function money( $v ) {
		return number_format( (float) $v, 2, '.', '' );
	}
}
