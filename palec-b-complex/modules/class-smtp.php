<?php
/**
 * Outbound mail through an SMTP account (replaces WP Mail SMTP and FluentSMTP).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SMTP module.
 */
class Palec_SMTP {

	const PREFIX = 'p1:';

	/**
	 * Settings that decide how mail is sent.
	 */
	const KEYS = array( 'smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_password' );

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'phpmailer_init', array( $this, 'configure' ), 20 );
		add_filter( 'wp_mail_from', array( $this, 'default_from' ), 5 );
		add_action( 'admin_post_palec_smtp_import', array( $this, 'handle_import' ) );
	}

	/**
	 * Name of another active plugin that controls mail, or an empty string.
	 *
	 * @return string
	 */
	public static function conflict() {
		if ( function_exists( 'wp_mail_smtp' ) ) {
			return 'WP Mail SMTP';
		}
		return defined( 'FLUENTMAIL_PLUGIN_FILE' ) ? 'FluentSMTP' : '';
	}

	/**
	 * Whether this module sends the mail.
	 *
	 * @return bool
	 */
	private static function is_active() {
		return Palec_Settings::get( 'smtp_enabled' ) && '' !== Palec_Settings::get( 'smtp_host' ) && '' === self::conflict();
	}

	/**
	 * Switch PHPMailer to the configured server.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public function configure( $mailer ) {
		if ( self::is_active() ) {
			self::apply( $mailer, Palec_Settings::all() );
		}
	}

	/**
	 * Servers usually refuse wordpress@domain, so send from the account address
	 * unless a sender is configured.
	 *
	 * @param string $from From address.
	 * @return string
	 */
	public function default_from( $from ) {
		$user = (string) Palec_Settings::get( 'smtp_user' );
		return self::is_active() && 0 === strpos( $from, 'wordpress@' ) && is_email( $user ) ? $user : $from;
	}

	/**
	 * Copy the settings to a mailer.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $mailer   Mailer.
	 * @param array                         $settings Settings.
	 */
	private static function apply( $mailer, array $settings ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$mailer->isSMTP();
		$mailer->Host        = $settings['smtp_host'];
		$mailer->Port        = (int) $settings['smtp_port'];
		$mailer->SMTPSecure  = 'none' === $settings['smtp_secure'] ? '' : $settings['smtp_secure'];
		$mailer->SMTPAutoTLS = 'none' !== $settings['smtp_secure'];
		$mailer->SMTPAuth    = '' !== $settings['smtp_user'];
		$mailer->Username    = $settings['smtp_user'];
		$mailer->Password    = self::password( $settings );
		$mailer->Timeout     = 15;
		// phpcs:enable
	}

	/**
	 * Password; the wp-config.php constant wins.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function password( array $settings ) {
		return defined( 'PALEC_SMTP_PASSWORD' ) ? (string) PALEC_SMTP_PASSWORD : self::decrypt( (string) $settings['smtp_password'] );
	}

	/**
	 * Log in to the server without sending anything.
	 *
	 * @param array $settings Settings.
	 * @return string Error or an empty string.
	 */
	public static function test( array $settings ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';

		$mailer = new PHPMailer\PHPMailer\PHPMailer( true );
		self::apply( $mailer, $settings );
		$mailer->Timeout = 10; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		try {
			$ok = $mailer->smtpConnect();
			$mailer->smtpClose();
			return $ok ? '' : __( 'Server spojení odmítl.', 'palec-b-complex' );
		} catch ( Exception $e ) {
			return wp_strip_all_tags( $e->getMessage() );
		}
	}

	/* -------------------------------------------------------------------------
	 * Password storage
	 * ---------------------------------------------------------------------- */

	/**
	 * Key derived from the secrets in wp-config.php, so a leaked database alone
	 * does not reveal the password.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', 'palec-smtp' . wp_salt( 'auth' ), true );
	}

	/**
	 * Encrypt a password.
	 *
	 * @param string $text Password.
	 * @return string
	 */
	public static function encrypt( $text ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a password. Empty when the keys in wp-config.php have changed.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		return self::open_box( substr( $stored, strlen( self::PREFIX ) ), self::key() );
	}

	/**
	 * Open a base64 "nonce + secretbox" value.
	 *
	 * @param string $value Encoded value.
	 * @param string $key   Key.
	 * @return string
	 */
	private static function open_box( $value, $key ) {
		$raw = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES || SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $key ) ) {
			return '';
		}
		$text = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);
		return false === $text ? '' : $text;
	}

	/* -------------------------------------------------------------------------
	 * Settings page
	 * ---------------------------------------------------------------------- */

	/**
	 * Clean the SMTP part of the settings form. New settings are kept but stay off
	 * when the server refuses them, so mail (and e-mail 2FA) never breaks silently.
	 *
	 * @param array $input  Raw input.
	 * @param array $stored Current settings.
	 * @return array SMTP settings.
	 */
	public static function sanitize( array $input, array $stored ) {
		$secure = isset( $input['smtp_secure'] ) ? sanitize_key( $input['smtp_secure'] ) : 'tls';
		$host   = isset( $input['smtp_host'] ) ? sanitize_text_field( $input['smtp_host'] ) : '';
		$out    = array(
			'smtp_enabled'  => ! empty( $input['smtp_enabled'] ) ? 1 : 0,
			'smtp_host'     => trim( (string) preg_replace( '#^[a-z]+://|[/\s].*$#i', '', $host ) ),
			'smtp_port'     => isset( $input['smtp_port'] ) ? min( 65535, max( 1, absint( $input['smtp_port'] ) ) ) : 587,
			'smtp_secure'   => in_array( $secure, array( 'tls', 'ssl', 'none' ), true ) ? $secure : 'tls',
			'smtp_user'     => isset( $input['smtp_user'] ) ? sanitize_text_field( $input['smtp_user'] ) : '',
			'smtp_password' => (string) $stored['smtp_password'],
		);

		if ( isset( $input['smtp_password_new'] ) && '' !== (string) $input['smtp_password_new'] ) {
			$out['smtp_password'] = self::encrypt( (string) $input['smtp_password_new'] );
		} elseif ( isset( $input['smtp_password'] ) && 0 === strpos( (string) $input['smtp_password'], self::PREFIX ) ) {
			$out['smtp_password'] = (string) $input['smtp_password']; // WordPress cleans a new option twice.
		}
		if ( '' === $out['smtp_user'] ) {
			$out['smtp_password'] = '';
		}

		$error = '';
		if ( $out['smtp_enabled'] && array_intersect_key( $stored, $out ) != $out ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- order and int/string do not matter.
			$error = '' === $out['smtp_host'] ? __( 'Chybí adresa SMTP serveru.', 'palec-b-complex' ) : self::test( $out );
		}
		if ( '' !== $error ) {
			$out['smtp_enabled'] = 0;
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					Palec_Settings::OPTION_KEY,
					'palec_smtp',
					/* translators: %s: error */
					sprintf( __( 'Odesílání přes SMTP zůstalo vypnuté, přihlášení k serveru se nepodařilo: %s Ostatní údaje jsou uložené.', 'palec-b-complex' ), $error )
				);
			}
		}

		return $out;
	}

	/**
	 * State shown in the settings.
	 *
	 * @return string
	 */
	public static function status_text() {
		$settings = Palec_Settings::all();
		$conflict = self::conflict();

		if ( '' !== $conflict ) {
			return $settings['smtp_enabled']
				/* translators: %s: plugin name */
				? sprintf( __( 'Nastaveno, ale poštu zatím odesílá plugin %s. Až ho vypnete, převezme to B-Complex.', 'palec-b-complex' ), $conflict )
				/* translators: %s: plugin name */
				: sprintf( __( 'Poštu teď odesílá plugin %s.', 'palec-b-complex' ), $conflict );
		}
		if ( ! $settings['smtp_enabled'] ) {
			return __( 'Vypnuto, poštu odesílá server hostingu.', 'palec-b-complex' );
		}
		if ( '' !== $settings['smtp_user'] && '' === self::password( $settings ) ) {
			return __( 'Uložené heslo nejde přečíst (změnily se klíče ve wp-config.php). Zadejte ho znovu.', 'palec-b-complex' );
		}
		/* translators: %s: server */
		return sprintf( __( 'Pošta odchází přes %s.', 'palec-b-complex' ), $settings['smtp_host'] );
	}

	/* -------------------------------------------------------------------------
	 * Import from other plugins
	 * ---------------------------------------------------------------------- */

	/**
	 * SMTP account stored by WP Mail SMTP or FluentSMTP. Also works after the
	 * plugin was deactivated.
	 *
	 * @return array|null Keys: plugin, host, port, secure, user, password, from_email, from_name.
	 */
	public static function find_import() {
		$wpms = get_option( 'wp_mail_smtp' );
		if ( is_array( $wpms ) && isset( $wpms['mail']['mailer'] ) && 'smtp' === $wpms['mail']['mailer'] && ! empty( $wpms['smtp']['host'] ) ) {
			$smtp = $wpms['smtp'];
			$key  = defined( 'WPMS_CRYPTO_KEY' ) ? WPMS_CRYPTO_KEY : base64_decode( (string) get_option( 'wp_mail_smtp_mail_key' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$pass = isset( $smtp['pass'] ) ? (string) $smtp['pass'] : '';
			$open = self::open_box( $pass, (string) $key );
			if ( defined( 'WPMS_SMTP_PASS' ) ) {
				$open = WPMS_SMTP_PASS;
			}
			return array(
				'plugin'     => 'WP Mail SMTP',
				'host'       => $smtp['host'],
				'port'       => isset( $smtp['port'] ) ? $smtp['port'] : 587,
				'secure'     => isset( $smtp['encryption'] ) ? $smtp['encryption'] : 'none',
				'user'       => ! empty( $smtp['auth'] ) && isset( $smtp['user'] ) ? $smtp['user'] : '',
				'password'   => $open,
				'from_email' => isset( $wpms['mail']['from_email'] ) ? $wpms['mail']['from_email'] : '',
				'from_name'  => isset( $wpms['mail']['from_name'] ) ? $wpms['mail']['from_name'] : '',
			);
		}

		$fluent = get_option( 'fluentmail-settings' );
		if ( ! is_array( $fluent ) || empty( $fluent['connections'] ) || ! is_array( $fluent['connections'] ) ) {
			return null;
		}
		$default = isset( $fluent['misc']['default_connection'] ) ? $fluent['misc']['default_connection'] : '';
		$found   = isset( $fluent['connections'][ $default ] ) ? $fluent['connections'][ $default ] : reset( $fluent['connections'] );
		$smtp    = isset( $found['provider_settings'] ) ? $found['provider_settings'] : array();
		if ( ! isset( $smtp['provider'] ) || 'smtp' !== $smtp['provider'] || empty( $smtp['host'] ) ) {
			return null;
		}
		$in_config = isset( $smtp['key_store'] ) && 'wp_config' === $smtp['key_store'];
		$pass      = $in_config || ! isset( $smtp['password'] ) ? '' : (string) $smtp['password'];
		if ( ! empty( $fluent['use_encrypt'] ) && ( ! isset( $smtp['disable_encryption'] ) || 'yes' !== $smtp['disable_encryption'] ) ) {
			$pass = self::fluent_decrypt( $pass );
		}
		$user = isset( $smtp['username'] ) ? $smtp['username'] : '';
		if ( $in_config ) {
			$user = defined( 'FLUENTMAIL_SMTP_USERNAME' ) ? FLUENTMAIL_SMTP_USERNAME : '';
			$pass = defined( 'FLUENTMAIL_SMTP_PASSWORD' ) ? FLUENTMAIL_SMTP_PASSWORD : '';
		}
		return array(
			'plugin'     => 'FluentSMTP',
			'host'       => $smtp['host'],
			'port'       => isset( $smtp['port'] ) ? $smtp['port'] : 587,
			'secure'     => isset( $smtp['encryption'] ) ? $smtp['encryption'] : 'none',
			'user'       => ! isset( $smtp['auth'] ) || 'yes' === $smtp['auth'] ? $user : '',
			'password'   => $pass,
			'from_email' => isset( $smtp['sender_email'] ) ? $smtp['sender_email'] : '',
			'from_name'  => isset( $smtp['sender_name'] ) ? wp_specialchars_decode( $smtp['sender_name'], ENT_QUOTES ) : '',
		);
	}

	/**
	 * Decrypt a FluentSMTP password.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	private static function fluent_decrypt( $value ) {
		$raw = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $raw || strlen( $raw ) <= 16 || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$keys  = array_filter( array( defined( 'FLUENTMAIL_ENCRYPT_KEY' ) ? FLUENTMAIL_ENCRYPT_KEY : '', defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '' ) );
		$salts = array_filter( array( defined( 'FLUENTMAIL_ENCRYPT_SALT' ) ? FLUENTMAIL_ENCRYPT_SALT : '', defined( 'LOGGED_IN_SALT' ) ? LOGGED_IN_SALT : '' ) );
		foreach ( $keys as $key ) {
			$text = (string) openssl_decrypt( substr( $raw, 16 ), 'aes-256-ctr', $key, 0, substr( $raw, 0, 16 ) );
			foreach ( $salts as $salt ) {
				if ( substr( $text, -strlen( $salt ) ) === $salt ) {
					return substr( $text, 0, -strlen( $salt ) );
				}
			}
		}
		return '';
	}

	/**
	 * Take over the account from the other plugin.
	 */
	public function handle_import() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'palec_smtp_import' );

		$found = self::find_import();
		if ( $found ) {
			$settings = array_merge(
				Palec_Settings::all(),
				array(
					'smtp_enabled'      => 1,
					'smtp_host'         => $found['host'],
					'smtp_port'         => $found['port'],
					'smtp_secure'       => $found['secure'] ? $found['secure'] : 'none',
					'smtp_user'         => $found['user'],
					'smtp_password'     => '',
					'smtp_password_new' => $found['password'],
				)
			);
			foreach ( array( 'from_email', 'from_name' ) as $key ) {
				if ( '' === $settings[ 'mail_' . $key ] ) {
					$settings[ 'mail_' . $key ] = $found[ $key ];
				}
			}
			update_option( Palec_Settings::OPTION_KEY, $settings );

			if ( Palec_Settings::get( 'smtp_enabled' ) ) {
				/* translators: %s: plugin name */
				add_settings_error( Palec_Settings::OPTION_KEY, 'palec_smtp_import', sprintf( __( 'Údaje z pluginu %s jsou převzaté a přihlášení k serveru funguje. Teď ten plugin vypněte a pošlete testovací e-mail.', 'palec-b-complex' ), $found['plugin'] ), 'success' );
			}
			set_transient( 'settings_errors', get_settings_errors(), 30 );
		}

		wp_safe_redirect( admin_url( 'options-general.php?page=palec-b-complex&settings-updated=true#karta-monitor' ) );
		exit;
	}
}
