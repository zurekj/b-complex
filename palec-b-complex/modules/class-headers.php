<?php
/**
 * Security HTTP response headers.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Headers module.
 */
class Palec_Headers {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'send_headers', array( $this, 'send_security_headers' ) );
		add_action( 'admin_init', array( $this, 'send_security_headers' ) );
		add_action( 'login_init', array( $this, 'send_security_headers' ) );
	}

	/**
	 * Emit conservative security headers.
	 */
	public function send_security_headers() {
		if ( headers_sent() ) {
			return;
		}

		header( 'X-Frame-Options: SAMEORIGIN', false );
		header( 'X-Content-Type-Options: nosniff', false );
		header( 'Referrer-Policy: strict-origin-when-cross-origin', false );
		header( 'Permissions-Policy: geolocation=(), microphone=(), camera=()', false );
		header( 'X-XSS-Protection: 0', false );

		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains', false );
		}

		/**
		 * Allow agencies to append/override headers.
		 */
		do_action( 'palec_security_headers' );
	}
}
