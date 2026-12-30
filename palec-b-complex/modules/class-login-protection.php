<?php
/**
 * Login protection: country limit, math captcha, limit login attempts, email 2FA for admins.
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
	 * Captcha challenge created during the current request: [ token, question ].
	 *
	 * @var array{0:string,1:string}|null
	 */
	private $captcha_challenge = null;

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( Palec_Settings::is_login_country_limited() ) {
			add_action( 'login_init', array( $this, 'enforce_login_country' ), 0 );
		}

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
		add_action( 'login_init', array( $this, 'maybe_resume_otp' ), 20 );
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
	 * Refuse wp-login.php to visitors outside the allowed countries.
	 */
	public function enforce_login_country() {
		if ( $this->is_public_login_action() ) {
			return;
		}

		$check = Palec_Client_IP::check_login_country();
		if ( $check['allowed'] ) {
			return;
		}

		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: IP address */
					__( 'Přihlášení je povolené jen z České republiky a Slovenska. Pokud se potřebujete přihlásit odjinud, pošlete správci webu svou IP adresu: %s', 'palec-b-complex' ),
					$check['ip']
				)
			),
			esc_html__( 'Přístup odepřen', 'palec-b-complex' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Actions of wp-login.php meant for ordinary visitors: logging out, the form of
	 * a password-protected post and the confirmation of a privacy request.
	 *
	 * GET and POST are both checked: the OTP step reads GET only, so a mismatched
	 * pair must not slip through.
	 *
	 * @return bool
	 */
	private function is_public_login_action() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( isset( $_GET['key'] ) || isset( $_GET['checkemail'] ) ) {
			return false; // Core switches to another action.
		}

		$actions = array();
		if ( isset( $_GET['action'] ) ) {
			$actions[] = $_GET['action'];
		}
		if ( isset( $_POST['action'] ) ) {
			$actions[] = $_POST['action'];
		}
		// phpcs:enable

		foreach ( $actions as $action ) {
			if ( ! in_array( $action, array( 'logout', 'postpass', 'confirmaction' ), true ) ) {
				return false;
			}
		}
		return ! empty( $actions );
	}

	/**
	 * Visitor IP; behind Cloudflare the real one, not the shared proxy address.
	 *
	 * @return string
	 */
	private function client_ip() {
		$ip = Palec_Client_IP::get();
		return '' !== $ip ? $ip : '0.0.0.0';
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
	 * Whether the current request is the WordPress login screen.
	 *
	 * @return bool
	 */
	private function is_wp_login_request() {
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return true;
		}

		$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? (string) wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) : '';
		return '' !== $script && 'wp-login.php' === basename( $script );
	}

	/**
	 * AJAX / REST auth (Wordfence preflight, etc.) must not redirect or send OTP.
	 *
	 * @return bool
	 */
	private function is_ajax_auth_request() {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		return false;
	}

	/**
	 * Login URL for the email OTP step.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private function otp_url( $args = array() ) {
		$args['action'] = 'palec_otp';
		return add_query_arg( $args, site_url( 'wp-login.php', 'login_post' ) );
	}

	/**
	 * Create a captcha challenge for the current request; returns [token, question].
	 *
	 * Token is stored server-side (transient) and sent back in a hidden form field.
	 * A cookie cannot be used here: login_form runs after HTML output, so Set-Cookie
	 * would be dropped by headers_sent() and every correct answer would fail.
	 *
	 * @return array{0:string,1:string}
	 */
	private function get_or_create_captcha() {
		if ( is_array( $this->captcha_challenge ) ) {
			return $this->captcha_challenge;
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

		$this->captcha_challenge = array( $token, sprintf( '%d + %d', $a, $b ) );

		return $this->captcha_challenge;
	}

	/**
	 * Render captcha field on the login form (not on OTP step).
	 */
	public function render_captcha_field() {
		if ( isset( $_GET['action'] ) && 'palec_otp' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		list( $token, $question ) = $this->get_or_create_captcha();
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
			<input type="hidden" name="palec_captcha_token" value="<?php echo esc_attr( $token ); ?>" />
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

		if ( ! $this->is_wp_login_request() ) {
			return $user;
		}

		if ( is_wp_error( $user ) && 'palec_locked_out' === $user->get_error_code() ) {
			return $user;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- login form has no nonce; token is the challenge id.
		$token = isset( $_POST['palec_captcha_token'] ) ? sanitize_text_field( wp_unslash( $_POST['palec_captcha_token'] ) ) : '';
		if ( ! $token && isset( $_COOKIE[ self::CAPTCHA_COOKIE ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_COOKIE[ self::CAPTCHA_COOKIE ] ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw    = isset( $_POST['palec_captcha'] ) ? trim( (string) wp_unslash( $_POST['palec_captcha'] ) ) : '';
		$answer = ( '' !== $raw && is_numeric( $raw ) ) ? (int) $raw : null;

		$data  = $token ? get_transient( 'palec_captcha_' . $token ) : false;
		$valid = is_array( $data ) && isset( $data['sum'] ) && null !== $answer && (int) $data['sum'] === $answer;

		if ( $token ) {
			delete_transient( 'palec_captcha_' . $token );
		}

		if ( ! $valid ) {
			return new WP_Error(
				'palec_captcha_failed',
				__( '<strong>Chyba</strong>: Nesprávná odpověď na ověřovací příklad.', 'palec-b-complex' )
			);
		}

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

		// Wordfence (and similar) first authenticate via AJAX. A redirect here
		// sends the e-mail but leaves the browser on wp-login.php with captcha.
		if ( $this->is_ajax_auth_request() || ! $this->is_wp_login_request() ) {
			return $user;
		}

		if ( ! user_can( $user, 'manage_options' ) ) {
			return $user;
		}

		if ( ! $this->start_otp_challenge( $user ) ) {
			return new WP_Error(
				'palec_otp_mail_failed',
				__( '<strong>Chyba</strong>: Ověřovací kód se nepodařilo odeslat, web nemůže posílat e-maily. Správce webu může 2FA dočasně vypnout řádkem define( \'PALEC_DISABLE_2FA\', true ); ve wp-config.php.', 'palec-b-complex' )
			);
		}

		wp_safe_redirect( $this->otp_url() );
		exit;
	}

	/**
	 * If an OTP challenge is already pending, show that form instead of captcha.
	 */
	public function maybe_resume_otp() {
		if ( $this->is_ajax_auth_request() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['palec_cancel_otp'] ) ) {
			$this->clear_pending_otp();
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['action'] ) && 'palec_otp' === $_GET['action'] ) {
			return;
		}

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ( isset( $_POST['log'] ) || isset( $_POST['pwd'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! $this->get_pending_otp() ) {
			return;
		}

		wp_safe_redirect( $this->otp_url() );
		exit;
	}

	/**
	 * Generate OTP, store transient, email user, set cookie.
	 *
	 * @param WP_User $user User.
	 * @return bool False when the e-mail could not be sent.
	 */
	private function start_otp_challenge( WP_User $user ) {
		$existing = $this->get_pending_otp();
		if ( is_array( $existing ) && (int) $existing['user_id'] === (int) $user->ID ) {
			return true;
		}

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

		if ( ! wp_mail( $user->user_email, $subject, $message ) ) {
			$this->clear_pending_otp();
			return false;
		}

		return true;
	}

	/**
	 * Custom login action: show OTP form.
	 */
	public function render_otp_page() {
		if ( ! $this->get_pending_otp() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$message = '<p class="message">' . esc_html__( 'Na váš e-mail jsme odeslali šestimístný kód. Zadejte jej níže.', 'palec-b-complex' ) . '</p>';

		if ( isset( $_GET['palec_otp_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$message = '<div id="login_error"><strong>' . esc_html__( 'Chyba', 'palec-b-complex' ) . '</strong>: ' .
				esc_html__( 'Neplatný ověřovací kód. Zkuste to znovu.', 'palec-b-complex' ) . '</div>' . $message;
		}

		login_header(
			__( 'Ověření přihlášení', 'palec-b-complex' ),
			$message
		);

		$token = $this->otp_token_from_request();
		?>
		<form name="palecotpform" id="loginform" action="<?php echo esc_url( $this->otp_url() ); ?>" method="post">
			<p class="palec-login-field">
				<label for="palec_otp_code"><?php esc_html_e( 'Ověřovací kód z e-mailu', 'palec-b-complex' ); ?></label>
				<input type="text" name="palec_otp_code" id="palec_otp_code" class="input" value="" size="20" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" required />
			</p>
			<?php if ( $token ) : ?>
				<input type="hidden" name="palec_otp_token" value="<?php echo esc_attr( $token ); ?>" />
			<?php endif; ?>
			<?php wp_nonce_field( 'palec_otp_verify', 'palec_otp_nonce' ); ?>
			<p class="submit">
				<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Ověřit a přihlásit', 'palec-b-complex' ); ?>" />
			</p>
			<p>
				<a href="<?php echo esc_url( add_query_arg( 'palec_cancel_otp', '1', wp_login_url() ) ); ?>">
					<?php esc_html_e( 'Zpět na přihlášení', 'palec-b-complex' ); ?>
				</a>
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

		$token = $this->otp_token_from_request();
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
			wp_safe_redirect( $this->otp_url( array( 'palec_otp_error' => '1' ) ) );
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

		// The code arrived, which is the best proof that 2FA mail works.
		if ( 'verified' !== Palec_Mail_Verification::status() ) {
			Palec_Mail_Verification::mark_verified( $user->user_email );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		do_action( 'wp_login', $user->user_login, $user );

		wp_safe_redirect( admin_url() );
		exit;
	}

	/**
	 * OTP token from POST (preferred) or cookie.
	 *
	 * @return string
	 */
	private function otp_token_from_request() {
		if ( isset( $_POST['palec_otp_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return sanitize_text_field( wp_unslash( $_POST['palec_otp_token'] ) );
		}
		if ( isset( $_COOKIE[ self::OTP_COOKIE ] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ self::OTP_COOKIE ] ) );
		}
		return '';
	}

	/**
	 * Pending OTP payload, if the cookie/transient is still valid.
	 *
	 * @return array<string,mixed>|false
	 */
	private function get_pending_otp() {
		$token = $this->otp_token_from_request();
		if ( ! $token ) {
			return false;
		}
		$data = get_transient( 'palec_otp_' . $token );
		if ( ! is_array( $data ) || empty( $data['user_id'] ) || empty( $data['code'] ) ) {
			return false;
		}
		return $data;
	}

	/**
	 * Drop a pending OTP challenge.
	 */
	private function clear_pending_otp() {
		$token = $this->otp_token_from_request();
		if ( $token ) {
			delete_transient( 'palec_otp_' . $token );
		}
		$this->clear_cookie( self::OTP_COOKIE );
	}

	/**
	 * Cookie domain accepted by setcookie() options array.
	 *
	 * @return string
	 */
	private function cookie_domain() {
		return ( COOKIE_DOMAIN && is_string( COOKIE_DOMAIN ) ) ? COOKIE_DOMAIN : '';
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
			'domain'   => $this->cookie_domain(),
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
			'domain'   => $this->cookie_domain(),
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
