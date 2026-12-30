<?php
/**
 * Login as another user (agency masters only). Replaces "Login as User".
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login-as-user module.
 */
class Palec_Login_As_User {

	const COOKIE = 'palec_switch_back';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'user_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'handle_switch' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_switch_back' ), 1 );
		add_action( 'wp_logout', array( $this, 'clear_switch_cookie' ) );
	}

	/**
	 * Whether current user may use login-as.
	 *
	 * @return bool
	 */
	private function can_switch() {
		return Palec_Settings::current_user_can_manage();
	}

	/**
	 * Add row action.
	 *
	 * @param array   $actions Actions.
	 * @param WP_User $user    User.
	 * @return array
	 */
	public function row_action( $actions, $user ) {
		if ( ! $this->can_switch() || (int) $user->ID === get_current_user_id() ) {
			return $actions;
		}

		// Do not allow switching into protected peers unless you are protected (already required).
		$url = wp_nonce_url(
			admin_url( 'admin.php?action=palec_login_as&user_id=' . (int) $user->ID ),
			'palec_login_as_' . $user->ID
		);

		$actions['palec_login_as'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Přihlásit se jako', 'palec-b-complex' ) . '</a>';
		return $actions;
	}

	/**
	 * Perform switch / switch-back.
	 */
	public function handle_switch() {
		if ( ! isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$action = sanitize_key( wp_unslash( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'palec_switch_back' === $action ) {
			$this->switch_back();
			return;
		}

		if ( 'palec_login_as' !== $action ) {
			return;
		}

		if ( ! $this->can_switch() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}

		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $user_id || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'palec_login_as_' . $user_id ) ) {
			wp_die( esc_html__( 'Neplatný požadavek.', 'palec-b-complex' ) );
		}

		$target = get_userdata( $user_id );
		if ( ! $target ) {
			wp_die( esc_html__( 'Uživatel nenalezen.', 'palec-b-complex' ) );
		}

		$original = get_current_user_id();
		$this->set_switch_cookie( $original );
		do_action( 'palec_login_as', $original, $target->ID );

		wp_clear_auth_cookie();
		wp_set_current_user( $target->ID );
		wp_set_auth_cookie( $target->ID, true );
		do_action( 'wp_login', $target->user_login, $target );

		wp_safe_redirect( admin_url() );
		exit;
	}

	/**
	 * Return to original master account.
	 */
	private function switch_back() {
		check_admin_referer( 'palec_switch_back' );

		$original = $this->get_switch_back_id();
		if ( ! $original ) {
			wp_die( esc_html__( 'Není co vracet — session přepnutí vypršela.', 'palec-b-complex' ) );
		}

		$user = get_userdata( $original );
		if ( ! $user ) {
			$this->clear_switch_cookie();
			wp_die( esc_html__( 'Původní účet nenalezen.', 'palec-b-complex' ) );
		}

		$this->clear_switch_cookie();

		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		do_action( 'wp_login', $user->user_login, $user );

		wp_safe_redirect( admin_url( 'users.php' ) );
		exit;
	}

	/**
	 * Admin bar: switch back.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar_switch_back( $bar ) {
		$original = $this->get_switch_back_id();
		if ( ! $original ) {
			return;
		}

		$user = get_userdata( $original );
		$label = $user ? $user->user_login : (string) $original;

		$bar->add_node(
			array(
				'id'    => 'palec-switch-back',
				'title' => sprintf(
					/* translators: %s: original login */
					__( 'Zpět na %s', 'palec-b-complex' ),
					$label
				),
				'href'  => wp_nonce_url( admin_url( 'admin.php?action=palec_switch_back' ), 'palec_switch_back' ),
				'meta'  => array( 'class' => 'palec-switch-back' ),
			)
		);
	}

	/**
	 * Store original user id signed cookie.
	 *
	 * @param int $user_id User ID.
	 */
	private function set_switch_cookie( $user_id ) {
		$value = (int) $user_id . '|' . wp_hash( (string) $user_id . 'palec_switch' );
		$opts  = array(
			'expires'  => time() + DAY_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, $opts );
			if ( COOKIEPATH !== SITECOOKIEPATH ) {
				$opts['path'] = SITECOOKIEPATH;
				setcookie( self::COOKIE, $value, $opts );
			}
		}
		$_COOKIE[ self::COOKIE ] = $value;
	}

	/**
	 * Read original id from cookie.
	 *
	 * @return int
	 */
	private function get_switch_back_id() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return 0;
		}

		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		$parts = explode( '|', $raw );
		if ( 2 !== count( $parts ) ) {
			return 0;
		}

		$user_id = (int) $parts[0];
		if ( $user_id < 1 || ! hash_equals( wp_hash( (string) $user_id . 'palec_switch' ), $parts[1] ) ) {
			return 0;
		}

		return $user_id;
	}

	/**
	 * Clear cookie.
	 */
	public function clear_switch_cookie() {
		if ( headers_sent() ) {
			return;
		}
		$opts = array(
			'expires'  => time() - YEAR_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( self::COOKIE, '', $opts );
		if ( COOKIEPATH !== SITECOOKIEPATH ) {
			$opts['path'] = SITECOOKIEPATH;
			setcookie( self::COOKIE, '', $opts );
		}
		unset( $_COOKIE[ self::COOKIE ] );
	}
}
