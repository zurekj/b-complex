<?php
/**
 * Proof that outbound mail really arrives, required before e-mail 2FA is enforced.
 *
 * wp_mail() returning true only means the server accepted the message. The only
 * reliable proof is a code that an administrator received and typed back.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mail verification gate for 2FA.
 */
class Palec_Mail_Verification {

	const OPTION       = 'palec_2fa_mail_state';
	const CODE_PREFIX  = 'palec_mail_code_';
	const ERROR_PREFIX = 'palec_mail_code_error_';
	const CODE_TTL     = 15 * MINUTE_IN_SECONDS;
	const MAX_TRIES    = 5;

	/**
	 * Transport details of the last message: array{mailer:string,auth:bool,host:string}|null.
	 *
	 * @var array|null
	 */
	private static $transport = null;

	/**
	 * Last wp_mail() error.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Hook registrations.
	 */
	public static function init() {
		self::ensure_state();

		add_action( 'admin_post_palec_2fa_send_code', array( __CLASS__, 'handle_send' ) );
		add_action( 'admin_post_palec_2fa_verify_code', array( __CLASS__, 'handle_verify' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		add_action( 'update_option_' . Palec_Settings::OPTION_KEY, array( __CLASS__, 'on_settings_changed' ), 10, 2 );
	}

	/**
	 * Another SMTP account needs a new proof: if it did not deliver, administrators
	 * would be locked out waiting for a code.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public static function on_settings_changed( $old, $new ) {
		require_once PALEC_PATH . 'modules/class-smtp.php';
		$old = array_merge( Palec_Settings::defaults(), is_array( $old ) ? $old : array() );
		$new = array_merge( Palec_Settings::defaults(), is_array( $new ) ? $new : array() );
		if ( ! $old['smtp_enabled'] && ! $new['smtp_enabled'] ) {
			return;
		}
		foreach ( Palec_SMTP::KEYS as $key ) {
			if ( (string) $old[ $key ] !== (string) $new[ $key ] ) {
				self::save( 'pending' );
				return;
			}
		}
	}

	/**
	 * Plugin activation: 2FA waits until mail is verified, so nobody gets locked out.
	 */
	public static function on_activation() {
		if ( 'verified' !== self::status() ) {
			self::save( 'pending' );
		}
	}

	/**
	 * First run after an in-place update (no activation hook fires then).
	 *
	 * Sites that already ran the plugin keep 2FA on ("legacy"): an update must not
	 * silently remove protection. Fresh installs wait for verification.
	 */
	private static function ensure_state() {
		if ( '' !== self::status() ) {
			return;
		}

		$has_run_before = false !== get_option( Palec_Settings::OPTION_KEY, false )
			|| false !== get_option( 'palec_file_hashes', false )
			|| false !== get_option( 'palec_monitor_active_plugins', false );

		self::save( $has_run_before ? 'legacy' : 'pending' );
	}

	/**
	 * Current status: verified | legacy | pending | '' (not set yet).
	 *
	 * @return string
	 */
	public static function status() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) && isset( $state['status'] ) ? (string) $state['status'] : '';
	}

	/**
	 * Whether 2FA may be enforced.
	 *
	 * @return bool
	 */
	public static function allows_2fa() {
		return in_array( self::status(), array( 'verified', 'legacy' ), true );
	}

	/**
	 * Store a successful proof of delivery.
	 *
	 * @param string     $email     Address that received the code.
	 * @param array|null $transport Transport details, if known.
	 */
	public static function mark_verified( $email, $transport = null ) {
		self::save(
			'verified',
			array(
				'email'     => $email,
				'time'      => time(),
				'transport' => $transport,
			)
		);
	}

	/**
	 * Persist state.
	 *
	 * @param string $status Status.
	 * @param array  $extra  Extra data.
	 */
	private static function save( $status, $extra = array() ) {
		update_option( self::OPTION, array_merge( array( 'status' => $status ), $extra ) );
	}

	/**
	 * Remember how the message is being sent.
	 *
	 * @param object $phpmailer PHPMailer instance.
	 */
	public static function capture_transport( $phpmailer ) {
		self::$transport = array(
			'mailer' => (string) $phpmailer->Mailer, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'auth'   => 'smtp' === $phpmailer->Mailer && ! empty( $phpmailer->SMTPAuth ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'host'   => 'smtp' === $phpmailer->Mailer ? (string) $phpmailer->Host : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		);
	}

	/**
	 * Remember the wp_mail() error.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function capture_error( $error ) {
		self::$error = is_wp_error( $error ) ? $error->get_error_message() : '';
	}

	/**
	 * Human description of the mail transport.
	 *
	 * @param array|null $transport Transport details.
	 * @return string
	 */
	private static function describe_transport( $transport ) {
		if ( ! is_array( $transport ) || empty( $transport['mailer'] ) ) {
			return __( 'Způsob odesílání se nepodařilo zjistit (nejspíš poštovní plugin s vlastním API).', 'palec-b-complex' );
		}
		if ( ! empty( $transport['auth'] ) ) {
			/* translators: %s: SMTP host */
			return sprintf( __( 'Odesílá se přes SMTP s ověřením (%s).', 'palec-b-complex' ), $transport['host'] );
		}
		if ( 'smtp' === $transport['mailer'] ) {
			/* translators: %s: SMTP host */
			return sprintf( __( 'Pozor: odesílá se přes SMTP bez ověření (%s).', 'palec-b-complex' ), $transport['host'] );
		}
		return __( 'Pozor: odesílá se funkcí PHP mail() bez SMTP ověření. Zprávy mohou končit ve spamu, doporučujeme nastavit SMTP.', 'palec-b-complex' );
	}

	/**
	 * Send a verification code to the current administrator (the address 2FA would use).
	 */
	public static function handle_send() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_2fa_send_code' );

		$user = wp_get_current_user();
		$code = (string) wp_rand( 100000, 999999 );

		self::$transport = null;
		self::$error     = '';
		add_action( 'phpmailer_init', array( __CLASS__, 'capture_transport' ), PHP_INT_MAX );
		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );

		$sent = wp_mail(
			$user->user_email,
			sprintf(
				/* translators: %s: site name */
				__( '[%s] Ověření pošty pro 2FA', 'palec-b-complex' ),
				wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES )
			),
			sprintf(
				/* translators: %s: code */
				__( "Ověřovací kód: %s\n\nZadejte ho v Nastavení → B-Complex. Teprve potom se zapne dvoufázové přihlášení. Kód platí 15 minut.\n", 'palec-b-complex' ),
				$code
			)
		);

		if ( ! $sent ) {
			delete_transient( self::CODE_PREFIX . $user->ID );
			set_transient( self::ERROR_PREFIX . $user->ID, self::$error ? self::$error : 'wp_mail()', self::CODE_TTL );
			self::redirect( 'send_failed' );
		}

		set_transient(
			self::CODE_PREFIX . $user->ID,
			array(
				'code'      => $code,
				'email'     => $user->user_email,
				'tries'     => 0,
				'transport' => self::$transport,
			),
			self::CODE_TTL
		);
		self::redirect( 'sent' );
	}

	/**
	 * Check the typed code.
	 */
	public static function handle_verify() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_2fa_verify_code' );

		$user = wp_get_current_user();
		$key  = self::CODE_PREFIX . $user->ID;
		$data = get_transient( $key );
		$code = isset( $_POST['palec_mail_code'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['palec_mail_code'] ) ) ) : '';

		if ( ! is_array( $data ) || empty( $data['code'] ) || $data['email'] !== $user->user_email ) {
			self::redirect( 'expired' );
		}

		if ( ! hash_equals( (string) $data['code'], (string) $code ) ) {
			++$data['tries'];
			if ( $data['tries'] >= self::MAX_TRIES ) {
				delete_transient( $key );
				self::redirect( 'expired' );
			}
			set_transient( $key, $data, self::CODE_TTL );
			self::redirect( 'wrong' );
		}

		delete_transient( $key );
		self::mark_verified( $data['email'], $data['transport'] );
		self::redirect( 'verified' );
	}

	/**
	 * Back to the 2FA block in settings.
	 *
	 * @param string $result Result key.
	 */
	private static function redirect( $result ) {
		wp_safe_redirect( admin_url( 'options-general.php?page=palec-b-complex&palec_2fa=' . $result . '#palec-2fa' ) );
		exit;
	}

	/**
	 * Tell administrators that 2FA is switched on but not enforced yet.
	 */
	public static function maybe_show_notice() {
		if ( ! Palec_Settings::current_user_can_manage() || ! Palec_Settings::is_2fa_requested() || self::allows_2fa() ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'B-Complex: dvoufázové přihlášení zatím neběží.', 'palec-b-complex' ),
			esc_html__( 'Nejdřív ověřte, že z webu dorazí e-mail.', 'palec-b-complex' ),
			esc_url( admin_url( 'options-general.php?page=palec-b-complex#palec-2fa' ) ),
			esc_html__( 'Ověřit poštu', 'palec-b-complex' )
		);
	}

	/**
	 * One-line status for the settings screen.
	 *
	 * @return string
	 */
	public static function status_text() {
		if ( ! Palec_Settings::is_2fa_requested() ) {
			return __( 'Stav: 2FA je vypnutá.', 'palec-b-complex' );
		}
		if ( ! Palec_Settings::is_module_enabled( 'login_protection' ) ) {
			return __( 'Stav: 2FA neběží, protože je vypnutý modul Ochrana přihlášení.', 'palec-b-complex' );
		}
		switch ( self::status() ) {
			case 'verified':
				$state = get_option( self::OPTION, array() );
				return sprintf(
					/* translators: 1: e-mail, 2: date */
					__( 'Stav: 2FA běží, pošta ověřena (%1$s, %2$s).', 'palec-b-complex' ),
					isset( $state['email'] ) ? $state['email'] : '',
					isset( $state['time'] ) ? wp_date( 'j. n. Y H:i', (int) $state['time'] ) : ''
				);
			case 'legacy':
				return __( 'Stav: 2FA běží z předchozí verze, pošta zatím nebyla ověřena. Doporučujeme ji ověřit na kartě Nástroje a nápověda.', 'palec-b-complex' );
			default:
				return __( 'Stav: 2FA čeká na ověření pošty (karta Nástroje a nápověda). Do té doby se přihlašuje bez kódu.', 'palec-b-complex' );
		}
	}

	/**
	 * Tools block: send a code, type it back.
	 */
	public static function render_tool() {
		$user   = wp_get_current_user();
		$result = isset( $_GET['palec_2fa'] ) ? sanitize_key( wp_unslash( $_GET['palec_2fa'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = get_transient( self::CODE_PREFIX . $user->ID );
		$state  = get_option( self::OPTION, array() );

		$messages = array(
			'sent'        => __( 'Kód byl odeslán. Zkontrolujte schránku i spam a opište ho níže.', 'palec-b-complex' ),
			'send_failed' => __( 'E-mail se nepodařilo odeslat. Nastavte SMTP a zkuste to znovu.', 'palec-b-complex' ) . ' ' . (string) get_transient( self::ERROR_PREFIX . $user->ID ),
			'wrong'       => __( 'Kód nesouhlasí.', 'palec-b-complex' ),
			'expired'     => __( 'Kód vypršel nebo byl zadán mnohokrát špatně. Pošlete si nový.', 'palec-b-complex' ),
			'verified'    => __( 'Pošta je ověřená.', 'palec-b-complex' ),
		);
		?>
		<div class="palec-tools-block" id="palec-2fa">
			<p><strong><?php esc_html_e( 'Ověření pošty pro 2FA', 'palec-b-complex' ); ?></strong></p>
			<p class="description"><?php echo esc_html( self::status_text() ); ?></p>
			<?php if ( isset( $messages[ $result ] ) ) : ?>
				<p><strong><?php echo esc_html( $messages[ $result ] ); ?></strong></p>
			<?php endif; ?>
			<?php if ( is_array( $data ) ) : ?>
				<p class="description"><?php echo esc_html( self::describe_transport( $data['transport'] ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 12px;">
					<input type="hidden" name="action" value="palec_2fa_verify_code" />
					<?php wp_nonce_field( 'palec_2fa_verify_code' ); ?>
					<label for="palec_mail_code"><?php esc_html_e( 'Kód z e-mailu', 'palec-b-complex' ); ?></label>
					<input type="text" name="palec_mail_code" id="palec_mail_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required />
					<?php submit_button( __( 'Ověřit', 'palec-b-complex' ), 'primary', 'submit', false ); ?>
				</form>
			<?php elseif ( 'verified' === self::status() && isset( $state['transport'] ) ) : ?>
				<p class="description"><?php echo esc_html( self::describe_transport( $state['transport'] ) ); ?></p>
			<?php endif; ?>
			<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_2fa_send_code' ), 'palec_2fa_send_code' ) ); ?>">
				<?php
				/* translators: %s: e-mail */
				echo esc_html( sprintf( __( 'Poslat kód na %s', 'palec-b-complex' ), $user->user_email ) );
				?>
			</a>
		</div>
		<?php
	}
}
