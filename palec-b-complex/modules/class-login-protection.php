<?php
/**
 * Login protection: math captcha, limit login attempts, email 2FA for admins.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login protection module.
 */
class Palec_Login_Protection {

	const CAPTCHA_COOKIE = 'palec_captcha_token';
	const OTP_COOKIE     = 'palec_otp_token';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'login_form', array( $this, 'render_captcha_field' ) );
		add_action( 'login_form_palec_otp', array( $this, 'render_otp_page' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_styles' ) );

		// Must run AFTER core password auth (priority 20): earlier WP_Error is overwritten by WP_User.
		add_filter( 'authenticate', array( $this, 'check_lockout' ), 30, 3 );
		add_filter( 'authenticate', array( $this, 'verify_captcha' ), 35, 3 );
		add_filter( 'authenticate', array( $this, 'intercept_for_2fa' ), 99, 3 );

		add_action( 'wp_login_failed', array( $this, 'record_failed_login' ) );
		add_action( 'wp_login', array( $this, 'clear_failed_login' ), 10, 2 );

		add_action( 'login_init', array( $this, 'handle_otp_submit' ) );
	}

	/**
	 * Max failed attempts before lockout.
	 *
	 * @return int
	 */
	private function max_attempts() {
		return Palec_Settings::get_login_max_attempts();
	}

	/**
	 * Lockout duration in seconds.
	 *
	 * @return int
	 */
	private function lockout_seconds() {
		return Palec_Settings::get_login_lockout_minutes() * MINUTE_IN_SECONDS;
	}

	/**
	 * Client IP (best effort).
	 *
	 * @return string
	 */
	private function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		return $ip;
	}

	/**
	 * Transient key for failed attempts.
	 *
	 * @return string
	 */
	private function fail_key() {
		return 'palec_login_fail_' . md5( $this->client_ip() );
	}

	/**
	 * Transient key for lockout flag.
	 *
	 * @return string
	 */
	private function lockout_key() {
		return 'palec_login_lock_' . md5( $this->client_ip() );
	}

	/**
	 * Whether 2FA is enabled.
	 *
	 * @return bool
	 */
	private function is_2fa_enabled() {
		return Palec_Settings::is_2fa_enabled();
	}

	/**
	 * Enqueue minimal login styles for captcha/OTP UI.
	 */
	public function enqueue_login_styles() {
		// Inline is enough; agency module may load login.css separately.
		$css = '.palec-login-field{margin-bottom:16px}.palec-login-field label{display:block;margin-bottom:4px}.palec-captcha-q{font-weight:600}';
		wp_add_inline_style( 'login', $css );
	}

	/* -------------------------------------------------------------------------
	 * Math captcha
	 * ---------------------------------------------------------------------- */

	/**
	 * Create or reuse captcha challenge; returns [token, question].
	 *
	 * @return array{0:string,1:string}
	 */
	private function get_or_create_captcha() {
		$token = isset( $_COOKIE[ self::CAPTCHA_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::CAPTCHA_COOKIE ] ) ) : '';

		if ( $token ) {
			$data = get_transient( 'palec_captcha_' . $token );
			if ( is_array( $data ) && isset( $data['a'], $data['b'] ) ) {
				$question = sprintf( '%d + %d', (int) $data['a'], (int) $data['b'] );
				return array( $token, $question );
			}
		}

		$a     = wp_rand( 1, 9 );
		$b     = wp_rand( 1, 9 );
		$token = wp_generate_password( 32, false, false );

		set_transient(
			'palec_captcha_' . $token,
			array(
				'a'   => $a,
				'b'   => $b,
				'sum' => $a + $b,
			),
			10 * MINUTE_IN_SECONDS
		);

		$this->set_cookie( self::CAPTCHA_COOKIE, $token, 10 * MINUTE_IN_SECONDS );

		return array( $token, sprintf( '%d + %d', $a, $b ) );
	}

	/**
	 * Render captcha field on the login form (not on OTP step).
	 */
	public function render_captcha_field() {
		if ( isset( $_GET['action'] ) && 'palec_otp' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		list( , $question ) = $this->get_or_create_captcha();
		?>
		<p class="palec-login-field">
			<label for="palec_captcha">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: math question like "3 + 7" */
						__( 'Ověření: Kolik je %s?', 'palec-b-complex' ),
						$question
					)
				);
				?>
			</label>
			<input type="number" name="palec_captcha" id="palec_captcha" class="input" value="" size="20" autocomplete="off" required />
		</p>
		<?php
	}

	/**
	 * Verify captcha during authentication.
	 *
	 * @param WP_User|WP_Error|null $user     User or error.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function verify_captcha( $user, $username, $password ) {
		if ( empty( $username ) && empty( $password ) ) {
			return $user;
		}

		// Skip during OTP completion (password already verified).
		if ( isset( $_POST['palec_otp_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $user;
		}

		// Always enforce captcha on credential submit (even if password already failed).
		$token  = isset( $_COOKIE[ self::CAPTCHA_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::CAPTCHA_COOKIE ] ) ) : '';
		$answer = isset( $_POST['palec_captcha'] ) ? (int) wp_unslash( $_POST['palec_captcha'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$data = $token ? get_transient( 'palec_captcha_' . $token ) : false;

		if ( ! is_array( $data ) || ! isset( $data['sum'] ) || null === $answer || (int) $data['sum'] !== $answer ) {
			return new WP_Error(
				'palec_captcha_failed',
				__( '<strong>Chyba</strong>: Nesprávná odpověď na ověřovací příklad.', 'palec-b-complex' )
			);
		}

		// One-time use: rotate challenge after successful check.
		delete_transient( 'palec_captcha_' . $token );

		return $user;
	}

	/* -------------------------------------------------------------------------
	 * Limit login attempts
	 * ---------------------------------------------------------------------- */

	/**
	 * Block authentication when IP is locked out.
	 *
	 * @param WP_User|WP_Error|null $user     User or error.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function check_lockout( $user, $username, $password ) {
		if ( empty( $username ) && empty( $password ) ) {
			return $user;
		}

		if ( isset( $_POST['palec_otp_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $user;
		}

		if ( get_transient( $this->lockout_key() ) ) {
			return new WP_Error(
				'palec_locked_out',
				sprintf(
					/* translators: %d: lockout minutes */
					__( '<strong>Chyba</strong>: Příliš mnoho neúspěšných pokusů. Zkuste to znovu za %d minut.', 'palec-b-complex' ),
					(int) ceil( $this->lockout_seconds() / MINUTE_IN_SECONDS )
				)
			);
		}

		return $user;
	}

	/**
	 * Increment failure counter / set lockout.
	 *
	 * @param string $username Username that failed.
	 */
	public function record_failed_login( $username ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$key   = $this->fail_key();
		$count = (int) get_transient( $key );
		++$count;
		set_transient( $key, $count, $this->lockout_seconds() );

		if ( $count >= $this->max_attempts() ) {
			set_transient( $this->lockout_key(), 1, $this->lockout_seconds() );
			delete_transient( $key );
		}
	}

	/**
	 * Clear failure counters on successful login.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 */
	public function clear_failed_login( $user_login, $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		delete_transient( $this->fail_key() );
		delete_transient( $this->lockout_key() );
	}

	/* -------------------------------------------------------------------------
	 * Email 2FA for administrators
	 * ---------------------------------------------------------------------- */

	/**
	 * After password success, require email OTP for users with manage_options.
	 *
	 * @param WP_User|WP_Error|null $user     User or error.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function intercept_for_2fa( $user, $username, $password ) {
		if ( ! $this->is_2fa_enabled() ) {
			return $user;
		}

		if ( is_wp_error( $user ) || ! $user instanceof WP_User ) {
			return $user;
		}

		if ( empty( $username ) && empty( $password ) ) {
			return $user;
		}

		// Completing OTP step — handled in handle_otp_submit via wp_signon path skip.
		if ( isset( $_POST['palec_otp_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $user;
		}

		if ( ! user_can( $user, 'manage_options' ) ) {
			return $user;
		}

		$this->start_otp_challenge( $user );

		wp_safe_redirect( site_url( 'wp-login.php?action=palec_otp', 'login_post' ) );
		exit;
	}

	/**
	 * Generate OTP, store transient, email user, set cookie.
	 *
	 * @param WP_User $user User.
	 */
	private function start_otp_challenge( WP_User $user ) {
		$code  = (string) wp_rand( 100000, 999999 );
		$token = wp_generate_password( 32, false, false );

		set_transient(
			'palec_otp_' . $token,
			array(
				'user_id' => $user->ID,
				'code'    => $code,
				'tries'   => 0,
			),
			10 * MINUTE_IN_SECONDS
		);

		$this->set_cookie( self::OTP_COOKIE, $token, 10 * MINUTE_IN_SECONDS );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Přihlašovací ověřovací kód', 'palec-b-complex' ),
			wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES )
		);

		$message = sprintf(
			/* translators: 1: user display name, 2: OTP code */
			__( "Dobrý den %1\$s,\n\nVáš ověřovací kód pro přihlášení je: %2\$s\n\nKód platí 10 minut. Pokud jste o přihlášení nežádali, ignorujte tento e-mail.\n", 'palec-b-complex' ),
			$user->display_name,
			$code
		);

		wp_mail( $user->user_email, $subject, $message );
	}

	/**
	 * Custom login action: show OTP form.
	 */
	public function render_otp_page() {
		$message = '<p class="message">' . esc_html__( 'Na váš e-mail jsme odeslali šestimístný kód. Zadejte jej níže.', 'palec-b-complex' ) . '</p>';

		if ( isset( $_GET['palec_otp_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$message = '<div id="login_error"><strong>' . esc_html__( 'Chyba', 'palec-b-complex' ) . '</strong>: ' .
				esc_html__( 'Neplatný ověřovací kód. Zkuste to znovu.', 'palec-b-complex' ) . '</div>' . $message;
		}

		login_header(
			__( 'Ověření přihlášení', 'palec-b-complex' ),
			$message
		);
		?>
		<form name="palecotpform" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php?action=palec_otp', 'login_post' ) ); ?>" method="post">
			<p class="palec-login-field">
				<label for="palec_otp_code"><?php esc_html_e( 'Ověřovací kód', 'palec-b-complex' ); ?></label>
				<input type="text" name="palec_otp_code" id="palec_otp_code" class="input" value="" size="20" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" required />
			</p>
			<?php wp_nonce_field( 'palec_otp_verify', 'palec_otp_nonce' ); ?>
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Ověřit a přihlásit', 'palec-b-complex' ); ?>" />
			</p>
		</form>
		<?php
		login_footer();
		exit;
	}

	/**
	 * Process OTP form submission.
	 */
	public function handle_otp_submit() {
		if ( ! isset( $_GET['action'] ) || 'palec_otp' !== $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		// Display form (GET) is handled by login_form_palec_otp.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}

		if ( ! isset( $_POST['palec_otp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['palec_otp_nonce'] ) ), 'palec_otp_verify' ) ) {
			wp_die( esc_html__( 'Neplatný bezpečnostní token. Zkuste se přihlásit znovu.', 'palec-b-complex' ) );
		}

		$token = isset( $_COOKIE[ self::OTP_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::OTP_COOKIE ] ) ) : '';
		$code  = isset( $_POST['palec_otp_code'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['palec_otp_code'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$data = $token ? get_transient( 'palec_otp_' . $token ) : false;

		if ( ! is_array( $data ) || empty( $data['user_id'] ) || empty( $data['code'] ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$data['tries'] = isset( $data['tries'] ) ? (int) $data['tries'] + 1 : 1;

		if ( $data['tries'] > 5 ) {
			delete_transient( 'palec_otp_' . $token );
			$this->clear_cookie( self::OTP_COOKIE );
			wp_die( esc_html__( 'Příliš mnoho neplatných pokusů o ověření. Přihlaste se znovu.', 'palec-b-complex' ) );
		}

		if ( ! hash_equals( (string) $data['code'], (string) $code ) ) {
			set_transient( 'palec_otp_' . $token, $data, 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( site_url( 'wp-login.php?action=palec_otp&palec_otp_error=1', 'login_post' ) );
			exit;
		}

		delete_transient( 'palec_otp_' . $token );
		$this->clear_cookie( self::OTP_COOKIE );
		$this->clear_cookie( self::CAPTCHA_COOKIE );

		$user = get_user_by( 'id', (int) $data['user_id'] );
		if ( ! $user ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		do_action( 'wp_login', $user->user_login, $user );

		wp_safe_redirect( admin_url() );
		exit;
	}

	/**
	 * Set an HTTP cookie compatible with WP cookie path.
	 *
	 * @param string $name   Cookie name.
	 * @param string $value  Value.
	 * @param int    $expire Lifetime in seconds from now.
	 */
	private function set_cookie( $name, $value, $expire ) {
		if ( headers_sent() ) {
			return;
		}

		$options = array(
			'expires'  => time() + (int) $expire,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);

		// SITECOOKIEPATH for login on some installs.
		setcookie( $name, $value, $options );
		if ( COOKIEPATH !== SITECOOKIEPATH ) {
			$options['path'] = SITECOOKIEPATH;
			setcookie( $name, $value, $options );
		}

		$_COOKIE[ $name ] = $value;
	}

	/**
	 * Clear a cookie.
	 *
	 * @param string $name Cookie name.
	 */
	private function clear_cookie( $name ) {
		if ( headers_sent() ) {
			return;
		}

		$options = array(
			'expires'  => time() - YEAR_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( $name, '', $options );
		if ( COOKIEPATH !== SITECOOKIEPATH ) {
			$options['path'] = SITECOOKIEPATH;
			setcookie( $name, '', $options );
		}
		unset( $_COOKIE[ $name ] );
	}
}
