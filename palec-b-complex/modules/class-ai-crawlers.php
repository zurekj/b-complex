<?php
/**
 * Allow / block AI crawlers via robots.txt.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI crawlers module.
 */
class Palec_AI_Crawlers {

	/**
	 * Known AI / training crawler user-agents.
	 *
	 * @return string[]
	 */
	public static function bot_list() {
		return array(
			'GPTBot',
			'ChatGPT-User',
			'OAI-SearchBot',
			'Google-Extended',
			'GoogleOther',
			'ClaudeBot',
			'anthropic-ai',
			'Applebot-Extended',
			'Bytespider',
			'CCBot',
			'cohere-ai',
			'Diffbot',
			'FacebookBot',
			'ImagesiftBot',
			'PerplexityBot',
			'YouBot',
		);
	}

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 20, 2 );
	}

	/**
	 * Append Allow/Disallow rules for AI bots.
	 *
	 * @param string $output Robots.txt body.
	 * @param bool   $public Blog public.
	 * @return string
	 */
	public function filter_robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}

		// allow | block — default allow (no rules added).
		$mode = Palec_Settings::get( 'ai_crawlers_mode', 'allow' );
		if ( 'block' !== $mode ) {
			return $output;
		}

		$lines   = array();
		$lines[] = '';
		$lines[] = '# Palec.net B-Complex — AI crawlers blocked';
		foreach ( self::bot_list() as $bot ) {
			$lines[] = 'User-agent: ' . $bot;
			$lines[] = 'Disallow: /';
			$lines[] = '';
		}

		return rtrim( $output ) . "\n" . implode( "\n", $lines );
	}
}
