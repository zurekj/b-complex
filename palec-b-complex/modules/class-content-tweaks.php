<?php
/**
 * Small content UX tweaks: clean archive titles, numeric slugs.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content tweaks module.
 */
class Palec_Content_Tweaks {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		if ( Palec_Settings::get( 'clean_archive_titles', 1 ) ) {
			add_filter( 'get_the_archive_title', array( $this, 'clean_archive_title' ) );
		}

		if ( Palec_Settings::get( 'allow_numeric_slugs', 1 ) ) {
			add_filter( 'wp_unique_post_slug', array( $this, 'allow_numeric_slug' ), 10, 4 );
		}
	}

	/**
	 * Strip "Category:", "Archives:" etc. from archive titles.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public function clean_archive_title( $title ) {
		if ( is_category() ) {
			$title = single_cat_title( '', false );
		} elseif ( is_tag() ) {
			$title = single_tag_title( '', false );
		} elseif ( is_author() ) {
			$title = get_the_author();
		} elseif ( is_year() ) {
			$title = get_the_date( _x( 'Y', 'yearly archives date format', 'palec-b-complex' ) );
		} elseif ( is_month() ) {
			$title = get_the_date( _x( 'F Y', 'monthly archives date format', 'palec-b-complex' ) );
		} elseif ( is_day() ) {
			$title = get_the_date();
		} elseif ( is_post_type_archive() ) {
			$title = post_type_archive_title( '', false );
		} elseif ( is_tax() ) {
			$title = single_term_title( '', false );
		}

		return $title;
	}

	/**
	 * Allow purely numeric post slugs (WP otherwise suffixes them).
	 *
	 * @param string $slug        Unique slug.
	 * @param int    $post_id     Post ID.
	 * @param string $post_status Status.
	 * @param string $post_type   Type.
	 * @return string
	 */
	public function allow_numeric_slug( $slug, $post_id, $post_status, $post_type ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( ! ctype_digit( (string) $slug ) ) {
			return $slug;
		}

		// If WP mangled a numeric slug (e.g. 2024-2), try to keep original requested slug when unique.
		$original = isset( $_POST['post_name'] ) ? sanitize_title( wp_unslash( $_POST['post_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $original || ! ctype_digit( $original ) ) {
			// Also handle when the filtered slug is already numeric and unique enough.
			$original = $slug;
		}

		if ( ! ctype_digit( $original ) ) {
			return $slug;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID != %d LIMIT 1",
				$original,
				$post_type,
				$post_id
			)
		);

		return $exists ? $slug : $original;
	}
}
