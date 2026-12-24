<?php
/**
 * The Connecsi menu in WP admin (plan W1, W2, W8).
 *   Not connected: what Connecsi is, exactly what will be sent, and one button "Connect to Connecsi". Nothing is sent
 *                  to Connecsi before that button is pressed.
 *   Pending:       the approval or account step is not finished; "Check again" or "Start again".
 *   Connected:     a plain WordPress page: the connection status and links that open Connecsi (app.connecsi.net) in a new
 *                  tab, where the store owner signs in. Nothing from Connecsi is embedded in WP admin (no frame; 0.1.3,
 *                  WordPress.org review 21 Dec 2026). Disconnect at the bottom.
 * Seeing the page needs manage_woocommerce; connecting and disconnecting need manage_options (admins only).
 *
 * @package Connecsi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin pages and form handlers.
 */
final class Connecsi_Admin {
	const SLUG       = 'connecsi';
	const CAP_VIEW   = 'manage_woocommerce';
	const CAP_MANAGE = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_connecsi_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_connecsi_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_connecsi_resend', array( __CLASS__, 'resend' ) );
		add_action( 'admin_post_connecsi_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'attribution_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		add_menu_page( __( 'Connecsi', 'connecsi' ), __( 'Connecsi', 'connecsi' ), self::CAP_VIEW, self::SLUG, array( __CLASS__, 'page' ), 'dashicons-groups', 56 );
	}

	/** @param string $hook The admin page hook. */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'connecsi-admin', plugins_url( 'assets/admin.css', CONNECSI_FILE ), array(), CONNECSI_VERSION );
	}

	/** The one page: what it shows depends on the connection state. */
	public static function page() {
		if ( ! current_user_can( self::CAP_VIEW ) ) {
			wp_die( esc_html__( 'You do not have permission to see this page.', 'connecsi' ) );
		}
		// Back from Connecsi's set-up: ask Connecsi whether the store is connected now (signed, read-only).
		$pending_info = array();
		if ( 'pending' === Connecsi_Settings::status() ) {
			// Ask Connecsi where the set-up stands (signed, read-only): connected, approved (waiting for the emailed link), or not yet.
			$s = Connecsi_Api::call( 'status' );
			if ( ! is_wp_error( $s ) ) {
				if ( isset( $s['status'] ) && 'connected' === $s['status'] ) {
					Connecsi_Settings::set_status( 'connected' );
				}
				$pending_info = $s;
			}
		}
		echo '<div class="wrap connecsi-wrap">';
		self::messages();
		if ( Connecsi_Settings::is_connected() ) {
			self::connected();
		} elseif ( 'pending' === Connecsi_Settings::status() ) {
			self::pending( $pending_info );
		} else {
			self::welcome();
		}
		echo '</div>';
	}

	private static function messages() {
		$msg = isset( $_GET['connecsi_msg'] ) ? sanitize_key( wp_unslash( $_GET['connecsi_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$texts = array(
			'disconnected' => array( 'success', __( 'Your store is disconnected from Connecsi. Connecsi codes are switched off and nothing more is sent.', 'connecsi' ) ),
			'failed'       => array( 'error', __( 'Connecsi could not be reached. Please try again in a minute.', 'connecsi' ) ),
			'sent'         => array( 'success', __( 'Link sent. Check your inbox.', 'connecsi' ) ),
		);
		if ( isset( $texts[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $texts[ $msg ][0] ), esc_html( $texts[ $msg ][1] ) );
		}
	}

	private static function welcome() {
		?>
		<h1><?php esc_html_e( 'Connecsi – Influencer Marketing', 'connecsi' ); ?></h1>
		<div class="connecsi-card">
			<p><?php esc_html_e( 'Find creators with their Aura Score, plan a campaign with Helix, and run affiliate deals with discount codes. Connecsi shows the sales each creator brings.', 'connecsi' ); ?></p>
			<h2><?php esc_html_e( 'What connecting does', 'connecsi' ); ?></h2>
			<ul class="connecsi-list">
				<li><?php esc_html_e( 'WooCommerce asks you to approve read-only access for Connecsi. Connecsi can never change your store through it.', 'connecsi' ); ?></li>
				<li><?php esc_html_e( 'This plugin sends Connecsi each paid order and refund: its number, dates, amounts (tax, shipping, discounts), the discount codes used, where the visit came from (WooCommerce order attribution), the creator-link click number saved at checkout, if the shopper consented to the cookie, and for a registered buyer, a scrambled customer reference. It is made inside your store from WooCommerce\'s customer number with a key that never leaves the store. It never sends names, email addresses, postal addresses, phone numbers, IP addresses or browser details.', 'connecsi' ); ?></li>
				<li><?php esc_html_e( 'Connecsi can create and switch off its own discount codes for your creator deals. Your own coupons are never touched.', 'connecsi' ); ?></li>
			</ul>
			<p>
				<?php
				printf(
					/* translators: 1: Terms link, 2: Privacy Policy link, 3: DPA link */
					esc_html__( 'Connecsi is a service run by Connecsi. Read the %1$s, %2$s and %3$s.', 'connecsi' ),
					'<a href="https://connecsi.net/terms/" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'connecsi' ) . '</a>',
					'<a href="https://connecsi.net/privacy/" target="_blank" rel="noopener">' . esc_html__( 'Privacy Policy', 'connecsi' ) . '</a>',
					'<a href="https://connecsi.net/legal/dpa/" target="_blank" rel="noopener">' . esc_html__( 'Data Processing Agreement', 'connecsi' ) . '</a>'
				);
				?>
			</p>
			<?php if ( current_user_can( self::CAP_MANAGE ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="connecsi_connect" />
					<?php wp_nonce_field( 'connecsi_connect' ); ?>
					<?php submit_button( __( 'Connect to Connecsi', 'connecsi' ), 'primary large', 'submit', false ); ?>
				</form>
				<p class="description"><?php esc_html_e( 'Nothing is sent to Connecsi until you press this button.', 'connecsi' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Ask a site administrator to connect the store.', 'connecsi' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @param array $info Connecsi's answer to "status" (status, email). */
	private static function pending( array $info ) {
		$approved = isset( $info['status'] ) && 'approved' === $info['status'];
		$email    = isset( $info['email'] ) ? (string) $info['email'] : '';
		?>
		<h1><?php esc_html_e( 'Connecsi – finish connecting', 'connecsi' ); ?></h1>
		<div class="connecsi-card">
			<?php if ( $approved ) : ?>
				<p>
					<?php
					/* translators: %s: email address */
					printf( esc_html__( 'Access approved. We emailed a link to %s: open it to create your Connecsi account, or to add this store to your existing Connecsi team. Then come back here.', 'connecsi' ), '<strong>' . esc_html( $email ) . '</strong>' );
					?>
				</p>
				<?php if ( current_user_can( self::CAP_MANAGE ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="connecsi-inline">
						<input type="hidden" name="action" value="connecsi_resend" />
						<?php wp_nonce_field( 'connecsi_resend' ); ?>
						<label><?php esc_html_e( 'Send the link to', 'connecsi' ); ?> <input type="email" name="email" value="<?php echo esc_attr( $email ); ?>" required /></label>
						<?php submit_button( __( 'Send the link', 'connecsi' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Connecting is not finished yet: approve the read-only access in WooCommerce first.', 'connecsi' ); ?></p>
			<?php endif; ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'connecsi_return', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) ); ?>"><?php esc_html_e( 'Check again', 'connecsi' ); ?></a>
			</p>
			<?php if ( current_user_can( self::CAP_MANAGE ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="connecsi_connect" />
					<?php wp_nonce_field( 'connecsi_connect' ); ?>
					<?php submit_button( __( 'Start again', 'connecsi' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Connected: the status and links that open Connecsi in a new tab. Nothing is fetched from Connecsi to draw this page. */
	private static function connected() {
		$links = array(
			'app/search'     => __( 'Find creators', 'connecsi' ),
			'app/affiliates' => __( 'Affiliates', 'connecsi' ),
			'app/campaigns'  => __( 'Campaigns', 'connecsi' ),
			'app/aura-scan'  => __( 'Aura Scan', 'connecsi' ),
			'app/settings'   => __( 'Settings', 'connecsi' ),
		);
		$base  = trailingslashit( CONNECSI_APP_BASE );
		?>
		<h1><?php esc_html_e( 'Connecsi – Influencer Marketing', 'connecsi' ); ?></h1>
		<div class="connecsi-card">
			<p><strong><?php esc_html_e( 'Your store is connected to Connecsi.', 'connecsi' ); ?></strong></p>
			<p><?php esc_html_e( 'Paid orders and refunds are sent to Connecsi automatically, and Connecsi creates and switches off the discount codes for your creator deals. You work with creators in Connecsi itself.', 'connecsi' ); ?></p>
			<p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( $base . 'app/dashboard' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Connecsi', 'connecsi' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'connecsi' ); ?></span></a>
			</p>
			<h2><?php esc_html_e( 'Go straight to', 'connecsi' ); ?></h2>
			<ul class="connecsi-list">
				<?php foreach ( $links as $path => $label ) : ?>
					<li><a href="<?php echo esc_url( $base . $path ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'connecsi' ); ?></span></a></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php
				/* translators: %s: the Connecsi app address */
				printf( esc_html__( 'Connecsi opens in a new tab at %s. Sign in with the email address you used to connect this store.', 'connecsi' ), esc_html( (string) wp_parse_url( CONNECSI_APP_BASE, PHP_URL_HOST ) ) );
				?>
			</p>
		</div>
		<?php
		if ( current_user_can( self::CAP_MANAGE ) ) {
			self::disconnect_form();
		}
	}

	private static function disconnect_form() {
		?>
		<details class="connecsi-disconnect">
			<summary><?php esc_html_e( 'Disconnect this store from Connecsi', 'connecsi' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="connecsi_disconnect" />
				<?php wp_nonce_field( 'connecsi_disconnect' ); ?>
				<p><?php esc_html_e( 'Connecsi discount codes are switched off, Connecsi\'s read-only access is deleted and nothing more is sent. Sales already imported stay in Connecsi unless you tick the box.', 'connecsi' ); ?></p>
				<p><label><input type="checkbox" name="delete_orders" value="1" /> <?php esc_html_e( 'Also delete imported sales data', 'connecsi' ); ?></label></p>
				<?php submit_button( __( 'Disconnect', 'connecsi' ), 'delete', 'submit', false ); ?>
			</form>
		</details>
		<?php
	}

	/** "Connect to Connecsi": register, then go to WooCommerce's own approval screen (the address Connecsi returns). */
	public static function connect() {
		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Only an administrator can connect the store.', 'connecsi' ), 403 );
		}
		check_admin_referer( 'connecsi_connect' );
		$next = Connecsi_Api::register();
		if ( is_wp_error( $next ) ) {
			wp_safe_redirect( add_query_arg( 'connecsi_msg', 'failed', admin_url( 'admin.php?page=' . self::SLUG ) ) );
			exit;
		}
		// Only two places are acceptable: this store's own WooCommerce approval screen, or Connecsi. Anything else = "failed".
		$host = wp_parse_url( $next, PHP_URL_HOST );
		$ok   = $host && ( wp_parse_url( home_url(), PHP_URL_HOST ) === $host || wp_parse_url( CONNECSI_APP_BASE, PHP_URL_HOST ) === $host );
		if ( ! $ok ) {
			wp_safe_redirect( add_query_arg( 'connecsi_msg', 'failed', admin_url( 'admin.php?page=' . self::SLUG ) ) );
			exit;
		}
		// wp_safe_redirect() enforces the same rule a second time: Connecsi's host is allowed for this one redirect only.
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_connecsi_host' ) );
		wp_safe_redirect( esc_url_raw( $next ), 302, 'Connecsi' );
		exit;
	}

	/**
	 * @param string[] $hosts Hosts wp_safe_redirect() may go to.
	 * @return string[]
	 */
	public static function allow_connecsi_host( $hosts ) {
		$hosts[] = (string) wp_parse_url( CONNECSI_APP_BASE, PHP_URL_HOST );
		return $hosts;
	}

	/** Send the set-up link again, or to another address the admin controls. */
	public static function resend() {
		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Only an administrator can connect the store.', 'connecsi' ), 403 );
		}
		check_admin_referer( 'connecsi_resend' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$res   = Connecsi_Api::call( 'link_send', $email ? array( 'email' => $email ) : array() );
		wp_safe_redirect( add_query_arg( 'connecsi_msg', is_wp_error( $res ) ? 'failed' : 'sent', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/** Disconnect from the plugin (plan W8). */
	public static function disconnect() {
		if ( ! current_user_can( self::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Only an administrator can disconnect the store.', 'connecsi' ), 403 );
		}
		check_admin_referer( 'connecsi_disconnect' );
		$delete = ! empty( $_POST['delete_orders'] );
		Connecsi_Api::call( 'disconnect', array( 'delete_orders' => $delete ) ); // Connecsi deletes its key and stops; failure does not keep the store connected.
		Connecsi_Coupons::disable_all();
		Connecsi_Settings::clear();
		wp_safe_redirect( add_query_arg( 'connecsi_msg', 'disconnected', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/** Plan W4: attribution off = only codes can match. A small, dismissible notice on the Connecsi pages only. */
	public static function attribution_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, self::SLUG ) || ! Connecsi_Settings::is_connected() || Connecsi_Settings::attribution_on() ) {
			return;
		}
		if ( in_array( 'attribution', (array) get_option( Connecsi_Settings::DISMISSED, array() ), true ) ) {
			return;
		}
		$settings = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=features' );
		$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=connecsi_dismiss&notice=attribution' ), 'connecsi_dismiss' );
		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'Order attribution is switched off in WooCommerce, so Connecsi can match sales to creators only by discount code, not by link.', 'connecsi' ),
			esc_url( $settings ),
			esc_html__( 'Switch it on', 'connecsi' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'connecsi' )
		);
	}

	public static function dismiss() {
		if ( ! current_user_can( self::CAP_VIEW ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'connecsi_dismiss' );
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		if ( 'attribution' === $notice ) {
			$d   = (array) get_option( Connecsi_Settings::DISMISSED, array() );
			$d[] = $notice;
			update_option( Connecsi_Settings::DISMISSED, array_values( array_unique( $d ) ), false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}
}
