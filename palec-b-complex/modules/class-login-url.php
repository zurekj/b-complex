<?php
/**
 * Own address of the login page (replaces WPS Hide Login).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login address module.
 */
class Palec_Login_URL {

	/**
	 * Login slug.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		$this->slug = (string) Palec_Settings::get( 'login_slug', '' );
		if ( ! self::is_active() ) {
			return;
		}

		add_filter( 'site_url', array( $this, 'replace_url' ), 10, 3 );
		add_filter( 'network_site_url', array( $this, 'replace_url' ), 10, 3 );
		add_filter( 'wp_redirect', array( $this, 'replace_url' ) );
		// The recovery link is handled before plugins load, it must stay original.
		add_filter( 'recovery_mode_begin_url', array( $this, 'restore_url' ) );
		// Would redirect /login and /admin to the secret address.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		if ( $this->is_login_address() ) {
			$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the login page is about to run.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			add_action( 'wp_loaded', array( $this, 'show_login' ) );
		} else {
			add_action( 'wp_loaded', array( $this, 'hide_original' ), 1 );
		}
	}

	/**
	 * Whether the address is in effect. It needs pretty permalinks.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return '' !== (string) Palec_Settings::get( 'login_slug', '' )
			&& get_option( 'permalink_structure' )
			&& ! defined( 'WPS_HIDE_LOGIN_VERSION' )
			&& ! is_multisite();
	}

	/**
	 * Path of the current request without the home directory and slashes.
	 *
	 * @return string
	 */
	private function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
		$path = trim( rawurldecode( (string) strtok( $uri, '?' ) ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path . '/', $home . '/' ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		return $path;
	}

	/**
	 * Whether the visitor opened the login address.
	 *
	 * @return bool
	 */
	private function is_login_address() {
		return $this->request_path() === $this->slug;
	}

	/**
	 * Run the login page. It expects to be in the global scope.
	 */
	public function show_login() {
		global $error, $interim_login, $action, $user_login;
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * Answer 404 at the original addresses.
	 */
	public function hide_original() {
		$pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';

		if ( 'wp-login.php' === $pagenow ) {
			if ( $this->is_post_password() || ( function_exists( 'wp_is_recovery_mode' ) && wp_is_recovery_mode() ) ) {
				return;
			}
		} elseif ( ! is_admin() || is_user_logged_in() || wp_doing_ajax() || 'admin-post.php' === $pagenow || wp_installing() ) {
			return;
		}

		nocache_headers();
		wp_die( esc_html__( 'Stránka nenalezena.', 'palec-b-complex' ), '404', array( 'response' => 404 ) );
	}

	/**
	 * Whether this is the form of a password-protected page, used by visitors.
	 *
	 * @return bool
	 */
	private function is_post_password() {
		// phpcs:disable WordPress.Security.NonceVerification
		return isset( $_REQUEST['action'] ) && 'postpass' === $_REQUEST['action']
			&& ! isset( $_GET['key'] ) && ! isset( $_GET['checkemail'] );
		// phpcs:enable
	}

	/**
	 * Point login links to the new address.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function replace_url( $url ) {
		$url = (string) $url;
		if ( false === strpos( $url, 'wp-login.php' ) || false !== strpos( $url, 'action=postpass' ) ) {
			return $url;
		}
		list( $address, $query ) = array_pad( explode( '?', $url, 2 ), 2, '' );
		// Only this site's login page; core also redirects to a bare "wp-login.php".
		if ( 'wp-login.php' !== $address && 0 !== strpos( set_url_scheme( $address, 'https' ), set_url_scheme( get_option( 'siteurl' ), 'https' ) . '/wp-login.php' ) ) {
			return $url;
		}
		$scheme = 0 === strpos( $address, 'http://' ) ? 'http' : ( 0 === strpos( $address, 'https://' ) ? 'https' : null );
		return self::url( $this->slug, $scheme ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Put the original address back.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function restore_url( $url ) {
		return str_replace( self::url( $this->slug, wp_parse_url( $url, PHP_URL_SCHEME ) ), set_url_scheme( get_option( 'siteurl' ), wp_parse_url( $url, PHP_URL_SCHEME ) ) . '/wp-login.php', $url );
	}

	/**
	 * Address for a slug.
	 *
	 * @param string      $slug   Slug.
	 * @param string|null $scheme Scheme.
	 * @return string
	 */
	public static function url( $slug, $scheme = null ) {
		return user_trailingslashit( home_url( '/' . $slug, $scheme ) );
	}

	/**
	 * Clean the slug from the settings form.
	 *
	 * @param string $slug Raw slug.
	 * @return string|WP_Error
	 */
	public static function sanitize_slug( $slug ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return '';
		}
		$taken = in_array( $slug, array( 'admin', 'login', 'dashboard', 'feed', 'embed', 'page', 'search', 'index-php', 'wp-login-php' ), true )
			|| 0 === strpos( $slug, 'wp-' )
			|| file_exists( ABSPATH . $slug )
			|| get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) );

		return $taken
			/* translators: %s: address */
			? new WP_Error( 'palec_login_slug', sprintf( __( 'Adresu přihlášení „%s“ nelze použít: je snadno uhodnutelná nebo ji už na webu něco používá. Zůstala původní.', 'palec-b-complex' ), $slug ) )
			: $slug;
	}
}
