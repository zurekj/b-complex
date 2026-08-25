<?php
/**
 * ACF production safeguards (no-op when ACF is inactive).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ACF module.
 */
class Palec_ACF {

	/**
	 * @var bool
	 */
	private $configured = false;

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'acf/init', array( $this, 'configure_acf' ) );
		add_action( 'plugins_loaded', array( $this, 'maybe_configure_late' ), 20 );
	}

	/**
	 * Configure ACF when available.
	 */
	public function configure_acf() {
		if ( $this->configured || ! function_exists( 'acf_get_setting' ) ) {
			return;
		}

		$this->configured = true;

		if ( 'production' === wp_get_environment_type() ) {
			add_filter( 'acf/settings/show_admin', '__return_false' );
		}

		add_filter( 'acf/settings/save_json', array( $this, 'maybe_json_path' ) );
		add_filter( 'acf/settings/load_json', array( $this, 'maybe_load_json_paths' ) );
	}

	/**
	 * Late configure if ACF is already loaded.
	 */
	public function maybe_configure_late() {
		if ( function_exists( 'acf_get_setting' ) ) {
			$this->configure_acf();
		}
	}

	/**
	 * Use theme acf-json directory when present.
	 *
	 * @param string $path Default path.
	 * @return string
	 */
	public function maybe_json_path( $path ) {
		$theme_path = get_stylesheet_directory() . '/acf-json';
		if ( is_dir( $theme_path ) ) {
			return $theme_path;
		}
		return $path;
	}

	/**
	 * Ensure theme acf-json is in load paths.
	 *
	 * @param array $paths Paths.
	 * @return array
	 */
	public function maybe_load_json_paths( $paths ) {
		$theme_path = get_stylesheet_directory() . '/acf-json';
		if ( is_dir( $theme_path ) && ! in_array( $theme_path, $paths, true ) ) {
			$paths[] = $theme_path;
		}
		return $paths;
	}
}
