<?php
/**
 * Local SEO inventory: published content vs sitemap URL count (alerts on big gaps).
 *
 * Full GSC "indexed vs published" needs OAuth per property — not bundled here.
 * This catches broken/missing sitemaps and obvious coverage plumbing issues.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO inventory module.
 */
class Palec_SEO_Inventory {

	const CRON_HOOK = 'palec_seo_inventory_weekly';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_weekly' ) );
		add_action( 'admin_post_palec_seo_inventory', array( $this, 'handle_manual' ) );
	}

	/**
	 * Schedule weekly check.
	 */
	public function schedule() {
		if ( ! Palec_Settings::get( 'seo_inventory_enabled', 1 ) ) {
			$ts = wp_next_scheduled( self::CRON_HOOK );
			if ( $ts ) {
				wp_unschedule_event( $ts, self::CRON_HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'weekly', self::CRON_HOOK );
		}
	}

	/**
	 * Weekly: mail only on problems.
	 */
	public function run_weekly() {
		$report = $this->build_report();
		if ( empty( $report['has_issues'] ) ) {
			return;
		}
		$this->mail_report( $report['body'] );
	}

	/**
	 * Manual run.
	 */
	public function handle_manual() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}
		check_admin_referer( 'palec_seo_inventory' );

		$report = $this->build_report();
		$flag   = 'palec_seo_inv_ok';
		if ( ! empty( $report['has_issues'] ) ) {
			$this->mail_report( $report['body'] );
			$flag = 'palec_seo_inv_issues';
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
	 * Send alert mail.
	 *
	 * @param string $body Body.
	 */
	private function mail_report( $body ) {
		$to   = Palec_Settings::get_alert_email();
		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		wp_mail(
			$to,
			sprintf( '[%s] %s', $site, __( 'SEO inventura — nesoulad obsahu / sitemap', 'palec-b-complex' ) ),
			$body . "\n\n" . home_url( '/' )
		);
	}

	/**
	 * Build inventory + detect issues.
	 *
	 * @return array{has_issues:bool,body:string,stats:array}
	 */
	private function build_report() {
		$published = $this->count_published_content();
		$sitemap   = $this->count_sitemap_urls();

		$stats = array(
			'published_total' => $published['total'],
			'by_type'         => $published['by_type'],
			'sitemap_urls'    => $sitemap['count'],
			'sitemap_error'   => $sitemap['error'],
			'sitemap_index'   => $sitemap['index_url'],
		);

		$issues = array();
		$min    = max( 5, (int) Palec_Settings::get( 'seo_inventory_min_published', 10 ) );
		$ratio  = (float) Palec_Settings::get( 'seo_inventory_min_ratio', 0.35 );

		if ( $sitemap['error'] ) {
			$issues[] = 'Sitemap nejde načíst: ' . $sitemap['error'];
		} elseif ( $published['total'] >= $min && $sitemap['count'] === 0 ) {
			$issues[] = sprintf(
				'Publikovaný obsah: %d položek, ale v sitemap je 0 URL — indexace přes sitemap pravděpodobně nefunguje.',
				$published['total']
			);
		} elseif ( $published['total'] >= $min && $sitemap['count'] < (int) floor( $published['total'] * $ratio ) ) {
			$issues[] = sprintf(
				'Velký nesoulad: publikováno ~%d položek (post types), sitemap obsahuje jen %d URL (práh %.0f %% z publikovaných). Zkontrolujte vyloučené typy, noindex, nebo rozbitý sitemap plugin.',
				$published['total'],
				$sitemap['count'],
				$ratio * 100
			);
		}

		// blog_public = 0
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$issues[] = 'Ve Settings → Reading je zapnuté „Discourage search engines“ (blog_public=0) — Google nemá indexovat.';
		}

		if ( empty( $issues ) ) {
			return array(
				'has_issues' => false,
				'body'       => '',
				'stats'      => $stats,
			);
		}

		$lines   = array();
		$lines[] = 'Lokální SEO inventura (Palec.net B-Complex) — bez GSC OAuth.';
		$lines[] = 'Pozn.: Oficiální API nevrací spolehlivý „počet indexovaných URL“ najednou; toto hlídá WP obsah vs. sitemap (častá příčina děr v indexaci).';
		$lines[] = '';
		$lines[] = '=== Nálezy ===';
		foreach ( $issues as $issue ) {
			$lines[] = '- ' . $issue;
		}
		$lines[] = '';
		$lines[] = '=== Statistiky ===';
		$lines[] = 'Publikovaný obsah (public post types): ' . $published['total'];
		foreach ( $published['by_type'] as $type => $count ) {
			$lines[] = '  - ' . $type . ': ' . $count;
		}
		$lines[] = 'URL ve sitemap: ' . $sitemap['count'];
		$lines[] = 'Sitemap index: ' . $sitemap['index_url'];
		$lines[] = '';
		$lines[] = 'Pro detail indexace/kanonizace v GSC použijte Search Console UI (Coverage / Page indexing), nebo pozdější napojení přes service account.';

		return array(
			'has_issues' => true,
			'body'       => implode( "\n", $lines ),
			'stats'      => $stats,
		);
	}

	/**
	 * Count published public content.
	 *
	 * @return array{total:int,by_type:array<string,int>}
	 */
	private function count_published_content() {
		$types  = get_post_types( array( 'public' => true ), 'names' );
		$by     = array();
		$total  = 0;
		foreach ( $types as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			$counts = wp_count_posts( $type );
			$n      = isset( $counts->publish ) ? (int) $counts->publish : 0;
			if ( $n > 0 ) {
				$by[ $type ] = $n;
				$total      += $n;
			}
		}
		return array(
			'total'   => $total,
			'by_type' => $by,
		);
	}

	/**
	 * Count URLs across WP sitemap index (core) or common fallbacks.
	 *
	 * @return array{count:int,error:string,index_url:string}
	 */
	private function count_sitemap_urls() {
		$candidates = array(
			home_url( '/wp-sitemap.xml' ),
			home_url( '/sitemap_index.xml' ),
			home_url( '/sitemap.xml' ),
		);

		$index_url = '';
		$index_xml = '';
		$error     = '';

		foreach ( $candidates as $url ) {
			$response = wp_remote_get( $url, array( 'timeout' => 20, 'redirection' => 3 ) );
			if ( is_wp_error( $response ) ) {
				$error = $response->get_error_message();
				continue;
			}
			$code = wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			if ( $code >= 200 && $code < 300 && is_string( $body ) && false !== strpos( $body, '<') ) {
				$index_url = $url;
				$index_xml = $body;
				$error     = '';
				break;
			}
			$error = 'HTTP ' . $code . ' for ' . $url;
		}

		if ( ! $index_xml ) {
			return array(
				'count'     => 0,
				'error'     => $error ? $error : 'Sitemap nenalezena',
				'index_url' => $candidates[0],
			);
		}

		$count = 0;

		// Sitemap index → fetch child sitemaps (capped).
		if ( false !== stripos( $index_xml, '<sitemapindex' ) ) {
			preg_match_all( '/<loc>\s*(.*?)\s*<\/loc>/i', $index_xml, $m );
			$children = isset( $m[1] ) ? array_slice( $m[1], 0, 30 ) : array();
			foreach ( $children as $child ) {
				$child = esc_url_raw( html_entity_decode( $child, ENT_QUOTES ) );
				if ( ! $child ) {
					continue;
				}
				$res = wp_remote_get( $child, array( 'timeout' => 20 ) );
				if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) >= 400 ) {
					continue;
				}
				$child_body = wp_remote_retrieve_body( $res );
				$count     += preg_match_all( '/<url\b/i', (string) $child_body );
			}
		} else {
			$count = preg_match_all( '/<url\b/i', $index_xml );
		}

		return array(
			'count'     => (int) $count,
			'error'     => '',
			'index_url' => $index_url,
		);
	}
}
