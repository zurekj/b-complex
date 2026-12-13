<?php
/**
 * Remote oversight: fatal/DB errors, stuck maintenance, weekly Site Health digest.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remote monitor module.
 */
class Palec_Remote_Monitor {

	const CRON_WATCHDOG = 'palec_monitor_watchdog';
	const CRON_WEEKLY   = 'palec_monitor_weekly';
	const OPT_PLUGINS   = 'palec_monitor_active_plugins';
	const OPT_LAST_FATAL = 'palec_monitor_last_fatal';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		register_shutdown_function( array( $this, 'shutdown_error_check' ) );

		add_action( 'init', array( $this, 'schedule_events' ) );
		add_action( self::CRON_WATCHDOG, array( $this, 'run_watchdog' ) );
		add_action( self::CRON_WEEKLY, array( $this, 'run_weekly_digest' ) );

		add_action( 'admin_init', array( $this, 'maybe_snapshot_plugins' ), 1 );
		add_action( 'activated_plugin', array( $this, 'refresh_plugin_snapshot' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 10, 2 );

		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 10, 2 );
		add_action( 'automatic_updates_complete', array( $this, 'on_automatic_updates_complete' ) );

		add_action( 'admin_post_palec_monitor_test', array( $this, 'handle_test_digest' ) );
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
	}

	/**
	 * Custom cron intervals.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		if ( ! isset( $schedules['palec_every_ten_minutes'] ) ) {
			$schedules['palec_every_ten_minutes'] = array(
				'interval' => 10 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 10 minutes (Palec monitor)', 'palec-b-complex' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule watchdog + weekly digest.
	 */
	public function schedule_events() {
		if ( ! wp_next_scheduled( self::CRON_WATCHDOG ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'palec_every_ten_minutes', self::CRON_WATCHDOG );
		}
		if ( ! wp_next_scheduled( self::CRON_WEEKLY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::CRON_WEEKLY );
		}
	}

	/**
	 * Recipient for monitor mails.
	 *
	 * @return string
	 */
	private function recipient() {
		return Palec_Settings::get_alert_email();
	}

	/**
	 * Send alert with subject suffix (throttled by key).
	 *
	 * @param string $key            Throttle key.
	 * @param string $subject_suffix Subject.
	 * @param string $body           Body.
	 * @param int    $throttle_secs  Throttle window.
	 * @return bool
	 */
	private function send_throttled( $key, $subject_suffix, $body, $throttle_secs = HOUR_IN_SECONDS ) {
		$transient = 'palec_mon_' . md5( $key );
		if ( get_transient( $transient ) ) {
			return false;
		}

		$to = $this->recipient();
		if ( ! $to || ! is_email( $to ) ) {
			return false;
		}

		$site    = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$subject = sprintf( '[%s] %s', $site, $subject_suffix );
		$footer  = "\n\n--\n" . home_url( '/' ) . "\n" . sprintf( 'PHP %s | WP %s', PHP_VERSION, get_bloginfo( 'version' ) );

		$sent = wp_mail( $to, $subject, $body . $footer );
		if ( $sent ) {
			set_transient( $transient, 1, $throttle_secs );
		}
		return (bool) $sent;
	}

	/* -------------------------------------------------------------------------
	 * Fatal / DB / filesystem on shutdown
	 * ---------------------------------------------------------------------- */

	/**
	 * Catch fatal errors and last DB error after request end.
	 */
	public function shutdown_error_check() {
		if ( ! Palec_Settings::get( 'monitor_fatals', 1 ) ) {
			return;
		}

		$error = error_get_last();
		if ( is_array( $error ) && ! empty( $error['type'] ) ) {
			$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
			if ( in_array( (int) $error['type'], $fatal_types, true ) ) {
				$file = isset( $error['file'] ) ? $error['file'] : '';
				$line = isset( $error['line'] ) ? $error['line'] : 0;
				$msg  = isset( $error['message'] ) ? $error['message'] : '';

				// Skip noise from known non-actionable paths if needed.
				$body = sprintf(
					"Na webu došlo k fatální chybě PHP.\n\nTyp: %s\nZpráva: %s\nSoubor: %s\nŘádek: %d\nURI: %s\nČas: %s\n",
					$this->error_type_label( (int) $error['type'] ),
					$msg,
					$file,
					(int) $line,
					isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
					gmdate( 'c' )
				);

				update_option(
					self::OPT_LAST_FATAL,
					array(
						'message' => $msg,
						'file'    => $file,
						'line'    => $line,
						'time'    => time(),
					),
					false
				);

				$this->send_throttled( 'fatal|' . $file . '|' . $line . '|' . substr( $msg, 0, 120 ), __( 'FATAL ERROR na webu', 'palec-b-complex' ), $body, 30 * MINUTE_IN_SECONDS );
			}
		}

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->last_error ) && Palec_Settings::get( 'monitor_db_errors', 1 ) ) {
			$err = (string) $wpdb->last_error;
			// Ignore empty / trivial.
			if ( strlen( $err ) > 3 ) {
				$body = sprintf(
					"WordPress hlásí chybu databáze (wpdb->last_error).\n\n%s\n\nPoslední dotaz (zkráceně):\n%s\n",
					$err,
					isset( $wpdb->last_query ) ? substr( (string) $wpdb->last_query, 0, 500 ) : ''
				);
				$this->send_throttled( 'db|' . substr( $err, 0, 160 ), __( 'Chyba databáze', 'palec-b-complex' ), $body, HOUR_IN_SECONDS );
			}
		}
	}

	/**
	 * Human label for error type.
	 *
	 * @param int $type Error type.
	 * @return string
	 */
	private function error_type_label( $type ) {
		$map = array(
			E_ERROR         => 'E_ERROR',
			E_PARSE         => 'E_PARSE',
			E_CORE_ERROR    => 'E_CORE_ERROR',
			E_COMPILE_ERROR => 'E_COMPILE_ERROR',
			E_USER_ERROR    => 'E_USER_ERROR',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : (string) $type;
	}

	/* -------------------------------------------------------------------------
	 * Watchdog: maintenance, filesystem, unexpected plugin drop, WP Rocket
	 * ---------------------------------------------------------------------- */

	/**
	 * Periodic checks (every 10 minutes).
	 */
	public function run_watchdog() {
		$this->check_stuck_maintenance();
		$this->check_filesystem_basics();
		$this->check_unexpected_plugin_drops();
		$this->check_wp_rocket();
		$this->maybe_snapshot_plugins();
	}

	/**
	 * Alert when .maintenance persists too long (typical InfiniteWP/update stall).
	 */
	private function check_stuck_maintenance() {
		if ( ! Palec_Settings::get( 'monitor_maintenance', 1 ) ) {
			return;
		}

		$file = ABSPATH . '.maintenance';
		if ( ! file_exists( $file ) ) {
			return;
		}

		$age_min = (int) Palec_Settings::get( 'monitor_maintenance_minutes', 10 );
		$age_min = max( 3, $age_min );
		$mtime   = (int) filemtime( $file );
		$age     = time() - $mtime;

		if ( $age < $age_min * MINUTE_IN_SECONDS ) {
			return;
		}

		$body = sprintf(
			"Soubor .maintenance existuje už %d minut (limit %d).\n\nWeb je pravděpodobně zaseknutý v režimu údržby po nedokončené aktualizaci (InfiniteWP / auto-update / ruční update).\n\nSoubor: %s\nVytvořen/změněn: %s\n\nDoporučení: ověřit web, případně smazat .maintenance a dokončit/obnovit update.\n",
			(int) floor( $age / MINUTE_IN_SECONDS ),
			$age_min,
			$file,
			gmdate( 'c', $mtime )
		);

		$this->send_throttled( 'maintenance', __( 'Zaseknutý režim údržby (.maintenance)', 'palec-b-complex' ), $body, 30 * MINUTE_IN_SECONDS );
	}

	/**
	 * Basic filesystem writability checks.
	 */
	private function check_filesystem_basics() {
		if ( ! Palec_Settings::get( 'monitor_filesystem', 1 ) ) {
			return;
		}

		$paths = array(
			'wp-content' => WP_CONTENT_DIR,
			'uploads'    => wp_upload_dir()['basedir'],
		);

		$bad = array();
		foreach ( $paths as $label => $path ) {
			if ( ! $path || ! is_dir( $path ) || ! is_writable( $path ) ) {
				$bad[] = $label . ' => ' . $path;
			}
		}

		// advanced-cache / object-cache drop-ins present but unreadable.
		foreach ( array( 'advanced-cache.php', 'object-cache.php' ) as $dropin ) {
			$full = WP_CONTENT_DIR . '/' . $dropin;
			if ( file_exists( $full ) && ! is_readable( $full ) ) {
				$bad[] = 'unreadable drop-in: ' . $dropin;
			}
		}

		if ( empty( $bad ) ) {
			return;
		}

		$body = "Problém se zápisem / čitelností souborového systému:\n\n- " . implode( "\n- ", $bad ) . "\n";
		$this->send_throttled( 'fs|' . md5( implode( '|', $bad ) ), __( 'Problém se souborovým systémem', 'palec-b-complex' ), $body, 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Snapshot active plugins (skip during intentional single deactivation flag).
	 */
	public function maybe_snapshot_plugins() {
		if ( get_transient( 'palec_monitor_skip_plugin_diff' ) ) {
			return;
		}
		$active = (array) get_option( 'active_plugins', array() );
		update_option( self::OPT_PLUGINS, $active, false );
	}

	/**
	 * Refresh snapshot after activation.
	 */
	public function refresh_plugin_snapshot() {
		$this->maybe_snapshot_plugins();
	}

	/**
	 * Mark intentional deactivation so watchdog does not alert.
	 *
	 * @param string $plugin Plugin file.
	 * @param bool   $network Network-wide.
	 */
	public function on_plugin_deactivated( $plugin, $network ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		set_transient( 'palec_monitor_skip_plugin_diff', 1, 2 * MINUTE_IN_SECONDS );
		// Update snapshot after intentional change.
		$active = (array) get_option( 'active_plugins', array() );
		update_option( self::OPT_PLUGINS, $active, false );
	}

	/**
	 * Detect plugins that disappeared without going through deactivated_plugin (crash / force).
	 */
	private function check_unexpected_plugin_drops() {
		if ( ! Palec_Settings::get( 'monitor_plugin_drops', 1 ) ) {
			return;
		}

		if ( get_transient( 'palec_monitor_skip_plugin_diff' ) ) {
			return;
		}

		$previous = get_option( self::OPT_PLUGINS, null );
		if ( ! is_array( $previous ) ) {
			$this->maybe_snapshot_plugins();
			return;
		}

		$current = (array) get_option( 'active_plugins', array() );
		$dropped = array_values( array_diff( $previous, $current ) );

		if ( empty( $dropped ) ) {
			return;
		}

		// Recovery / force-deactivated list if present.
		$forced = get_option( 'wp_force_deactivated_plugins', array() );
		$forced_note = is_array( $forced ) && ! empty( $forced )
			? "\nWordPress force-deactivated: " . wp_json_encode( $forced )
			: '';

		$body = "Následující pluginy už nejsou aktivní (bez standardní deaktivace v adminu — typicky pád / recovery mode / nedokončený update):\n\n- "
			. implode( "\n- ", $dropped )
			. $forced_note
			. "\n";

		$this->send_throttled( 'plugindrop|' . md5( implode( ',', $dropped ) ), __( 'Neočekávaně deaktivovaný plugin', 'palec-b-complex' ), $body, HOUR_IN_SECONDS );

		// Update snapshot so we don't repeat the same drop forever.
		update_option( self::OPT_PLUGINS, $current, false );
	}

	/**
	 * WP Rocket sanity when plugin is active.
	 */
	private function check_wp_rocket() {
		if ( ! Palec_Settings::get( 'monitor_wp_rocket', 1 ) ) {
			return;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'wp-rocket/wp-rocket.php' ) ) {
			return;
		}

		$issues = array();

		if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
			$issues[] = 'Konstanta WP_CACHE není true (WP Rocket typicky vyžaduje WP_CACHE true v wp-config.php).';
		}

		$advanced = WP_CONTENT_DIR . '/advanced-cache.php';
		if ( ! file_exists( $advanced ) ) {
			$issues[] = 'Chybí wp-content/advanced-cache.php (drop-in pro page cache).';
		} elseif ( ! is_readable( $advanced ) ) {
			$issues[] = 'advanced-cache.php existuje, ale nelze číst.';
		}

		$config_dir = WP_CONTENT_DIR . '/wp-rocket-config';
		if ( is_dir( $config_dir ) && ! is_writable( $config_dir ) ) {
			$issues[] = 'Složka wp-rocket-config není zapisovatelná.';
		}

		if ( empty( $issues ) ) {
			return;
		}

		$body = "WP Rocket je aktivní, ale konfigurace vypadá rozbitě:\n\n- " . implode( "\n- ", $issues ) . "\n\nČasto po nedokončeném update / změně legal path / obnově ze zálohy.\n";
		$this->send_throttled( 'wprocket|' . md5( implode( '|', $issues ) ), __( 'WP Rocket — možné zaseknutí / rozbitá cache', 'palec-b-complex' ), $body, 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Note failed/finished bulk upgrades when WP provides result data.
	 *
	 * @param WP_Upgrader $upgrader Upgrader.
	 * @param array       $options  Options.
	 */
	public function on_upgrader_complete( $upgrader, $options ) {
		if ( ! Palec_Settings::get( 'monitor_updates', 1 ) ) {
			return;
		}

		if ( ! is_object( $upgrader ) || empty( $upgrader->result ) || ! is_wp_error( $upgrader->result ) ) {
			// Soft signal: after upgrades, schedule an early maintenance check.
			if ( ! empty( $options['action'] ) && 'update' === $options['action'] ) {
				wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON_WATCHDOG );
			}
			return;
		}

		$body = sprintf(
			"Aktualizace skončila chybou.\n\nTyp: %s\nChyba: %s\nDetail: %s\n",
			isset( $options['type'] ) ? $options['type'] : 'unknown',
			$upgrader->result->get_error_message(),
			wp_json_encode( $options )
		);

		$this->send_throttled( 'upgrade|' . $upgrader->result->get_error_code(), __( 'Chyba při aktualizaci', 'palec-b-complex' ), $body, 15 * MINUTE_IN_SECONDS );
	}

	/**
	 * Review automatic update results.
	 *
	 * @param array $results Results.
	 */
	public function on_automatic_updates_complete( $results ) {
		if ( ! Palec_Settings::get( 'monitor_updates', 1 ) || ! is_array( $results ) ) {
			return;
		}

		$failures = array();
		foreach ( $results as $type => $items ) {
			if ( empty( $items ) || ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				if ( empty( $item->result ) || ! is_wp_error( $item->result ) ) {
					continue;
				}
				$name = isset( $item->name ) ? $item->name : ( isset( $item->item->slug ) ? $item->item->slug : $type );
				$failures[] = $type . ': ' . $name . ' — ' . $item->result->get_error_message();
			}
		}

		if ( empty( $failures ) ) {
			return;
		}

		$body = "Automatické aktualizace WordPressu skončily s chybami:\n\n- " . implode( "\n- ", $failures ) . "\n";
		$this->send_throttled( 'autoupdate|' . md5( implode( '|', $failures ) ), __( 'Chyby automatických aktualizací', 'palec-b-complex' ), $body, HOUR_IN_SECONDS );
	}


	/* -------------------------------------------------------------------------
	 * Weekly Site Health digest (problems only — no "all clear" mail)
	 * ---------------------------------------------------------------------- */

	/**
	 * Build and send weekly digest — only when something is wrong.
	 */
	public function run_weekly_digest() {
		if ( ! Palec_Settings::get( 'monitor_weekly_health', 1 ) ) {
			return;
		}

		$report = $this->build_health_report();
		if ( empty( $report['has_issues'] ) || empty( $report['body'] ) ) {
			return;
		}

		$this->send_throttled(
			'weekly|' . gmdate( 'oW' ) . '|' . md5( $report['body'] ),
			__( 'Týdenní report — zjištěné problémy', 'palec-b-complex' ),
			$report['body'],
			5 * DAY_IN_SECONDS
		);
	}

	/**
	 * Manual check: e-mail only if issues found (same rule as weekly).
	 */
	public function handle_test_digest() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_monitor_test' );

		$report = $this->build_health_report();
		$flag   = 'palec_monitor_ok';

		if ( ! empty( $report['has_issues'] ) && ! empty( $report['body'] ) ) {
			$to   = $this->recipient();
			$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
			wp_mail(
				$to,
				sprintf( '[%s] %s', $site, __( 'Kontrola dozoru — zjištěné problémy', 'palec-b-complex' ) ),
				$report['body'] . "\n\n" . home_url( '/' )
			);
			$flag = 'palec_monitor_issues';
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

	/**
	 * Load wp-admin includes needed by Site Health when running outside wp-admin (cron).
	 */
	private function ensure_site_health_dependencies() {
		$admin_includes = ABSPATH . 'wp-admin/includes/';
		$files          = array(
			'file.php',
			'misc.php',
			'plugin.php',
			'theme.php',
			'update.php',
			'update-core.php',
		);

		foreach ( $files as $file ) {
			$path = $admin_includes . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once $admin_includes . 'class-wp-site-health.php';
		}
	}

	/**
	 * Hooks whose scheduled run is more than two days overdue.
	 *
	 * @return string[]
	 */
	private function stuck_cron_hooks() {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $timestamp => $events ) {
			if ( is_numeric( $timestamp ) && (int) $timestamp < time() - 2 * DAY_IN_SECONDS ) {
				$hooks = array_merge( $hooks, array_keys( (array) $events ) );
			}
		}
		return array_values( array_unique( $hooks ) );
	}

	/**
	 * Site Health HTML as readable plain text for e-mail.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function plain_text( $html ) {
		$text = wp_strip_all_tags( str_replace( '<', ' <', (string) $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Compose problems-only report.
	 *
	 * @return array{has_issues:bool,body:string}
	 */
	private function build_health_report() {
		$this->ensure_site_health_dependencies();

		$health = WP_Site_Health::get_instance();
		$issues = array();
		$extras = array();

		$map = array(
			'php_version'       => 'get_test_php_version',
			'sql_server'        => 'get_test_sql_server',
			'utf8mb4_support'   => 'get_test_utf8mb4_support',
			'scheduled_events'  => 'get_test_scheduled_events',
			'rest_availability' => 'get_test_rest_availability',
			'plugin_version'    => 'get_test_plugin_version',
			'theme_version'     => 'get_test_theme_version',
			'is_in_debug_mode'  => 'get_test_is_in_debug_mode',
			'https_status'      => 'get_test_https_status',
			'loopback_requests' => 'get_test_loopback_requests',
		);

		if ( wp_doing_cron() ) {
			// Neither test is meaningful inside WP-Cron: the REST test needs a logged-in
			// user (otherwise always 401), and events due in this same cron run would be
			// reported as failed although they are just waiting for their turn.
			unset( $map['rest_availability'], $map['scheduled_events'] );
			$stuck = $this->stuck_cron_hooks();
			if ( $stuck ) {
				$extras[] = 'Naplánované úlohy stojí déle než 2 dny: ' . implode( ', ', $stuck );
			}
		}

		foreach ( $map as $key => $method ) {
			if ( ! is_callable( array( $health, $method ) ) ) {
				continue;
			}
			try {
				$result = call_user_func( array( $health, $method ) );
			} catch ( Throwable $e ) {
				// Never let one Site Health test kill wp-cron / weekly digest.
				$extras[] = sprintf(
					'Site Health test „%s“ selhal: %s',
					$key,
					$e->getMessage()
				);
				continue;
			}
			if ( ! is_array( $result ) || empty( $result['status'] ) ) {
				continue;
			}
			if ( ! in_array( $result['status'], array( 'critical', 'recommended' ), true ) ) {
				continue;
			}
			$label    = isset( $result['label'] ) ? $this->plain_text( $result['label'] ) : $key;
			$issues[] = sprintf( '[%s] %s', strtoupper( $result['status'] ), $label );
			if ( ! empty( $result['description'] ) ) {
				$issues[] = '  → ' . $this->plain_text( $result['description'] );
			}
		}

		if ( file_exists( ABSPATH . '.maintenance' ) ) {
			$mtime    = (int) filemtime( ABSPATH . '.maintenance' );
			$extras[] = sprintf(
				'.maintenance stále existuje (od %s, stáří %d min) — web může být zaseknutý po updatu.',
				gmdate( 'c', $mtime ),
				(int) floor( ( time() - $mtime ) / MINUTE_IN_SECONDS )
			);
		}

		$last_fatal = get_option( self::OPT_LAST_FATAL, null );
		if ( is_array( $last_fatal ) && ! empty( $last_fatal['time'] ) && ( time() - (int) $last_fatal['time'] ) < WEEK_IN_SECONDS ) {
			$extras[] = sprintf(
				'Fatal error v posledních 7 dnech: %s (%s:%s, %s)',
				isset( $last_fatal['message'] ) ? $last_fatal['message'] : '',
				isset( $last_fatal['file'] ) ? $last_fatal['file'] : '',
				isset( $last_fatal['line'] ) ? $last_fatal['line'] : '',
				gmdate( 'c', (int) $last_fatal['time'] )
			);
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( 'wp-rocket/wp-rocket.php' ) ) {
			$rocket_issues = array();
			if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
				$rocket_issues[] = 'WP_CACHE není true';
			}
			if ( ! file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
				$rocket_issues[] = 'chybí advanced-cache.php';
			}
			if ( ! empty( $rocket_issues ) ) {
				$extras[] = 'WP Rocket rozbitý/nekompletní: ' . implode( ', ', $rocket_issues );
			}
		}

		$forced = get_option( 'wp_force_deactivated_plugins', array() );
		if ( is_array( $forced ) && ! empty( $forced ) ) {
			$extras[] = 'WordPress force-deactivated pluginy: ' . wp_json_encode( $forced );
		}

		if ( empty( $issues ) && empty( $extras ) ) {
			return array(
				'has_issues' => false,
				'body'       => '',
			);
		}

		$lines   = array();
		$lines[] = 'Na webu byly zjištěny problémy (Palec.net B-Complex — e-mail jen při chybách).';
		$lines[] = 'Prostředí: ' . wp_get_environment_type();
		$lines[] = 'WordPress: ' . get_bloginfo( 'version' ) . ' | PHP: ' . PHP_VERSION;
		$lines[] = '';

		if ( ! empty( $issues ) ) {
			$lines[] = '=== Site Health ===';
			foreach ( $issues as $issue ) {
				$lines[] = $issue;
			}
			$lines[] = '';
		}

		if ( ! empty( $extras ) ) {
			$lines[] = '=== Dozor B-Complex ===';
			foreach ( $extras as $extra ) {
				$lines[] = '- ' . $extra;
			}
			$lines[] = '';
		}

		return array(
			'has_issues' => true,
			'body'       => implode( "\n", $lines ),
		);
	}
}
