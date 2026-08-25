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
			$mimes['svg']  = 'image/svg+xml';
			$mimes['svgz'] = 'image/svg+xml';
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

		if ( in_array( $ext, array( 'svg', 'svgz' ), true ) ) {
			$data['ext']  = 'svg' === $ext ? 'svg' : 'svgz';
			$data['type'] = 'image/svg+xml';
		}

		return $data;
	}

	/**
	 * Sanitize SVG on upload.
	 *
	 * @param array $file Upload file array.
	 * @return array
	 */
	public function sanitize_svg_upload( $file ) {
		if ( empty( $file['type'] ) || 'image/svg+xml' !== $file['type'] ) {
			return $file;
		}

		if ( empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
			return $file;
		}

		$contents = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents ) {
			$file['error'] = __( 'SVG soubor nelze načíst.', 'palec-b-complex' );
			return $file;
		}

		$clean = $this->sanitize_svg_markup( $contents );
		if ( '' === $clean ) {
			$file['error'] = __( 'SVG soubor obsahuje nepověřený obsah a byl odmítnut.', 'palec-b-complex' );
			return $file;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file['tmp_name'], $clean );

		return $file;
	}

	/**
	 * Strip dangerous constructs from SVG markup.
	 *
	 * @param string $svg Raw SVG.
	 * @return string
	 */
	private function sanitize_svg_markup( $svg ) {
		// Reject if PHP or XML entity expansion tricks appear.
		if ( preg_match( '/<\?(?:php|=)/i', $svg ) ) {
			return '';
		}

		$svg = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $svg );
		$svg = preg_replace( '/<foreignObject\b[^>]*>.*?<\/foreignObject>/is', '', $svg );
		$svg = preg_replace( '/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg );
		$svg = preg_replace( '/\shref\s*=\s*("\s*javascript:[^"]*"|\'\s*javascript:[^\']*\')/i', '', $svg );
		$svg = preg_replace( '/\sxlink:href\s*=\s*("\s*javascript:[^"]*"|\'\s*javascript:[^\']*\')/i', '', $svg );
		$svg = preg_replace( '/<(?:use|image|a)\b[^>]*\b(?:href|xlink:href)\s*=\s*["\']\s*javascript:/i', '', $svg );

		if ( ! preg_match( '/<svg\b/i', $svg ) ) {
			return '';
		}

		return $svg;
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
			} elseif ( ! empty( get_post()->post_content ) && preg_match( '/<a[^>]+href=["\'][^"\']+\.(jpe?g|png|gif|webp)(\?[^"\']*)?["\']/i', get_post()->post_content ) ) {
				$load = true;
			}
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
