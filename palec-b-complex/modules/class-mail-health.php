<?php
/**
 * Outbound mail health checks and admin warnings.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mail health module.
 */
class Palec_Mail_Health {

	const OPTION_STATUS = 'palec_mail_health_status';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
		add_action( 'admin_post_palec_mail_test', array( $this, 'handle_test' ) );
		add_action( 'wp_mail_failed', array( $this, 'on_mail_failed' ) );
		add_filter( 'wp_mail_from', array( $this, 'filter_mail_from' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_mail_from_name' ) );
	}

	/**
	 * Override From e-mail when configured.
	 *
	 * @param string $from Default from.
	 * @return string
	 */
	public function filter_mail_from( $from ) {
		$custom = trim( (string) Palec_Settings::get( 'mail_from_email', '' ) );
		return is_email( $custom ) ? $custom : $from;
	}

	/**
	 * Override From name when configured.
	 *
	 * @param string $name Default name.
	 * @return string
	 */
	public function filter_mail_from_name( $name ) {
		$custom = trim( (string) Palec_Settings::get( 'mail_from_name', '' ) );
		return '' !== $custom ? $custom : $name;
	}

	/**
	 * Store failure details.
	 *
	 * @param WP_Error $error Error.
	 */
	public function on_mail_failed( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}

		update_option(
			self::OPTION_STATUS,
			array(
				'ok'      => 0,
				'message' => $error->get_error_message(),
				'time'    => time(),
			),
			false
		);
	}

	/**
	 * Admin notice when last check failed.
	 */
	public function maybe_show_notice() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			return;
		}

		$status = get_option( self::OPTION_STATUS, null );
		if ( ! is_array( $status ) || ! empty( $status['ok'] ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo '<strong>' . esc_html__( 'B-Complex — e-mail nefunguje:', 'palec-b-complex' ) . '</strong> ';
		echo esc_html( isset( $status['message'] ) ? $status['message'] : __( 'Odchozí pošta selhala.', 'palec-b-complex' ) );
		echo ' ';
		echo esc_html__( '2FA a bezpečnostní alerty nemusí dorazit. Nastavte SMTP nebo ověřte serverové mailování.', 'palec-b-complex' );
		echo '</p></div>';
	}

	/**
	 * Send a test message from settings.
	 */
	public function handle_test() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}

		check_admin_referer( 'palec_mail_test' );

		$to      = Palec_Settings::get_alert_email();
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] B-Complex test e-mailu', 'palec-b-complex' ),
			wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES )
		);
		$body = __( 'Toto je test odchozí pošty z pluginu Palec.net B-Complex. Pokud e-mail vidíte, doručování funguje.', 'palec-b-complex' );

		$sent = wp_mail( $to, $subject, $body );

		if ( $sent ) {
			update_option(
				self::OPTION_STATUS,
				array(
					'ok'      => 1,
					'message' => __( 'Testovací e-mail byl odeslán.', 'palec-b-complex' ),
					'time'    => time(),
				),
				false
			);
			$flag = 'palec_mail_ok';
		} else {
			// on_mail_failed() has stored the reason, unless another plugin stopped the message.
			$status = get_option( self::OPTION_STATUS );
			if ( ! is_array( $status ) || ! empty( $status['ok'] ) ) {
				update_option(
					self::OPTION_STATUS,
					array(
						'ok'      => 0,
						'message' => __( 'wp_mail() vrátilo neúspěch. Zkontrolujte SMTP / server.', 'palec-b-complex' ),
						'time'    => time(),
					),
					false
				);
			}
			$flag = 'palec_mail_fail';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'palec-b-complex',
					$flag  => 1,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
