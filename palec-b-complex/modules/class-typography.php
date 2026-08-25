<?php
/**
 * Czech typography: non-breaking spaces after 1–2 letter words.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Typography module.
 */
class Palec_Typography {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'the_content', array( $this, 'fix_nbsp' ), 20 );
		add_filter( 'the_title', array( $this, 'fix_nbsp' ), 20 );
		add_filter( 'the_excerpt', array( $this, 'fix_nbsp' ), 20 );
	}

	/**
	 * Insert &nbsp; after short Czech words outside HTML tags.
	 *
	 * @param string $text Content.
	 * @return string
	 */
	public function fix_nbsp( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return $text;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return $text;
		}

		$parts = preg_split( '/(<[^>]+>)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $text;
		}

		foreach ( $parts as $i => $part ) {
			if ( '' === $part || '<' === $part[0] ) {
				continue;
			}
			$parts[ $i ] = $this->apply_nbsp_rules( $part );
		}

		return implode( '', $parts );
	}

	/**
	 * Apply nbsp rules to a plain-text segment.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	private function apply_nbsp_rules( $text ) {
		$words = array(
			'a', 'i', 'o', 'u', 'k', 's', 'v', 'z',
			'A', 'I', 'O', 'U', 'K', 'S', 'V', 'Z',
			'do', 'Do', 'ke', 'Ke', 'ku', 'Ku',
			'na', 'Na', 'od', 'Od', 'po', 'Po',
			'se', 'Se', 've', 'Ve', 'za', 'Za',
			'ze', 'Ze', 'už', 'Už', 'či', 'Či',
			'až', 'Až', 'co', 'Co',
		);

		$alt = implode(
			'|',
			array_map(
				static function ( $w ) {
					return preg_quote( $w, '/' );
				},
				$words
			)
		);

		$pattern = '/(?<=^|[\s\(\[„“\"\'])(' . $alt . ')(\s+)(?=\S)/u';

		return preg_replace( $pattern, '$1&nbsp;', $text );
	}
}
