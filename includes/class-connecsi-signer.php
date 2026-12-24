<?php
/**
 * Signing, both directions: HMAC-SHA256 over "<unix time>\n<raw body>" with the per-store secret.
 * Headers: X-Connecsi-Store (the store id), X-Connecsi-Time, X-Connecsi-Signature ("v1=<hex>").
 * A message older or newer than 5 minutes is refused; Connecsi's instructions also carry a unique id that is accepted once.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure functions: no WordPress state, so the tests can call them directly.
 */
final class Connecsi_Signer {
	const WINDOW = 300;

	/**
	 * @param string $secret Per-store secret.
	 * @param int    $time   Unix time.
	 * @param string $body   The exact bytes sent.
	 * @return string "v1=<hex>"
	 */
	public static function sign( $secret, $time, $body ) {
		return 'v1=' . hash_hmac( 'sha256', $time . "\n" . $body, $secret );
	}

	/**
	 * @param string $secret    Per-store secret.
	 * @param string $time      The X-Connecsi-Time header.
	 * @param string $signature The X-Connecsi-Signature header.
	 * @param string $body      The raw body received.
	 * @param int    $now       Unix time now.
	 * @return bool
	 */
	public static function verify( $secret, $time, $signature, $body, $now ) {
		if ( '' === $secret || ! preg_match( '/^\d{9,11}$/', (string) $time ) ) {
			return false;
		}
		if ( abs( $now - (int) $time ) > self::WINDOW ) {
			return false;
		}
		return hash_equals( self::sign( $secret, (int) $time, $body ), (string) $signature );
	}
}
