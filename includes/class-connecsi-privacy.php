<?php
/**
 * Suggested text for the store's privacy policy (Settings › Privacy › Policy Guide), plan W9. The store owner decides
 * whether to use it; WordPress shows it in its own policy guide.
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy policy guide text.
 */
final class Connecsi_Privacy {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for stores connected to Connecsi:', 'connecsi' ) . '</p>';
		$text .= '<p>' . esc_html__( 'We work with creators through Connecsi (connecsi.net) to promote our products. When you place an order, we send Connecsi the order number, dates and amounts (including tax, shipping and discounts), any discount code you used, and where your visit came from (for example the creator link you followed). If you arrive through a creator\'s Connecsi link and accept marketing cookies, we keep a random click number in a cookie on this site (connecsi_click, up to 180 days) and save it with your order, so the creator can be credited; it does not identify you. If you have an account with us, we also send a scrambled reference made from your customer number with a key that stays on our store, so Connecsi can recognise a returning customer without knowing who you are. We do not send your name, email address, postal address, phone number, IP address or browser details. Connecsi uses this only to show us and the creator which sales the creator brought, and to work out the creator\'s commission.', 'connecsi' ) . '</p>';
		$text .= '<p>' . sprintf(
			/* translators: %s: link to the Connecsi privacy policy */
			esc_html__( 'Connecsi\'s privacy policy: %s', 'connecsi' ),
			'<a href="https://connecsi.net/privacy/">https://connecsi.net/privacy/</a>'
		) . '</p>';
		wp_add_privacy_policy_content( 'Connecsi', wp_kses_post( $text ) );
	}
}
