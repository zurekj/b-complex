<?php
/**
 * GitHub Releases updater (zurekj/b-complex).
 *
 * A private repo needs a read-only token in wp-config.php as PALEC_GITHUB_TOKEN —
 * never in the plugin ZIP. A public repo works without any token.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps Plugin Update Checker.
 */
class Palec_Updater {

	const REPO_URL = 'https://github.com/zurekj/b-complex/';
	const SLUG     = 'palec-b-complex';

	/**
	 * @var object|null PUC checker instance.
	 */
	private static $checker = null;

	/**
	 * GitHub token from wp-config (never stored in plugin options).
	 *
	 * @return string
	 */
	public static function get_token() {
		if ( defined( 'PALEC_GITHUB_TOKEN' ) && is_string( PALEC_GITHUB_TOKEN ) && '' !== PALEC_GITHUB_TOKEN ) {
			return PALEC_GITHUB_TOKEN;
		}
		return '';
	}

	/**
	 * Boot the update checker.
	 */
	public static function init() {
		if ( defined( 'PALEC_DISABLE_UPDATER' ) && PALEC_DISABLE_UPDATER ) {
			return;
		}

		add_filter( 'auto_update_plugin', array( __CLASS__, 'filter_auto_update' ), 10, 2 );
		add_action( 'admin_post_palec_check_update', array( __CLASS__, 'handle_check' ) );

		$library = PALEC_PATH . 'includes/lib/plugin-update-checker/plugin-update-checker.php';
		if ( ! file_exists( $library ) ) {
			return;
		}

		require_once $library;

		$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			self::REPO_URL,
			PALEC_FILE,
			self::SLUG
		);

		if ( '' !== self::get_token() ) {
			$checker->setAuthentication( self::get_token() );
		}

		if ( method_exists( $checker, 'getVcsApi' ) ) {
			$api = $checker->getVcsApi();
			if ( $api && method_exists( $api, 'enableReleaseAssets' ) ) {
				$api->enableReleaseAssets( '/palec-b-complex\\.zip($|[?&#])/i' );
			}
		}

		self::$checker = $checker;
	}

	/**
	 * Let WordPress install new versions of this plugin by itself.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Update offer.
	 * @return bool|null
	 */
	public static function filter_auto_update( $update, $item ) {
		if ( isset( $item->plugin ) && plugin_basename( PALEC_FILE ) === $item->plugin && Palec_Settings::get( 'auto_update', 1 ) ) {
			return true;
		}
		return $update;
	}

	/**
	 * Ask GitHub right now.
	 */
	public static function handle_check() {
		if ( ! Palec_Settings::current_user_can_manage() || ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_check_update' );

		$message = __( 'Kontrola aktualizací je vypnutá.', 'palec-b-complex' );
		if ( self::$checker ) {
			$update = self::$checker->checkForUpdates();
			$errors = self::$checker->getLastRequestApiErrors();
			if ( $update ) {
				/* translators: %s: version */
				$message = sprintf( __( 'Je k dispozici verze %s. Nainstalujete ji na stránce Pluginy.', 'palec-b-complex' ), $update->version );
			} elseif ( ! empty( $errors ) ) {
				$first   = reset( $errors );
				$detail  = isset( $first['error'] ) && is_wp_error( $first['error'] ) ? $first['error']->get_error_message() : '';
				$message = '' === self::get_token()
					? __( 'GitHub neodpověděl správně. Pokud je repozitář privátní, chybí ve wp-config.php konstanta PALEC_GITHUB_TOKEN.', 'palec-b-complex' )
					: __( 'GitHub neodpověděl správně. Token v PALEC_GITHUB_TOKEN je nejspíš neplatný nebo prošlý.', 'palec-b-complex' );
				$message .= ' ' . $detail;
			} else {
				$message = __( 'Máte nejnovější verzi.', 'palec-b-complex' );
			}
		}

		set_transient( 'palec_update_check_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=palec-b-complex#palec-update' ) );
		exit;
	}

	/**
	 * Tools block on the settings screen.
	 */
	public static function render_tool() {
		$key     = 'palec_update_check_' . get_current_user_id();
		$message = get_transient( $key );
		delete_transient( $key );
		?>
		<div class="palec-tools-block" id="palec-update">
			<p><strong><?php esc_html_e( 'Aktualizace pluginu z GitHubu', 'palec-b-complex' ); ?></strong></p>
			<p class="description">
				<?php
				/* translators: %s: version */
				echo esc_html( sprintf( __( 'Nainstalovaná verze: %s.', 'palec-b-complex' ), PALEC_VERSION ) );
				echo ' ';
				echo esc_html( '' === self::get_token() ? __( 'Token není nastaven (stačí jen pro veřejný repozitář).', 'palec-b-complex' ) : __( 'Token je nastaven.', 'palec-b-complex' ) );
				?>
			</p>
			<?php if ( $message ) : ?>
				<p><strong><?php echo esc_html( $message ); ?></strong></p>
			<?php endif; ?>
			<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_check_update' ), 'palec_check_update' ) ); ?>">
				<?php esc_html_e( 'Zkontrolovat aktualizaci teď', 'palec-b-complex' ); ?>
			</a>
		</div>
		<?php
	}
}
