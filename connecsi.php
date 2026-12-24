<?php
/**
 * Plugin Name:          Connecsi – Affiliate & Influencer Marketing for WooCommerce
 * Plugin URI:           https://connecsi.net/woocommerce/
 * Description:          Find creators, run affiliate deals with discount codes, and see the sales each creator brings. Connects your store to the Connecsi service.
 * Version:              0.1.4
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.5
 * WC tested up to:      11.4.1
 * Author:               Connecsi
 * Author URI:           https://connecsi.net/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          connecsi
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

define( 'CONNECSI_VERSION', '0.1.4' );
define( 'CONNECSI_FILE', __FILE__ );
define( 'CONNECSI_DIR', plugin_dir_path( __FILE__ ) );

// The Connecsi service this store talks to. A test site sets both in wp-config.php (staging); nothing else may change them.
if ( ! defined( 'CONNECSI_API_BASE' ) ) {
	define( 'CONNECSI_API_BASE', 'https://jjyyfjqirqxxqdglywfw.supabase.co/functions/v1' );
}
if ( ! defined( 'CONNECSI_APP_BASE' ) ) {
	define( 'CONNECSI_APP_BASE', 'https://app.connecsi.net' );
}

require_once CONNECSI_DIR . 'includes/class-connecsi-settings.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-signer.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-api.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-payload.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-orders.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-click.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-coupons.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-instructions.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-admin.php';
require_once CONNECSI_DIR . 'includes/class-connecsi-privacy.php';

// HPOS (custom order tables) and the block cart/checkout: the plugin reads orders only through wc_get_order() and adds nothing
// to the cart or checkout (it only saves a consented creator-link click ID on a new order, as order meta).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		// Translations come from translate.wordpress.org (text domain "connecsi"); no load_plugin_textdomain needed since WP 4.6.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return; // "Requires Plugins" normally prevents this; without WooCommerce the plugin does nothing.
		}
		Connecsi_Orders::init();
		Connecsi_Click::init();
		Connecsi_Instructions::init();
		Connecsi_Admin::init();
		Connecsi_Privacy::init();
	}
);

// Deactivate = pause: sending stops (the plugin is not loaded) and Connecsi shows "store paused". Reactivate = resume.
register_deactivation_hook( __FILE__, array( 'Connecsi_Api', 'notify_paused' ) );
register_activation_hook( __FILE__, array( 'Connecsi_Api', 'notify_resumed' ) );
