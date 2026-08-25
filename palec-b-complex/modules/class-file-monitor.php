<?php
/**
 * Integrity monitoring for critical files (wp-config.php, .htaccess).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File monitor module.
 */
class Palec_File_Monitor {

	const OPTION_HASHES     = 'palec_file_hashes';
	const OPTION_LAST_CHECK = 'palec_file_monitor_last_check';
	const CRON_HOOK         = 'palec_file_monitor_cron';
	const ADMIN_THROTTLE    = HOUR_IN_SECONDS;

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'schedule_cron' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_check' ) );
		add_action( 'admin_init', array( $this, 'maybe_admin_check' ) );
		add_filter( 'cron_schedules', array( $this, 'add_twice_daily_schedule' ) );
	}

	/**
	 * Register a twice-daily cron schedule if missing.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public function add_twice_daily_schedule( $schedules ) {
		if ( ! isset( $schedules['palec_twice_daily'] ) ) {
			$schedules['palec_twice_daily'] = array(
				'interval' => 12 * HOUR_IN_SECONDS,
				'display'  => __( 'Twice Daily (Palec)', 'palec-b-complex' ),
			);
		}
		return $schedules;
	}

	/**
	 * Ensure cron event is scheduled.
	 */
	public function schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'palec_twice_daily', self::CRON_HOOK );
		}
	}

	/**
	 * Throttled check when an admin visits wp-admin.
	 */
	public function maybe_admin_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$last = (int) get_option( self::OPTION_LAST_CHECK, 0 );
		if ( ( time() - $last ) < self::ADMIN_THROTTLE ) {
			return;
		}

		$this->run_check();
	}

	/**
	 * Paths to monitor.
	 *
	 * @return array<string,string> label => absolute path
	 */
	private function watched_files() {
		$files = array(
			'wp-config.php' => ABSPATH . 'wp-config.php',
			'.htaccess'     => ABSPATH . '.htaccess',
		);

		// wp-config sometimes lives one level above ABSPATH.
		if ( ! file_exists( $files['wp-config.php'] ) && file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ) {
			$files['wp-config.php'] = dirname( ABSPATH ) . '/wp-config.php';
		}

		return $files;
	}

	/**
	 * Compute current hashes and alert on changes.
	 */
	public function run_check() {
		update_option( self::OPTION_LAST_CHECK, time(), false );

		$stored  = get_option( self::OPTION_HASHES, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$current = array();
		$changed = array();

		foreach ( $this->watched_files() as $label => $path ) {
			if ( ! is_readable( $path ) ) {
				$current[ $label ] = null;
				continue;
			}

			$hash                = hash_file( 'sha256', $path );
			$current[ $label ] = $hash;

			if ( isset( $stored[ $label ] ) && $stored[ $label ] && $stored[ $label ] !== $hash ) {
				$changed[] = $label;
			}
		}

		// First run: store baseline silently.
		if ( empty( $stored ) ) {
			update_option( self::OPTION_HASHES, $current, false );
			return;
		}

		if ( ! empty( $changed ) ) {
			$this->send_alert( $changed );
			// Update baseline after alert to avoid repeat spam.
			update_option( self::OPTION_HASHES, $current, false );
		} else {
			// Keep hashes in sync (e.g. newly readable .htaccess).
			update_option( self::OPTION_HASHES, $current, false );
		}
	}

	/**
	 * Email admin about changed files.
	 *
	 * @param string[] $changed File labels.
	 */
	private function send_alert( array $changed ) {
		$to = get_option( 'admin_email' );
		if ( ! $to ) {
			return;
		}

		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Upozornění: změna kritických souborů', 'palec-b-complex' ),
			$site
		);

		$body  = __( 'Byly detekovány změny v následujících souborech:', 'palec-b-complex' ) . "\n\n";
		$body .= ' - ' . implode( "\n - ", $changed ) . "\n\n";
		$body .= sprintf(
			/* translators: %s: site URL */
			__( 'Web: %s', 'palec-b-complex' ),
			home_url( '/' )
		) . "\n";
		$body .= __( 'Nové hashe byly uloženy jako výchozí, aby se upozornění neopakovalo. Ověřte, že změna byla oprávněná.', 'palec-b-complex' ) . "\n";

		wp_mail( $to, $subject, $body );
	}
}
