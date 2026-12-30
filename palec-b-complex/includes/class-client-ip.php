<?php
/**
 * Visitor IP address and the country check for the login page.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client IP helper.
 */
class Palec_Client_IP {

	/**
	 * Countries whose addresses are bundled in data/ip-ranges.php.
	 */
	const ALLOWED_COUNTRIES = array( 'CZ', 'SK' );

	/**
	 * Cloudflare proxy ranges: https://www.cloudflare.com/ips/
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Visitor IP address.
	 *
	 * CF-Connecting-IP is only trusted when the connection really comes from
	 * Cloudflare; anyone else could send the header to pose as another address.
	 *
	 * @return string Empty string when unknown (e.g. WP-CLI).
	 */
	public static function get() {
		$remote = self::remote_addr();

		if ( self::is_cloudflare( $remote ) ) {
			$visitor = self::normalize( self::server_value( 'HTTP_CF_CONNECTING_IP' ) );
			if ( '' !== $visitor ) {
				return $visitor;
			}
		}

		return $remote;
	}

	/**
	 * Whether the current visitor may open the login page.
	 *
	 * Anything that cannot be decided is allowed, so that a missing data file
	 * or an unusual proxy never locks everybody out.
	 *
	 * @param string|null $allowlist Extra addresses/ranges; null = saved setting.
	 * @return array{allowed:bool,ip:string,reason:string} Reason: unknown, allowlist, country, local, no_data, foreign.
	 */
	public static function check_login_country( $allowlist = null ) {
		$ip     = self::get();
		$result = array(
			'allowed' => true,
			'ip'      => $ip,
			'reason'  => 'unknown',
		);

		if ( '' === $ip ) {
			return $result;
		}

		if ( null === $allowlist ) {
			$allowlist = (string) Palec_Settings::get( 'login_country_allowlist', '' );
		}
		if ( self::in_ranges( $ip, self::parse_ranges( $allowlist ) ) ) {
			$result['reason'] = 'allowlist';
			return $result;
		}

		// Cloudflare geolocates the visitor, which beats the registry data below.
		// XX = unknown country, T1 = Tor.
		$country = self::cloudflare_country();
		if ( '' !== $country && 'XX' !== $country ) {
			$result['allowed'] = in_array( $country, self::ALLOWED_COUNTRIES, true );
			$result['reason']  = $result['allowed'] ? 'country' : 'foreign';
			return $result;
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			$result['reason'] = 'local';
			return $result;
		}

		$ranges = self::country_ranges();
		if ( empty( $ranges ) ) {
			$result['reason'] = 'no_data';
			return $result;
		}

		$result['allowed'] = self::in_ranges( $ip, $ranges );
		$result['reason']  = $result['allowed'] ? 'country' : 'foreign';
		return $result;
	}

	/**
	 * Plugin activation: the country limit is on by default, so an administrator who
	 * activates the plugin from abroad gets their address allowed.
	 */
	public static function on_activation() {
		$check = self::check_login_country();
		if ( $check['allowed'] || ! Palec_Settings::is_login_country_limited() ) {
			return;
		}

		$settings = Palec_Settings::all();
		$settings['login_country_allowlist'] = trim( $settings['login_country_allowlist'] . "\n" . $check['ip'] );
		update_option( Palec_Settings::OPTION_KEY, $settings, false );
	}

	/**
	 * Split user input into valid addresses / CIDR ranges.
	 *
	 * @param string $raw Text separated by whitespace, commas or semicolons.
	 * @return string[]
	 */
	public static function parse_ranges( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $item ) {
			$parts = explode( '/', $item );
			if ( count( $parts ) > 2 || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
				continue;
			}
			if ( isset( $parts[1] ) ) {
				$max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
				// A /0 would switch the whole protection off by a typo.
				if ( ! ctype_digit( $parts[1] ) || (int) $parts[1] < 1 || (int) $parts[1] > $max ) {
					continue;
				}
			}
			$out[] = $item;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether an address belongs to any of the ranges.
	 *
	 * @param string   $ip     IPv4 or IPv6 address.
	 * @param string[] $ranges Valid addresses or CIDR ranges.
	 * @return bool
	 */
	public static function in_ranges( $ip, array $ranges ) {
		$address = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $address ) {
			return false;
		}
		$length = strlen( $address );

		foreach ( $ranges as $range ) {
			$parts   = explode( '/', $range );
			$network = inet_pton( $parts[0] );
			if ( false === $network || strlen( $network ) !== $length ) {
				continue;
			}

			$bits  = isset( $parts[1] ) ? (int) $parts[1] : $length * 8;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $address, 0, $bytes ) !== substr( $network, 0, $bytes ) ) {
				continue;
			}

			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
			if ( ( ord( $address[ $bytes ] ) & $mask ) === ( ord( $network[ $bytes ] ) & $mask ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Bundled ranges of the allowed countries.
	 *
	 * @return string[]
	 */
	private static function country_ranges() {
		$file = PALEC_PATH . 'data/ip-ranges.php';
		$data = is_readable( $file ) ? include $file : array();
		$out  = array();
		foreach ( self::ALLOWED_COUNTRIES as $country ) {
			if ( ! is_array( $data ) || empty( $data[ $country ] ) ) {
				return array(); // Incomplete data must not block a whole country.
			}
			$out = array_merge( $out, preg_split( '/\s+/', $data[ $country ], -1, PREG_SPLIT_NO_EMPTY ) );
		}
		return $out;
	}

	/**
	 * Country reported by Cloudflare, if the request came through it.
	 *
	 * @return string Two-character code or empty string.
	 */
	private static function cloudflare_country() {
		if ( ! self::is_cloudflare( self::remote_addr() ) ) {
			return '';
		}
		$country = strtoupper( self::server_value( 'HTTP_CF_IPCOUNTRY' ) );
		return preg_match( '/^[A-Z][A-Z0-9]$/', $country ) ? $country : '';
	}

	/**
	 * Whether an address is a Cloudflare proxy.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	private static function is_cloudflare( $ip ) {
		return self::in_ranges( $ip, self::CLOUDFLARE_RANGES );
	}

	/**
	 * Address of the direct connection.
	 *
	 * @return string
	 */
	private static function remote_addr() {
		return self::normalize( self::server_value( 'REMOTE_ADDR' ) );
	}

	/**
	 * Validate an address and unwrap IPv4 mapped to IPv6 (::ffff:1.2.3.4).
	 *
	 * @param string $ip Address.
	 * @return string Empty string when invalid.
	 */
	private static function normalize( $ip ) {
		if ( 0 === stripos( $ip, '::ffff:' ) && filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip = substr( $ip, 7 );
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Read a $_SERVER value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function server_value( $key ) {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}
}
