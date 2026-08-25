<?php
/**
 * Protect agency master accounts from client administrators.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User guard module.
 */
class Palec_User_Guard {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'map_meta_cap', array( $this, 'protect_caps' ), 10, 4 );
		add_filter( 'editable_roles', array( $this, 'filter_editable_roles' ) );
		add_filter( 'user_row_actions', array( $this, 'filter_row_actions' ), 10, 2 );
		add_action( 'pre_user_query', array( $this, 'hide_from_user_list' ) );
		add_filter( 'views_users', array( $this, 'adjust_user_views_counts' ) );
		add_action( 'admin_init', array( $this, 'block_profile_tampering' ) );
	}

	/**
	 * Protected user IDs from settings / wp-config.
	 *
	 * @return int[]
	 */
	private function protected_ids() {
		return Palec_Settings::get_protected_users();
	}

	/**
	 * Whether a user ID is protected.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function is_protected( $user_id ) {
		return in_array( (int) $user_id, $this->protected_ids(), true );
	}

	/**
	 * Whether the current user is themselves a protected account.
	 *
	 * @return bool
	 */
	private function current_is_protected() {
		return $this->is_protected( get_current_user_id() );
	}

	/**
	 * Deny edit/delete/promote caps targeting protected users (except self/protected peers).
	 *
	 * @param string[] $caps    Primitive caps.
	 * @param string   $cap     Meta cap.
	 * @param int      $user_id Acting user.
	 * @param array    $args    Extra args (target user id).
	 * @return string[]
	 */
	public function protect_caps( $caps, $cap, $user_id, $args ) {
		$protected = $this->protected_ids();
		if ( empty( $protected ) ) {
			return $caps;
		}

		$target_id = isset( $args[0] ) ? (int) $args[0] : 0;
		if ( ! $target_id || ! $this->is_protected( $target_id ) ) {
			return $caps;
		}

		// Protected users may manage themselves / other protected accounts.
		if ( $this->is_protected( $user_id ) ) {
			return $caps;
		}

		$guarded = array(
			'edit_user',
			'delete_user',
			'remove_user',
			'promote_user',
		);

		if ( in_array( $cap, $guarded, true ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Non-protected admins cannot assign administrator role.
	 *
	 * @param array $roles Editable roles.
	 * @return array
	 */
	public function filter_editable_roles( $roles ) {
		if ( $this->current_is_protected() || empty( $this->protected_ids() ) ) {
			return $roles;
		}

		unset( $roles['administrator'] );
		return $roles;
	}

	/**
	 * Remove row actions for protected users.
	 *
	 * @param array   $actions Actions.
	 * @param WP_User $user    User.
	 * @return array
	 */
	public function filter_row_actions( $actions, $user ) {
		if ( $this->current_is_protected() ) {
			return $actions;
		}

		if ( $this->is_protected( $user->ID ) ) {
			return array();
		}

		return $actions;
	}

	/**
	 * Hide protected users from the users list for non-protected admins.
	 *
	 * @param WP_User_Query $query Query.
	 */
	public function hide_from_user_list( $query ) {
		if ( ! is_admin() || $this->current_is_protected() ) {
			return;
		}

		$protected = $this->protected_ids();
		if ( empty( $protected ) ) {
			return;
		}

		global $pagenow;
		if ( 'users.php' !== $pagenow ) {
			return;
		}

		$ids = implode( ',', array_map( 'intval', $protected ) );
		$query->query_where .= " AND ID NOT IN ($ids)";
	}

	/**
	 * Avoid confusing role view counts after hiding users (best-effort pass-through).
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public function adjust_user_views_counts( $views ) {
		return $views;
	}

	/**
	 * Block direct profile/user-edit POSTs against protected users.
	 */
	public function block_profile_tampering() {
		if ( $this->current_is_protected() || empty( $this->protected_ids() ) ) {
			return;
		}

		global $pagenow;
		if ( ! in_array( $pagenow, array( 'user-edit.php', 'profile.php' ), true ) ) {
			return;
		}

		$user_id = 0;
		if ( 'user-edit.php' === $pagenow && isset( $_REQUEST['user_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$user_id = (int) $_REQUEST['user_id'];
		} elseif ( 'profile.php' === $pagenow ) {
			$user_id = get_current_user_id();
		}

		if ( $user_id && $this->is_protected( $user_id ) && get_current_user_id() !== $user_id ) {
			wp_die(
				esc_html__( 'Tento uživatelský účet je chráněn a nelze jej upravovat.', 'palec-b-complex' ),
				esc_html__( 'Přístup odepřen', 'palec-b-complex' ),
				array( 'response' => 403 )
			);
		}
	}
}
