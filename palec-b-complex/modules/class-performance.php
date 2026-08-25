<?php
/**
 * Performance tweaks: Heartbeat and post revisions.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Performance module.
 */
class Palec_Performance {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'disable_frontend_heartbeat' ), 1 );
		add_filter( 'heartbeat_settings', array( $this, 'slow_admin_heartbeat' ) );

		if ( ! defined( 'WP_POST_REVISIONS' ) ) {
			add_filter( 'wp_revisions_to_keep', array( $this, 'limit_revisions' ), 10, 2 );
		}
	}

	/**
	 * Deregister Heartbeat on the frontend.
	 */
	public function disable_frontend_heartbeat() {
		if ( ! is_admin() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Stretch Heartbeat interval in admin to 60 seconds.
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public function slow_admin_heartbeat( $settings ) {
		$settings['interval'] = 60;
		return $settings;
	}

	/**
	 * Keep at most 5 revisions per post.
	 *
	 * @param int     $num  Number of revisions to keep.
	 * @param WP_Post $post Post object.
	 * @return int
	 */
	public function limit_revisions( $num, $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return 5;
	}
}
