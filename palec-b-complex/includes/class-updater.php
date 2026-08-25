<?php
/**
 * GitHub Releases updater (private repo zurekj/b-complex).
 *
 * Token belongs in wp-config.php as PALEC_GITHUB_TOKEN — never in the plugin ZIP.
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
	 * Whether a token is present so private-repo checks can run.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::get_token();
	}

	/**
	 * Boot the update checker.
	 */
	public static function init() {
		if ( defined( 'PALEC_DISABLE_UPDATER' ) && PALEC_DISABLE_UPDATER ) {
			return;
		}

		if ( ! self::is_configured() ) {
			return;
		}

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

		$checker->setAuthentication( self::get_token() );

		if ( method_exists( $checker, 'getVcsApi' ) ) {
			$api = $checker->getVcsApi();
			if ( $api && method_exists( $api, 'enableReleaseAssets' ) ) {
				$api->enableReleaseAssets( '/palec-b-complex\\.zip($|[?&#])/i' );
			}
		}

		self::$checker = $checker;
	}

	/**
	 * PUC instance if booted.
	 *
	 * @return object|null
	 */
	public static function get_checker() {
		return self::$checker;
	}
}
