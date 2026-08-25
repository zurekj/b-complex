<?php
/**
 * Lightweight GA4 snippet injection (replaces simple GA plugins).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analytics module.
 */
class Palec_Analytics {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'print_ga4' ), 2 );
	}

	/**
	 * Measurement ID from settings.
	 *
	 * @return string
	 */
	private function measurement_id() {
		$id = trim( (string) Palec_Settings::get( 'ga4_id', '' ) );
		if ( ! preg_match( '/^G-[A-Z0-9]+$/i', $id ) ) {
			return '';
		}
		return strtoupper( $id );
	}

	/**
	 * Output gtag.js when configured (not for logged-in manage_options by default).
	 */
	public function print_ga4() {
		$id = $this->measurement_id();
		if ( '' === $id ) {
			return;
		}

		if ( ! Palec_Settings::get( 'ga4_track_admins', 0 ) && current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( 'production' !== wp_get_environment_type() && ! Palec_Settings::get( 'ga4_on_non_production', 0 ) ) {
			return;
		}

		$id_js = esc_js( $id );
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript
		echo "\n<!-- Palec B-Complex GA4 -->\n";
		echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $id ) . '"></script>' . "\n";
		echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{$id_js}');</script>\n";
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
	}
}
