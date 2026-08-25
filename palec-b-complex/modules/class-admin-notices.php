<?php
/**
 * Hide plugin/theme admin nags for non-master users.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin notices module.
 */
class Palec_Admin_Notices {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}

		// Late enough that most plugins already registered their nags.
		add_action( 'in_admin_header', array( $this, 'maybe_strip_notices' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_hide_css' ), 999 );
	}

	/**
	 * Whether notices should be hidden for the current user.
	 *
	 * @return bool
	 */
	private function should_hide() {
		if ( ! Palec_Settings::get( 'hide_admin_notices', 1 ) ) {
			return false;
		}

		// Never hide on our own settings screen for people who can manage it.
		if ( isset( $_GET['page'] ) && 'palec-b-complex' === $_GET['page'] && Palec_Settings::current_user_can_manage() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		$protected = Palec_Settings::get_protected_users();
		$uid       = (int) get_current_user_id();

		if ( ! empty( $protected ) ) {
			// Masters still see nags; client admins / editors / Klient do not.
			return ! in_array( $uid, $protected, true );
		}

		// No protected list yet: hide only for non-administrators.
		return ! current_user_can( 'manage_options' );
	}

	/**
	 * Remove notice callbacks hooked by plugins/themes.
	 */
	public function maybe_strip_notices() {
		if ( ! $this->should_hide() ) {
			return;
		}

		$hooks = array(
			'admin_notices',
			'all_admin_notices',
			'user_admin_notices',
			'network_admin_notices',
		);

		foreach ( $hooks as $hook ) {
			remove_all_actions( $hook );
		}

		// Classic update nags.
		remove_action( 'admin_notices', 'update_nag', 3 );
		remove_action( 'admin_notices', 'maintenance_nag', 10 );
	}

	/**
	 * CSS fallback for notices injected too late / inline.
	 */
	public function maybe_hide_css() {
		if ( ! $this->should_hide() ) {
			return;
		}

		$css = '
			.notice,
			.notice-error,
			.notice-warning,
			.notice-success,
			.notice-info,
			.update-nag,
			.updated,
			.error:not(.inline),
			.wp-pointer,
			#wpfooter .update-nag,
			.woocommerce-message,
			.woocommerce-error,
			.woocommerce-info,
			.rank-math-notice,
			.yoast-notice,
			.elementor-message,
			.fs-notice,
			.notice-alt {
				display: none !important;
			}
		';

		wp_register_style( 'palec-hide-notices', false, array(), PALEC_VERSION );
		wp_enqueue_style( 'palec-hide-notices' );
		wp_add_inline_style( 'palec-hide-notices', $css );
	}
}
