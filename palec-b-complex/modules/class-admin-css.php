<?php
/**
 * Custom Admin CSS (replaces simple Admin CSS MU snippets).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin CSS module.
 */
class Palec_Admin_CSS {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'admin_head', array( $this, 'print_css' ), 100 );
		add_action( 'login_head', array( $this, 'print_css' ), 100 );
	}

	/**
	 * Output sanitized CSS from settings.
	 */
	public function print_css() {
		$css = (string) Palec_Settings::get( 'admin_css', '' );
		$css = trim( $css );
		if ( '' === $css ) {
			return;
		}

		// Strip tags / null bytes; CSS is printed as-is after basic cleanup.
		$css = wp_strip_all_tags( $css );
		$css = str_replace( array( '<', '>' ), '', $css );

		echo '<style id="palec-admin-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
