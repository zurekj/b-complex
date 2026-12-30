<?php
/**
 * Plugin Name:       Palec.net B-Complex
 * Plugin URI:        https://palec.net
 * Description:       Agenturní plugin pro standardizaci, bezpečnost a vylepšení klientských webů.
 * Version:           1.8.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            palec.net
 * Author URI:        https://palec.net
 * Text Domain:       palec-b-complex
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/zurekj/b-complex
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PALEC_VERSION', '1.8.0' );
define( 'PALEC_FILE', __FILE__ );
define( 'PALEC_PATH', plugin_dir_path( __FILE__ ) );
define( 'PALEC_URL', plugin_dir_url( __FILE__ ) );

require_once PALEC_PATH . 'includes/class-settings.php';
require_once PALEC_PATH . 'includes/class-client-ip.php';
require_once PALEC_PATH . 'includes/class-mail-verification.php';
require_once PALEC_PATH . 'includes/class-updater.php';

/**
 * Main plugin bootstrap (singleton).
 */
final class Palec_Core {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Backward-compatible check used by older module snippets.
	 *
	 * @param string $constant Constant name, e.g. PALEC_DISABLE_SECURITY.
	 * @return bool
	 */
	public static function module_enabled( $constant ) {
		$map = array_flip( Palec_Settings::module_constants() );
		if ( isset( $map[ $constant ] ) ) {
			return Palec_Settings::is_module_enabled( $map[ $constant ] );
		}

		if ( 'PALEC_DISABLE_2FA' === $constant ) {
			return Palec_Settings::is_2fa_enabled();
		}
		if ( 'PALEC_DISABLE_LIGHTBOX' === $constant ) {
			return Palec_Settings::is_lightbox_enabled();
		}
		if ( 'PALEC_ALLOW_APPLICATION_PASSWORDS' === $constant ) {
			return Palec_Settings::is_application_passwords_allowed();
		}

		return ! defined( $constant ) || ! constant( $constant );
	}

	/**
	 * Boot admin + modules.
	 */
	public function init() {
		Palec_Updater::init();
		Palec_Mail_Verification::init();

		if ( is_admin() ) {
			require_once PALEC_PATH . 'includes/class-admin.php';
			new Palec_Admin();
		}

		if ( ! Palec_Settings::is_application_passwords_allowed() ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}

		$this->load_modules();
	}

	/**
	 * Load feature modules according to settings / constants.
	 */
	public function load_modules() {
		$modules = array(
			'security'         => array( 'class-security.php', 'Palec_Security' ),
			'login_protection' => array( 'class-login-protection.php', 'Palec_Login_Protection' ),
			'user_guard'       => array( 'class-user-guard.php', 'Palec_User_Guard' ),
			'file_monitor'     => array( 'class-file-monitor.php', 'Palec_File_Monitor' ),
			'hardening'        => array( 'class-hardening.php', 'Palec_Hardening' ),
			'performance'      => array( 'class-performance.php', 'Palec_Performance' ),
			'typography'       => array( 'class-typography.php', 'Palec_Typography' ),
			'media'            => array( 'class-media.php', 'Palec_Media' ),
			'agency'           => array( 'class-agency.php', 'Palec_Agency' ),
			'acf'              => array( 'class-acf.php', 'Palec_ACF' ),
			'client_role'      => array( 'class-client-role.php', 'Palec_Client_Role' ),
			'alerts'           => array( 'class-alerts.php', 'Palec_Alerts' ),
			'headers'          => array( 'class-headers.php', 'Palec_Headers' ),
			'db_cleanup'       => array( 'class-db-cleanup.php', 'Palec_DB_Cleanup' ),
			'environment'      => array( 'class-environment.php', 'Palec_Environment' ),
			'mail_health'      => array( 'class-mail-health.php', 'Palec_Mail_Health' ),
			'passwords'        => array( 'class-passwords.php', 'Palec_Passwords' ),
			'duplicate'        => array( 'class-duplicate.php', 'Palec_Duplicate' ),
			'comments'         => array( 'class-comments.php', 'Palec_Comments' ),
			'content_tweaks'   => array( 'class-content-tweaks.php', 'Palec_Content_Tweaks' ),
			'analytics'        => array( 'class-analytics.php', 'Palec_Analytics' ),
			'login_as_user'    => array( 'class-login-as-user.php', 'Palec_Login_As_User' ),
			'admin_css'        => array( 'class-admin-css.php', 'Palec_Admin_CSS' ),
			'remote_monitor'   => array( 'class-remote-monitor.php', 'Palec_Remote_Monitor' ),
			'pagespeed'        => array( 'class-pagespeed-monitor.php', 'Palec_PageSpeed_Monitor' ),
			'ai_crawlers'      => array( 'class-ai-crawlers.php', 'Palec_AI_Crawlers' ),
			'schema'           => array( 'class-schema.php', 'Palec_Schema' ),
			'seo_inventory'    => array( 'class-seo-inventory.php', 'Palec_SEO_Inventory' ),
			'admin_notices'    => array( 'class-admin-notices.php', 'Palec_Admin_Notices' ),
			'snippets'         => array( 'class-snippets.php', 'Palec_Snippets' ),
			'smtp'             => array( 'class-smtp.php', 'Palec_SMTP' ),
			'history'          => array( 'class-history.php', 'Palec_History' ),
			'login_url'        => array( 'class-login-url.php', 'Palec_Login_URL' ),
			'post_order'       => array( 'class-post-order.php', 'Palec_Post_Order' ),
			'avatar'           => array( 'class-avatar.php', 'Palec_Avatar' ),
		);

		foreach ( $modules as $slug => $meta ) {
			if ( ! Palec_Settings::is_module_enabled( $slug ) ) {
				continue;
			}

			list( $file, $class ) = $meta;
			$path = PALEC_PATH . 'modules/' . $file;

			if ( ! file_exists( $path ) ) {
				continue;
			}

			require_once $path;

			if ( class_exists( $class ) ) {
				new $class();
			}
		}
	}
}

/**
 * Remove all scheduled events so a deactivated plugin leaves nothing in WP-Cron.
 */
function palec_b_complex_deactivate() {
	$hooks = array(
		'palec_file_monitor_cron',
		'palec_monitor_watchdog',
		'palec_monitor_weekly',
		'palec_seo_inventory_weekly',
		'palec_pagespeed_weekly',
		'palec_db_cleanup_cron',
		'palec_history_cleanup',
	);
	foreach ( $hooks as $hook ) {
		wp_unschedule_hook( $hook );
	}
}

register_activation_hook( __FILE__, array( 'Palec_Mail_Verification', 'on_activation' ) );
register_activation_hook( __FILE__, array( 'Palec_Client_IP', 'on_activation' ) );
register_deactivation_hook( __FILE__, 'palec_b_complex_deactivate' );

Palec_Core::get_instance();
