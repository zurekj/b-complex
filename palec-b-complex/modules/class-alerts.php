<?php
/**
 * Security e-mail alerts (new admin, role changes).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alerts module.
 */
class Palec_Alerts {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'user_register', array( $this, 'on_user_register' ), 20 );
		add_action( 'set_user_role', array( $this, 'on_set_user_role' ), 10, 3 );
		add_action( 'add_user_role', array( $this, 'on_add_user_role' ), 10, 2 );
		add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 2 );
	}

	/**
	 * Notify when a brand-new administrator is created.
	 *
	 * @param int $user_id User ID.
	 */
	public function on_user_register( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! in_array( 'administrator', (array) $user->roles, true ) ) {
			return;
		}

		$this->send_alert(
			__( 'Nový administrátor', 'palec-b-complex' ),
			sprintf(
				/* translators: 1: login, 2: email, 3: actor */
				__( "Byl vytvořen nový administrátorský účet.\n\nUživatel: %1\$s\nE-mail: %2\$s\nProvedl: %3\$s\nWeb: %4\$s\n", 'palec-b-complex' ),
				$user->user_login,
				$user->user_email,
				$this->actor_label(),
				home_url( '/' )
			)
		);
	}

	/**
	 * Notify when primary role changes to/from administrator.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $role      New role.
	 * @param array  $old_roles Old roles.
	 */
	public function on_set_user_role( $user_id, $role, $old_roles ) {
		$was_admin = in_array( 'administrator', (array) $old_roles, true );
		$is_admin  = ( 'administrator' === $role );

		if ( $was_admin === $is_admin ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$this->send_alert(
			__( 'Změna role uživatele', 'palec-b-complex' ),
			sprintf(
				/* translators: 1: login, 2: old roles, 3: new role, 4: actor, 5: site */
				__( "Změnila se role uživatele.\n\nUživatel: %1\$s\nPůvodní role: %2\$s\nNová role: %3\$s\nProvedl: %4\$s\nWeb: %5\$s\n", 'palec-b-complex' ),
				$user->user_login,
				implode( ', ', (array) $old_roles ),
				$role,
				$this->actor_label(),
				home_url( '/' )
			)
		);
	}

	/**
	 * Notify when administrator capability/role is added additionally.
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    Role slug.
	 */
	public function on_add_user_role( $user_id, $role ) {
		if ( 'administrator' !== $role ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		$this->send_alert(
			__( 'Přidána role administrátora', 'palec-b-complex' ),
			sprintf(
				/* translators: 1: login, 2: actor, 3: site */
				__( "Uživateli byla přidána role administrátora.\n\nUživatel: %1\$s\nProvedl: %2\$s\nWeb: %3\$s\n", 'palec-b-complex' ),
				$user->user_login,
				$this->actor_label(),
				home_url( '/' )
			)
		);
	}

	/**
	 * Notify when an administrator e-mail changes.
	 *
	 * @param int     $user_id       User ID.
	 * @param WP_User $old_user_data Previous user data.
	 */
	public function on_profile_update( $user_id, $old_user_data ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return;
		}

		if ( isset( $old_user_data->user_email ) && $old_user_data->user_email !== $user->user_email ) {
			$this->send_alert(
				__( 'Změna e-mailu administrátora', 'palec-b-complex' ),
				sprintf(
					/* translators: 1: login, 2: old email, 3: new email, 4: actor, 5: site */
					__( "Změnil se e-mail privilegovaného účtu.\n\nUživatel: %1\$s\nPůvodní: %2\$s\nNový: %3\$s\nProvedl: %4\$s\nWeb: %5\$s\n", 'palec-b-complex' ),
					$user->user_login,
					$old_user_data->user_email,
					$user->user_email,
					$this->actor_label(),
					home_url( '/' )
				)
			);
		}
	}

	/**
	 * Current actor label.
	 *
	 * @return string
	 */
	private function actor_label() {
		$current = wp_get_current_user();
		if ( $current && $current->exists() ) {
			return $current->user_login . ' (ID ' . $current->ID . ')';
		}
		return 'system/unknown';
	}

	/**
	 * Send alert mail.
	 *
	 * @param string $subject_suffix Subject suffix.
	 * @param string $body           Body.
	 */
	private function send_alert( $subject_suffix, $body ) {
		$to = Palec_Settings::get_alert_email();
		if ( ! $to ) {
			return;
		}

		$site    = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$subject = sprintf( '[%s] %s', $site, $subject_suffix );
		wp_mail( $to, $subject, $body );
	}
}
