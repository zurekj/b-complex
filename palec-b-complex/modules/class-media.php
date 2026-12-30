<?php
/**
 * Media: SVG upload (admins) with sanitization, lightweight lightbox.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media module.
 */
class Palec_Media {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'upload_mimes', array( $this, 'allow_svg_upload' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_svg_mime_type' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_svg_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'sanitize_svg_upload' ) );

		if ( Palec_Settings::is_lightbox_enabled() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_lightbox' ) );
		}
	}

	/**
	 * Allow SVG mime for users who can manage options.
	 *
	 * @param array $mimes Mimes.
	 * @return array
	 */
	public function allow_svg_upload( $mimes ) {
		if ( current_user_can( 'manage_options' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * Fix WP filetype check for SVG.
	 *
	 * @param array  $data     File data.
	 * @param string $file     Full path.
	 * @param string $filename Filename.
	 * @param array  $mimes    Mimes.
	 * @return array
	 */
	public function fix_svg_mime_type( $data, $file, $filename, $mimes ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! current_user_can( 'manage_options' ) ) {
			return $data;
		}

		$ext = isset( $data['ext'] ) ? $data['ext'] : '';
		if ( '' === $ext ) {
			$parsed = wp_check_filetype( $filename, $mimes );
			$ext    = $parsed['ext'];
		}

		if ( 'svg' === $ext ) {
			$data['ext']  = 'svg';
			$data['type'] = 'image/svg+xml';
		}

		return $data;
	}

	/**
	 * Clean an SVG before WordPress stores it.
	 *
	 * Decides by the file name: the type in the upload is sent by the browser and
	 * anyone can change it.
	 *
	 * @param array $file Upload data.
	 * @return array
	 */
	public function sanitize_svg_upload( $file ) {
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';
		$type = isset( $file['type'] ) ? (string) $file['type'] : '';
		if ( 'svg' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) && 'image/svg+xml' !== $type ) {
			return $file;
		}

		$contents = ! empty( $file['tmp_name'] ) && is_readable( $file['tmp_name'] )
			? file_get_contents( $file['tmp_name'] ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			: false;
		if ( false === $contents ) {
			$file['error'] = __( 'SVG soubor nelze načíst.', 'palec-b-complex' );
			return $file;
		}

		require_once PALEC_PATH . 'includes/class-svg-sanitizer.php';
		$clean = Palec_SVG_Sanitizer::sanitize( $contents );
		if ( '' === $clean ) {
			$file['error'] = __( 'SVG soubor je poškozený nebo ho nelze bezpečně vyčistit (např. obsahuje entity). Zkuste ho z grafického programu vyexportovat znovu jako „prosté SVG“.', 'palec-b-complex' );
			return $file;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $file['tmp_name'], $clean ) ) {
			$file['error'] = __( 'Vyčištěný SVG soubor nelze uložit.', 'palec-b-complex' );
			return $file;
		}
		$file['size'] = strlen( $clean );

		return $file;
	}

	/**
	 * Enqueue lightbox when the page likely has image links / blocks.
	 */
	public function maybe_enqueue_lightbox() {
		if ( is_admin() ) {
			return;
		}

		$load = false;

		if ( is_singular() ) {
			if ( has_block( 'core/image' ) || has_block( 'core/gallery' ) || has_shortcode( get_post()->post_content ?? '', 'gallery' ) ) {
				$load = true;
			} elseif ( ! empty( get_post()->post_content ) && preg_match( '/<a[^>]+href=["\'][^"\']+\.(jpe?g|png|gif|webp|avif)(\?[^"\']*)?["\']/i', get_post()->post_content ) ) {
				$load = true;
			}
		}

		// Elementor builds pages, headers and archives outside of the post content.
		if ( did_action( 'elementor/loaded' ) ) {
			$load = true;
		}

		/**
		 * Filter whether to load the Palec lightbox assets.
		 *
		 * @param bool $load Whether to load.
		 */
		$load = (bool) apply_filters( 'palec_load_lightbox', $load );

		if ( ! $load ) {
			return;
		}

		wp_enqueue_style(
			'palec-lightbox',
			PALEC_URL . 'assets/css/lightbox.css',
			array(),
			PALEC_VERSION
		);

		wp_enqueue_script(
			'palec-lightbox',
			PALEC_URL . 'assets/js/lightbox.js',
			array(),
			PALEC_VERSION,
			true
		);
	}
}
