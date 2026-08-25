<?php
/**
 * Non-production safeguards: admin banner + noindex.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Environment module.
 */
class Palec_Environment {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( $this->is_production() ) {
			return;
		}

		add_action( 'admin_bar_menu', array( $this, 'admin_bar_badge' ), 1 );
		add_action( 'admin_head', array( $this, 'admin_bar_styles' ) );
		add_action( 'wp_head', array( $this, 'admin_bar_styles' ) );
		add_action( 'wp_head', array( $this, 'noindex' ), 1 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );
		add_action( 'admin_notices', array( $this, 'admin_notice' ) );
	}

	/**
	 * Whether current environment is production.
	 *
	 * @return bool
	 */
	private function is_production() {
		return 'production' === wp_get_environment_type();
	}

	/**
	 * Environment label for UI.
	 *
	 * @return string
	 */
	private function label() {
		$type = wp_get_environment_type();
		$map  = array(
			'local'       => 'LOCAL',
			'development' => 'DEV',
			'staging'     => 'STAGING',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : strtoupper( $type );
	}

	/**
	 * Admin bar environment badge.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar_badge( $bar ) {
		$bar->add_node(
			array(
				'id'    => 'palec-env-badge',
				'title' => sprintf(
					/* translators: %s: environment label */
					__( 'Prostředí: %s', 'palec-b-complex' ),
					$this->label()
				),
				'href'  => false,
				'meta'  => array(
					'class' => 'palec-env-badge',
				),
			)
		);
	}

	/**
	 * Styles for the badge.
	 */
	public function admin_bar_styles() {
		if ( ! is_admin_bar_showing() ) {
			return;
		}
		echo '<style>#wpadminbar .palec-env-badge>.ab-item{background:#b45309!important;color:#fff!important;font-weight:700}</style>';
	}

	/**
	 * Classic noindex meta.
	 */
	public function noindex() {
		echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
	}

	/**
	 * WP 5.7+ robots API.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function filter_robots( $robots ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * Persistent admin notice.
	 */
	public function admin_notice() {
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Pozor:', 'palec-b-complex' ),
			esc_html(
				sprintf(
					/* translators: %s: environment */
					__( 'Tento web neběží v produkci (%s). Je vynuceno noindex.', 'palec-b-complex' ),
					$this->label()
				)
			)
		);
	}
}
