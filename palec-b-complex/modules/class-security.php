<?php
/**
 * Security hardening: XML-RPC, user enumeration, REST users, version leak, file edit.
 * Application Passwords are a separate setting (see Palec_Settings::is_application_passwords_allowed).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core security module.
 */
class Palec_Security {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		if ( Palec_Settings::get( 'block_xmlrpc', 1 ) ) {
			// Late enough for Jetpack classes to exist, before anything is processed.
			add_action( 'init', array( $this, 'block_xmlrpc' ), 0 );
		}

		// Before core redirect_canonical() (priority 10), which would reveal the username.
		add_action( 'template_redirect', array( $this, 'disable_author_archives' ), 1 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'remove_users_sitemap' ), 10, 2 );
		add_filter( 'oembed_response_data', array( $this, 'remove_oembed_author' ) );
		add_filter( 'rest_endpoints', array( $this, 'restrict_users_rest_route' ) );

		add_filter( 'the_generator', '__return_empty_string' );
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'style_loader_src', array( $this, 'mask_version_query' ), 15 );
		add_filter( 'script_loader_src', array( $this, 'mask_version_query' ), 15 );

		add_filter( 'map_meta_cap', array( $this, 'disallow_file_edit' ), 10, 2 );
	}

	/**
	 * Refuse every request to xmlrpc.php and stop advertising pingbacks.
	 *
	 * The xmlrpc_enabled filter only covers methods that need a login; pingbacks
	 * and system.multicall would keep working. Sites connected through Jetpack
	 * (also WooPayments etc.) need the file, so those are left alone.
	 */
	public function block_xmlrpc() {
		if ( $this->uses_jetpack_connection() ) {
			return;
		}

		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'XML-RPC is disabled.';
			exit;
		}

		add_filter( 'pings_open', '__return_false' );
		add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
	}

	/**
	 * Whether the site is connected to WordPress.com through Jetpack.
	 *
	 * @return bool
	 */
	private function uses_jetpack_connection() {
		if ( ! class_exists( 'Automattic\Jetpack\Connection\Manager' ) ) {
			return false;
		}
		$tokens = get_option( 'jetpack_private_options' );
		return is_array( $tokens ) && ! empty( $tokens['blog_token'] );
	}

	/**
	 * Drop the X-Pingback header.
	 *
	 * @param array $headers HTTP headers.
	 * @return array
	 */
	public function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Block the theme/plugin file editors, as core does for DISALLOW_FILE_EDIT.
	 *
	 * The constant itself is not defined on purpose: GP Premium reads it too and
	 * stops running PHP in its Elements, printing the code into the page instead.
	 *
	 * @param string[] $caps Required primitive capabilities.
	 * @param string   $cap  Capability being checked.
	 * @return string[]
	 */
	public function disallow_file_edit( $caps, $cap ) {
		if ( in_array( $cap, array( 'edit_files', 'edit_plugins', 'edit_themes' ), true ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Redirect author archives to the homepage (user enumeration).
	 */
	public function disable_author_archives() {
		if ( is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}

		// Block ?author=N enumeration before the archive template loads.
		if ( isset( $_GET['author'] ) && is_numeric( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Drop the core users sitemap (lists author slugs).
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function remove_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Drop author name and archive URL from oEmbed responses.
	 *
	 * @param array $data Response data.
	 * @return array
	 */
	public function remove_oembed_author( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Remove /wp/v2/users endpoints for users without list_users.
	 *
	 * @param array $endpoints REST endpoints.
	 * @return array
	 */
	public function restrict_users_rest_route( $endpoints ) {
		if ( current_user_can( 'list_users' ) ) {
			return $endpoints;
		}

		foreach ( array_keys( $endpoints ) as $route ) {
			if ( preg_match( '#^/wp/v2/users#', $route ) ) {
				unset( $endpoints[ $route ] );
			}
		}

		return $endpoints;
	}

	/**
	 * Replace the WP version in ?ver= with a salted hash.
	 *
	 * The parameter must stay: without it browsers keep serving cached files from
	 * the previous WP version after an update, which breaks wp-admin and the editor.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function mask_version_query( $src ) {
		if ( ! is_string( $src ) || strpos( $src, 'ver=' ) === false ) {
			return $src;
		}

		$version = get_bloginfo( 'version' );
		$masked  = preg_replace(
			'/([?&;]ver=)' . preg_quote( $version, '/' ) . '(?=[&#]|$)/',
			'${1}' . substr( wp_hash( $version ), 0, 10 ),
			$src
		);

		return null === $masked ? $src : $masked;
	}
}
