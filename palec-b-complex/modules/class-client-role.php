<?php
/**
 * Restricted "Klient" role for client content editors.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client role module.
 */
class Palec_Client_Role {

	const ROLE = 'palec_client';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'ensure_role' ) );
		add_action( 'admin_menu', array( $this, 'restrict_menus' ), 999 );
		add_action( 'admin_bar_menu', array( $this, 'restrict_admin_bar' ), 999 );
		add_filter( 'map_meta_cap', array( $this, 'block_sensitive_caps' ), 10, 4 );
	}

	/**
	 * Create / refresh the Klient role.
	 */
	public function ensure_role() {
		$caps = array(
			'read'                   => true,
			'upload_files'           => true,
			'edit_posts'             => true,
			'edit_published_posts'   => true,
			'publish_posts'          => true,
			'delete_posts'           => true,
			'delete_published_posts' => true,
			'edit_pages'             => true,
			'edit_published_pages'   => true,
			'publish_pages'          => true,
			'delete_pages'           => true,
			'delete_published_pages' => true,
			'moderate_comments'      => true,
		);

		$role = get_role( self::ROLE );
		if ( ! $role ) {
			add_role( self::ROLE, __( 'Klient', 'palec-b-complex' ), $caps );
			return;
		}

		foreach ( $caps as $cap => $grant ) {
			if ( $grant ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Whether current user is a Klient.
	 *
	 * @return bool
	 */
	private function is_client() {
		$user = wp_get_current_user();
		return $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true );
	}

	/**
	 * Hide sensitive menus for Klient role.
	 */
	public function restrict_menus() {
		if ( ! $this->is_client() ) {
			return;
		}

		remove_menu_page( 'plugins.php' );
		remove_menu_page( 'themes.php' );
		remove_menu_page( 'users.php' );
		remove_menu_page( 'tools.php' );
		remove_menu_page( 'options-general.php' );
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'index.php', 'update-core.php' );
	}

	/**
	 * Strip admin-bar entries Klient should not see.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function restrict_admin_bar( $bar ) {
		if ( ! $this->is_client() ) {
			return;
		}

		$bar->remove_node( 'updates' );
		$bar->remove_node( 'comments' );
		$bar->remove_node( 'new-user' );
		$bar->remove_node( 'themes' );
		$bar->remove_node( 'customize' );
	}

	/**
	 * Hard-deny dangerous caps even if somehow granted.
	 *
	 * @param string[] $caps    Caps.
	 * @param string   $cap     Requested cap.
	 * @param int      $user_id User ID.
	 * @param array    $args    Args.
	 * @return string[]
	 */
	public function block_sensitive_caps( $caps, $cap, $user_id, $args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$user = get_userdata( $user_id );
		if ( ! $user || ! in_array( self::ROLE, (array) $user->roles, true ) ) {
			return $caps;
		}

		$denied = array(
			'activate_plugins',
			'edit_plugins',
			'install_plugins',
			'update_plugins',
			'delete_plugins',
			'switch_themes',
			'edit_themes',
			'install_themes',
			'update_themes',
			'delete_themes',
			'edit_theme_options',
			'customize',
			'list_users',
			'create_users',
			'edit_users',
			'delete_users',
			'promote_users',
			'manage_options',
			'update_core',
			'export',
			'import',
		);

		if ( in_array( $cap, $denied, true ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}
}
