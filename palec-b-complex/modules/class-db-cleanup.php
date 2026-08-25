<?php
/**
 * Database cleanup: revisions, spam, trashed content, expired transients.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DB cleanup module.
 */
class Palec_DB_Cleanup {

	const CRON_HOOK = 'palec_db_cleanup_cron';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'admin_post_palec_db_cleanup', array( $this, 'handle_manual_cleanup' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_cleanup' ) );
	}

	/**
	 * Schedule weekly cleanup when enabled in settings.
	 */
	public function maybe_schedule() {
		$auto = ! empty( Palec_Settings::get( 'db_cleanup_auto', 0 ) );

		if ( $auto && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::CRON_HOOK );
		}

		if ( ! $auto ) {
			$ts = wp_next_scheduled( self::CRON_HOOK );
			if ( $ts ) {
				wp_unschedule_event( $ts, self::CRON_HOOK );
			}
		}
	}

	/**
	 * Manual cleanup from settings page.
	 */
	public function handle_manual_cleanup() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}

		check_admin_referer( 'palec_db_cleanup' );

		$stats = $this->run_cleanup();

		$redirect = add_query_arg(
			array(
				'page'               => 'palec-b-complex',
				'palec_cleanup_done' => 1,
				'palec_del'          => (int) $stats['total'],
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Run cleanup routines.
	 *
	 * @return array{revisions:int,spam:int,trash:int,transients:int,total:int}
	 */
	public function run_cleanup() {
		global $wpdb;

		$stats = array(
			'revisions'  => 0,
			'spam'       => 0,
			'trash'      => 0,
			'transients' => 0,
			'total'      => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stats['revisions'] = (int) $wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stats['spam'] = (int) $wpdb->query(
			"DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stats['trash'] = (int) $wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		// Expired transients (options table).
		$time = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND option_value < %d
				LIMIT 500",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$time
			)
		);

		foreach ( (array) $expired as $timeout_name ) {
			$key = str_replace( '_transient_timeout_', '', $timeout_name );
			delete_transient( $key );
			++$stats['transients'];
		}

		if ( is_multisite() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$expired_site = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT meta_key FROM {$wpdb->sitemeta}
					WHERE meta_key LIKE %s
					AND meta_value < %d
					LIMIT 200",
					$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
					$time
				)
			);

			if ( is_array( $expired_site ) ) {
				foreach ( $expired_site as $timeout_name ) {
					$key = str_replace( '_site_transient_timeout_', '', $timeout_name );
					delete_site_transient( $key );
					++$stats['transients'];
				}
			}
		}

		$stats['total'] = $stats['revisions'] + $stats['spam'] + $stats['trash'] + $stats['transients'];

		/**
		 * Fires after DB cleanup.
		 *
		 * @param array $stats Stats.
		 */
		do_action( 'palec_db_cleanup_done', $stats );

		return $stats;
	}
}
