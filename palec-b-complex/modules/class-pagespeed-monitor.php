<?php
/**
 * PageSpeed Insights / Lighthouse monitoring (practical alternative to GSC OAuth).
 *
 * GSC does not expose contrast / image audits per site without heavy OAuth.
 * PSI API covers LCP (lab + field), accessibility contrast, image opportunities.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PageSpeed monitor module.
 */
class Palec_PageSpeed_Monitor {

	const CRON_HOOK = 'palec_pagespeed_weekly';

	/**
	 * Audits that typically signal "agency-relevant" trouble.
	 *
	 * @var string[]
	 */
	private $watched_audits = array(
		'largest-contentful-paint',
		'cumulative-layout-shift',
		'interaction-to-next-paint',
		'color-contrast',
		'uses-optimized-images',
		'modern-image-formats',
		'uses-responsive-images',
		'offscreen-images',
		'unsized-images',
		'priority-hints',
	);

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_weekly' ) );
		add_action( 'admin_post_palec_pagespeed_check', array( $this, 'handle_manual_check' ) );
	}

	/**
	 * Schedule weekly run.
	 */
	public function schedule() {
		if ( ! Palec_Settings::get( 'psi_enabled', 0 ) ) {
			$ts = wp_next_scheduled( self::CRON_HOOK );
			if ( $ts ) {
				wp_unschedule_event( $ts, self::CRON_HOOK );
			}
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'weekly', self::CRON_HOOK );
		}
	}

	/**
	 * API key from constant or settings.
	 *
	 * @return string
	 */
	private function api_key() {
		if ( defined( 'PALEC_PSI_API_KEY' ) && PALEC_PSI_API_KEY ) {
			return (string) PALEC_PSI_API_KEY;
		}
		return trim( (string) Palec_Settings::get( 'psi_api_key', '' ) );
	}

	/**
	 * URLs to analyse.
	 *
	 * @return string[]
	 */
	private function urls() {
		$urls   = array( home_url( '/' ) );
		$extra  = (string) Palec_Settings::get( 'psi_extra_urls', '' );
		$lines  = preg_split( '/\r\n|\r|\n/', $extra );
		foreach ( (array) $lines as $line ) {
			$line = esc_url_raw( trim( $line ) );
			if ( $line ) {
				$urls[] = $line;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Weekly cron.
	 */
	public function run_weekly() {
		if ( ! Palec_Settings::get( 'psi_enabled', 0 ) ) {
			return;
		}

		if ( 'production' !== wp_get_environment_type() && ! Palec_Settings::get( 'psi_on_non_production', 0 ) ) {
			return;
		}

		$report = $this->build_problems_report();
		if ( empty( $report['has_issues'] ) ) {
			return;
		}

		$to   = Palec_Settings::get_alert_email();
		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		wp_mail(
			$to,
			sprintf( '[%s] %s', $site, __( 'PageSpeed / CWV — zjištěné problémy', 'palec-b-complex' ) ),
			$report['body'] . "\n\n" . home_url( '/' )
		);
	}

	/**
	 * Manual check from tools.
	 */
	public function handle_manual_check() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_pagespeed_check' );

		$report = $this->build_problems_report();
		$flag   = 'palec_psi_ok';

		if ( ! empty( $report['has_issues'] ) ) {
			$to   = Palec_Settings::get_alert_email();
			$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
			wp_mail(
				$to,
				sprintf( '[%s] %s', $site, __( 'PageSpeed kontrola — zjištěné problémy', 'palec-b-complex' ) ),
				$report['body'] . "\n\n" . home_url( '/' )
			);
			$flag = 'palec_psi_issues';
		} elseif ( ! empty( $report['error'] ) ) {
			$flag = 'palec_psi_error';
			set_transient( 'palec_psi_last_error', $report['error'], 5 * MINUTE_IN_SECONDS );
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
	 * Run PSI for configured URLs; return problems-only body.
	 *
	 * @return array{has_issues:bool,body:string,error?:string}
	 */
	private function build_problems_report() {
		$key = $this->api_key();
		if ( '' === $key ) {
			return array(
				'has_issues' => false,
				'body'       => '',
				'error'      => __( 'Chybí PageSpeed Insights API klíč.', 'palec-b-complex' ),
			);
		}

		$strategy = Palec_Settings::get( 'psi_strategy', 'mobile' );
		$strategy = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';
		$min_perf = max( 1, min( 100, (int) Palec_Settings::get( 'psi_min_performance', 50 ) ) );

		$all_issues = array();
		$errors     = array();

		foreach ( $this->urls() as $url ) {
			$result = $this->fetch_psi( $url, $key, $strategy );
			if ( is_wp_error( $result ) ) {
				$errors[] = $url . ' — ' . $result->get_error_message();
				continue;
			}

			$url_issues = $this->extract_issues( $result, $url, $min_perf );
			if ( ! empty( $url_issues ) ) {
				$all_issues[] = 'URL: ' . $url;
				foreach ( $url_issues as $issue ) {
					$all_issues[] = '  - ' . $issue;
				}
				$all_issues[] = '';
			}
		}

		if ( ! empty( $errors ) && empty( $all_issues ) ) {
			return array(
				'has_issues' => true,
				'body'       => "Nepodařilo se načíst PageSpeed data:\n\n- " . implode( "\n- ", $errors ) . "\n",
				'error'      => implode( '; ', $errors ),
			);
		}

		if ( empty( $all_issues ) ) {
			return array(
				'has_issues' => false,
				'body'       => '',
			);
		}

		$lines   = array();
		$lines[] = 'PageSpeed Insights / Lighthouse našel problémy (Palec.net B-Complex).';
		$lines[] = 'Strategie: ' . $strategy . ' | Práh Performance skóre: ' . $min_perf;
		$lines[] = '(Search Console OAuth nepoužíváme — PSI dává LCP, kontrast i image audity jedním API klíčem.)';
		$lines[] = '';
		$lines   = array_merge( $lines, $all_issues );

		if ( ! empty( $errors ) ) {
			$lines[] = 'Částečné chyby API:';
			foreach ( $errors as $err ) {
				$lines[] = '- ' . $err;
			}
		}

		return array(
			'has_issues' => true,
			'body'       => implode( "\n", $lines ),
		);
	}

	/**
	 * Call PSI API.
	 *
	 * @param string $url      URL.
	 * @param string $key      API key.
	 * @param string $strategy mobile|desktop.
	 * @return array|WP_Error
	 */
	private function fetch_psi( $url, $key, $strategy ) {
		$endpoint  = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' . http_build_query(
			array(
				'url'      => $url,
				'key'      => $key,
				'strategy' => $strategy,
			)
		);
		$endpoint .= '&category=performance&category=accessibility&category=best-practices';

		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'palec_psi_http', $msg );
		}

		return $body;
	}

	/**
	 * Pull failing audits + bad field CWV + low category scores.
	 *
	 * @param array  $data     PSI response.
	 * @param string $url      URL.
	 * @param int    $min_perf Min performance 0-100.
	 * @return string[]
	 */
	private function extract_issues( array $data, $url, $min_perf ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$issues = array();

		// Field data (CrUX) — same source GSC CWV uses.
		foreach ( array( 'loadingExperience', 'originLoadingExperience' ) as $exp_key ) {
			if ( empty( $data[ $exp_key ]['metrics'] ) || ! is_array( $data[ $exp_key ]['metrics'] ) ) {
				continue;
			}
			$label = ( 'loadingExperience' === $exp_key ) ? 'Field CWV (URL)' : 'Field CWV (origin)';
			foreach ( $data[ $exp_key ]['metrics'] as $metric => $info ) {
				if ( empty( $info['category'] ) || 'SLOW' !== $info['category'] ) {
					continue;
				}
				$pct = isset( $info['percentile'] ) ? $info['percentile'] : '?';
				$issues[] = sprintf( '%s: %s je SLOW (percentil %s)', $label, $metric, $pct );
			}
		}

		$lhr = isset( $data['lighthouseResult'] ) ? $data['lighthouseResult'] : null;
		if ( ! is_array( $lhr ) ) {
			return $issues;
		}

		if ( ! empty( $lhr['categories']['performance']['score'] ) || isset( $lhr['categories']['performance']['score'] ) ) {
			$perf = $lhr['categories']['performance']['score'];
			if ( null !== $perf ) {
				$perf100 = (int) round( (float) $perf * 100 );
				if ( $perf100 < $min_perf ) {
					$issues[] = sprintf( 'Lighthouse Performance skóre %d/100 (práh %d)', $perf100, $min_perf );
				}
			}
		}

		$audits = isset( $lhr['audits'] ) && is_array( $lhr['audits'] ) ? $lhr['audits'] : array();
		foreach ( $this->watched_audits as $audit_id ) {
			if ( empty( $audits[ $audit_id ] ) || ! is_array( $audits[ $audit_id ] ) ) {
				continue;
			}
			$audit = $audits[ $audit_id ];
			if ( ! $this->audit_failed( $audit ) ) {
				continue;
			}
			$title = isset( $audit['title'] ) ? $audit['title'] : $audit_id;
			$disp  = isset( $audit['displayValue'] ) ? ' (' . $audit['displayValue'] . ')' : '';
			$issues[] = $title . $disp;
		}

		return $issues;
	}

	/**
	 * Whether a Lighthouse audit should be reported.
	 *
	 * @param array $audit Audit node.
	 * @return bool
	 */
	private function audit_failed( array $audit ) {
		if ( ! array_key_exists( 'score', $audit ) || null === $audit['score'] ) {
			return false;
		}
		$mode = isset( $audit['scoreDisplayMode'] ) ? $audit['scoreDisplayMode'] : '';
		if ( in_array( $mode, array( 'manual', 'notApplicable', 'informative' ), true ) ) {
			return false;
		}
		// Binary fail or numeric weak (< 0.5 ≈ orange/red).
		return (float) $audit['score'] < 0.5;
	}
}
