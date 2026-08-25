<?php
/**
 * Enforce strong passwords for privileged roles.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passwords module.
 */
class Palec_Passwords {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'user_profile_update_errors', array( $this, 'validate_profile_password' ), 10, 3 );
		add_filter( 'registration_errors', array( $this, 'validate_registration_password' ), 10, 3 );
		add_action( 'validate_password_reset', array( $this, 'validate_reset_password' ), 10, 2 );
	}

	/**
	 * Roles that must use strong passwords.
	 *
	 * @return string[]
	 */
	private function privileged_roles() {
		return array( 'administrator', 'editor', 'palec_client' );
	}

	/**
	 * Whether a role list is privileged.
	 *
	 * @param array $roles Roles.
	 * @return bool
	 */
	private function is_privileged_roles( $roles ) {
		return (bool) array_intersect( $this->privileged_roles(), (array) $roles );
	}

	/**
	 * Validate password strength; return WP_Error or null.
	 *
	 * @param string $password Password.
	 * @return WP_Error|null
	 */
	private function check_password( $password ) {
		if ( '' === (string) $password ) {
			return null;
		}

		$min = Palec_Settings::get_min_password_length();
		$err = new WP_Error();

		if ( strlen( $password ) < $min ) {
			$err->add(
				'palec_password_length',
				sprintf(
					/* translators: %d: min length */
					__( '<strong>Chyba</strong>: Heslo musí mít alespoň %d znaků.', 'palec-b-complex' ),
					$min
				)
			);
		}

		if ( ! preg_match( '/[a-z]/', $password ) || ! preg_match( '/[A-Z]/', $password ) ) {
			$err->add(
				'palec_password_case',
				__( '<strong>Chyba</strong>: Heslo musí obsahovat malá i velká písmena.', 'palec-b-complex' )
			);
		}

		if ( ! preg_match( '/\d/', $password ) ) {
			$err->add(
				'palec_password_digit',
				__( '<strong>Chyba</strong>: Heslo musí obsahovat alespoň jednu číslici.', 'palec-b-complex' )
			);
		}

		if ( ! preg_match( '/[^a-zA-Z0-9]/', $password ) ) {
			$err->add(
				'palec_password_special',
				__( '<strong>Chyba</strong>: Heslo musí obsahovat alespoň jeden speciální znak.', 'palec-b-complex' )
			);
		}

		return $err->has_errors() ? $err : null;
	}

	/**
	 * Profile / user-edit password changes.
	 *
	 * @param WP_Error $errors Errors.
	 * @param bool     $update Update flag.
	 * @param stdClass $user   User object being saved.
	 */
	public function validate_profile_password( $errors, $update, $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( empty( $_POST['pass1'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$roles = array();
		if ( ! empty( $user->role ) ) {
			$roles[] = $user->role;
		} elseif ( ! empty( $user->ID ) ) {
			$existing = get_userdata( $user->ID );
			if ( $existing ) {
				$roles = (array) $existing->roles;
			}
		}

		if ( ! $this->is_privileged_roles( $roles ) && empty( $_POST['role'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! empty( $_POST['role'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$roles[] = sanitize_key( wp_unslash( $_POST['role'] ) );
		}

		if ( ! $this->is_privileged_roles( $roles ) ) {
			return;
		}

		$password = (string) wp_unslash( $_POST['pass1'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$check    = $this->check_password( $password );
		if ( $check ) {
			foreach ( $check->get_error_codes() as $code ) {
				$errors->add( $code, $check->get_error_message( $code ) );
			}
		}
	}

	/**
	 * Registration form (if role ends up privileged — rare on front).
	 *
	 * @param WP_Error $errors   Errors.
	 * @param string   $sanitized Sanitized login.
	 * @param string   $email    Email.
	 * @return WP_Error
	 */
	public function validate_registration_password( $errors, $sanitized, $email ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( empty( $_POST['user_pass'] ) && empty( $_POST['pass1'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $errors;
		}

		$role = ! empty( $_POST['role'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_key( wp_unslash( $_POST['role'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: (string) get_option( 'default_role', 'subscriber' );

		if ( ! $this->is_privileged_roles( array( $role ) ) ) {
			return $errors;
		}

		$password = ! empty( $_POST['user_pass'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? (string) wp_unslash( $_POST['user_pass'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: (string) wp_unslash( $_POST['pass1'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$check = $this->check_password( $password );
		if ( $check ) {
			foreach ( $check->get_error_codes() as $code ) {
				$errors->add( $code, $check->get_error_message( $code ) );
			}
		}

		return $errors;
	}

	/**
	 * Password reset form.
	 *
	 * @param WP_Error $errors Errors.
	 * @param WP_User  $user   User.
	 */
	public function validate_reset_password( $errors, $user ) {
		if ( ! $user instanceof WP_User || ! $this->is_privileged_roles( $user->roles ) ) {
			return;
		}

		if ( empty( $_POST['pass1'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$password = (string) wp_unslash( $_POST['pass1'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$check    = $this->check_password( $password );
		if ( $check ) {
			foreach ( $check->get_error_codes() as $code ) {
				$errors->add( $code, $check->get_error_message( $code ) );
			}
		}
	}
}
