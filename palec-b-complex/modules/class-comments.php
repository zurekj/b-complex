<?php
/**
 * Sitewide comments disable (replaces Disable Comments for typical brochure sites).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comments module.
 */
class Palec_Comments {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( ! Palec_Settings::get( 'disable_comments', 1 ) ) {
			return;
		}

		add_action( 'admin_init', array( $this, 'disable_admin_support' ) );
		add_filter( 'comments_open', '__return_false', 20, 2 );
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'comments_array', '__return_empty_array', 10, 2 );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widget' ) );
		add_action( 'admin_menu', array( $this, 'remove_menu' ) );
		add_action( 'init', array( $this, 'remove_admin_bar' ), 100 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}

	/**
	 * Remove comment support from post types.
	 */
	public function disable_admin_support() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $types as $type ) {
			if ( post_type_supports( $type, 'comments' ) ) {
				remove_post_type_support( $type, 'comments' );
				remove_post_type_support( $type, 'trackbacks' );
			}
		}
	}

	/**
	 * Remove comments dashboard widget.
	 */
	public function remove_dashboard_widget() {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	/**
	 * Remove Comments menu.
	 */
	public function remove_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Remove comments from admin bar.
	 */
	public function remove_admin_bar() {
		if ( is_admin_bar_showing() ) {
			remove_action( 'admin_bar_menu', 'wp_admin_bar_comments_menu', 60 );
		}
	}
}
