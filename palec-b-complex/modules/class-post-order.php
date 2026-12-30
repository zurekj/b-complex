<?php
/**
 * Manual order of posts by dragging (replaces Simple Custom Post Order and Post Types Order).
 *
 * Uses the core menu_order column, the same as those plugins, so an existing order is kept.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post order module.
 */
class Palec_Post_Order {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'pre_get_posts', array( $this, 'apply_order' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_palec_post_order', array( $this, 'save_order' ) );
	}

	/**
	 * Whether another ordering plugin is active.
	 *
	 * @return bool
	 */
	public static function has_conflict() {
		return class_exists( 'SCPO_Engine', false ) || class_exists( 'CPTO', false );
	}

	/**
	 * Post types that can be ordered. Pages have their own "Order" field and tree,
	 * products are ordered by WooCommerce.
	 *
	 * @return array<string,string> Name => label.
	 */
	public static function available_types() {
		$out = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			$is_core = $type->_builtin && 'post' !== $type->name;
			if ( ! $is_core && ! $type->hierarchical && 'product' !== $type->name && 0 !== strpos( $type->name, 'shop_' ) && 'acf-' !== substr( $type->name, 0, 4 ) ) {
				$out[ $type->name ] = $type->labels->name;
			}
		}
		return $out;
	}

	/**
	 * Types chosen in the settings; before the first save the ones used by a
	 * previously installed ordering plugin.
	 *
	 * @return string[]
	 */
	public static function types() {
		$types = Palec_Settings::get( 'order_post_types' );
		if ( is_array( $types ) ) {
			return $types;
		}
		$old = get_option( 'scporder_options' );
		return is_array( $old ) && isset( $old['objects'] ) && is_array( $old['objects'] ) ? array_map( 'strval', $old['objects'] ) : array();
	}

	/**
	 * Whether the module orders the given type.
	 *
	 * @param mixed $type Post type of a query.
	 * @return bool
	 */
	private function is_ordered( $type ) {
		if ( is_array( $type ) && 1 === count( $type ) ) {
			$type = reset( $type );
		}
		return is_string( $type ) && '' !== $type && in_array( $type, self::types(), true ) && ! self::has_conflict();
	}

	/**
	 * Use the manual order unless the query asks for another one.
	 *
	 * @param WP_Query $query Query.
	 */
	public function apply_order( $query ) {
		if ( $query->get( 'orderby' ) || $query->is_search() || $query->is_feed() ) {
			return;
		}
		$type = $query->get( 'post_type' );
		if ( ! $type && $query->is_main_query() && ( $query->is_home() || $query->is_category() || $query->is_tag() ) ) {
			$type = 'post';
		}
		if ( $this->is_ordered( $type ) ) {
			// New posts have menu_order 0, so they come first, the latest on top.
			$query->set(
				'orderby',
				array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				)
			);
		}
	}

	/**
	 * Whether the user may order the type.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	private function can_order( $type ) {
		$object = get_post_type_object( $type );
		return $object && $this->is_ordered( $type ) && current_user_can( $object->cap->edit_others_posts );
	}

	/**
	 * Dragging in the list of posts.
	 *
	 * @param string $hook Admin page.
	 */
	public function enqueue_assets( $hook ) {
		$type = isset( $GLOBALS['typenow'] ) ? $GLOBALS['typenow'] : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'edit.php' !== $hook || ! $this->can_order( $type ) || ! empty( $_GET['orderby'] ) || ! empty( $_GET['s'] ) || ( isset( $_GET['post_status'] ) && 'trash' === $_GET['post_status'] ) ) {
			return;
		}

		wp_enqueue_script( 'palec-post-order', PALEC_URL . 'assets/js/post-order.js', array( 'jquery-ui-sortable' ), PALEC_VERSION, true );
		wp_localize_script(
			'palec-post-order',
			'palecPostOrder',
			array(
				'type'  => $type,
				'nonce' => wp_create_nonce( 'palec_post_order' ),
				'error' => __( 'Pořadí se nepodařilo uložit. Obnovte stránku a zkuste to znovu.', 'palec-b-complex' ),
			)
		);
		wp_add_inline_style( 'list-tables', '#the-list.palec-sortable tr{cursor:move}#the-list .palec-placeholder{height:50px;background:#f0f6fc;outline:2px dashed #72aee6;outline-offset:-2px}' );
	}

	/**
	 * Save the order of the visible rows. They swap places only among themselves,
	 * so it also works on further pages and in a filtered list.
	 */
	public function save_order() {
		global $wpdb;

		check_ajax_referer( 'palec_post_order' );
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		if ( ! $this->can_order( $type ) ) {
			wp_send_json_error( null, 403 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the whole order is needed, thousands of WP_Post objects are not.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'trash', 'auto-draft' ) ORDER BY menu_order ASC, post_date DESC, ID DESC",
				$type
			)
		);
		$old   = array_map( 'intval', wp_list_pluck( $rows, 'menu_order', 'ID' ) );
		$order = array_keys( $old );
		$moved = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$moved = array_values( array_unique( array_intersect( $moved, $order ) ) );

		$next = 0;
		foreach ( $order as $position => $id ) {
			if ( in_array( $id, $moved, true ) ) {
				$order[ $position ] = $moved[ $next++ ];
			}
		}

		foreach ( $order as $position => $id ) {
			if ( $old[ $id ] !== $position + 1 ) {
				$wpdb->update( $wpdb->posts, array( 'menu_order' => $position + 1 ), array( 'ID' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_post_cache( $id );
			}
		}

		/**
		 * The manual order of a post type has changed.
		 *
		 * @param string $type Post type.
		 */
		do_action( 'palec_post_order_saved', $type );
		wp_send_json_success();
	}
}
