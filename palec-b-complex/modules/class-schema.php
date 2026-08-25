<?php
/**
 * Lightweight Schema.org JSON-LD (sitewide + per-page). Skips if Rank Math / Yoast active.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema module.
 */
class Palec_Schema {

	const META_TYPE = '_palec_schema_type';
	const META_FAQ  = '_palec_schema_faq';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'print_json_ld' ), 5 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
	}

	/**
	 * Whether a major SEO plugin already handles schema.
	 *
	 * @return bool
	 */
	private function seo_plugin_active() {
		return defined( 'RANK_MATH_VERSION' )
			|| defined( 'WPSEO_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| class_exists( 'The_SEO_Framework\Load', false );
	}

	/**
	 * Whether we should output schema.
	 *
	 * @return bool
	 */
	private function should_output() {
		if ( is_admin() ) {
			return false;
		}
		if ( $this->seo_plugin_active() && ! Palec_Settings::get( 'schema_force_with_seo', 0 ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Print JSON-LD graphs.
	 */
	public function print_json_ld() {
		if ( ! $this->should_output() ) {
			return;
		}

		$graph = array();

		$org = $this->organization_node();
		if ( $org ) {
			$graph[] = $org;
		}

		$website = $this->website_node();
		if ( $website ) {
			$graph[] = $website;
		}

		$page = $this->page_node();
		if ( $page ) {
			$graph[] = $page;
		}

		if ( empty( $graph ) ) {
			return;
		}

		$data = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		echo '<script type="application/ld+json">' .
			wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) .
			'</script>' . "\n";
	}

	/**
	 * Organization / LocalBusiness node.
	 *
	 * @return array|null
	 */
	private function organization_node() {
		$name = trim( (string) Palec_Settings::get( 'schema_org_name', '' ) );
		if ( '' === $name ) {
			$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( '' === $name ) {
			return null;
		}

		$type = Palec_Settings::get( 'schema_org_type', 'Organization' );
		$type = in_array( $type, array( 'Organization', 'LocalBusiness' ), true ) ? $type : 'Organization';

		$node = array(
			'@type' => $type,
			'@id'   => home_url( '/#organization' ),
			'name'  => $name,
			'url'   => home_url( '/' ),
		);

		$logo = trim( (string) Palec_Settings::get( 'schema_org_logo', '' ) );
		if ( $logo ) {
			$node['logo'] = esc_url_raw( $logo );
		}

		return $node;
	}

	/**
	 * WebSite node (+ optional SearchAction).
	 *
	 * @return array|null
	 */
	private function website_node() {
		$node = array(
			'@type'     => 'WebSite',
			'@id'       => home_url( '/#website' ),
			'url'       => home_url( '/' ),
			'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'publisher' => array( '@id' => home_url( '/#organization' ) ),
		);

		if ( Palec_Settings::get( 'schema_website_search', 1 ) ) {
			$node['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			);
		}

		return $node;
	}

	/**
	 * Singular page/article/FAQ node.
	 *
	 * @return array|null
	 */
	private function page_node() {
		if ( ! is_singular() ) {
			return null;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return null;
		}

		$type = get_post_meta( $post_id, self::META_TYPE, true );
		if ( ! $type ) {
			$type = is_singular( 'post' ) ? 'Article' : 'WebPage';
		}
		if ( 'none' === $type ) {
			return null;
		}

		$allowed = array( 'WebPage', 'Article', 'FAQPage', 'Service' );
		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'WebPage';
		}

		$node = array(
			'@type'       => $type,
			'@id'         => get_permalink( $post_id ) . '#' . strtolower( $type ),
			'url'         => get_permalink( $post_id ),
			'name'        => get_the_title( $post_id ),
			'isPartOf'    => array( '@id' => home_url( '/#website' ) ),
			'inLanguage'  => get_bloginfo( 'language' ),
		);

		$excerpt = get_the_excerpt( $post_id );
		if ( $excerpt ) {
			$node['description'] = wp_strip_all_tags( $excerpt );
		}

		if ( 'Article' === $type ) {
			$node['headline']      = get_the_title( $post_id );
			$node['datePublished'] = get_the_date( DATE_W3C, $post_id );
			$node['dateModified']  = get_the_modified_date( DATE_W3C, $post_id );
			$node['author']        = array(
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $post_id ) ),
			);
			$thumb = get_the_post_thumbnail_url( $post_id, 'full' );
			if ( $thumb ) {
				$node['image'] = $thumb;
			}
		}

		if ( 'FAQPage' === $type ) {
			$faqs = $this->parse_faq_meta( get_post_meta( $post_id, self::META_FAQ, true ) );
			if ( ! empty( $faqs ) ) {
				$entities = array();
				foreach ( $faqs as $faq ) {
					$entities[] = array(
						'@type'          => 'Question',
						'name'           => $faq['q'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => $faq['a'],
						),
					);
				}
				$node['mainEntity'] = $entities;
			}
		}

		return $node;
	}

	/**
	 * Parse FAQ lines "Question | Answer".
	 *
	 * @param string $raw Raw meta.
	 * @return array<int,array{q:string,a:string}>
	 */
	private function parse_faq_meta( $raw ) {
		$out   = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $q, $a ) = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' !== $q && '' !== $a ) {
				$out[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		return $out;
	}

	/**
	 * Metabox on public post types.
	 */
	public function add_meta_box() {
		if ( $this->seo_plugin_active() && ! Palec_Settings::get( 'schema_force_with_seo', 0 ) ) {
			return;
		}

		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			add_meta_box(
				'palec_schema',
				__( 'B-Complex Schema.org', 'palec-b-complex' ),
				array( $this, 'render_meta_box' ),
				$type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Metabox UI.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'palec_schema_save', 'palec_schema_nonce' );
		$type = get_post_meta( $post->ID, self::META_TYPE, true );
		$faq  = get_post_meta( $post->ID, self::META_FAQ, true );
		if ( ! $type ) {
			$type = ( 'post' === $post->post_type ) ? 'Article' : 'WebPage';
		}
		?>
		<p>
			<label for="palec_schema_type"><strong><?php esc_html_e( 'Typ schématu', 'palec-b-complex' ); ?></strong></label><br />
			<select name="palec_schema_type" id="palec_schema_type" style="width:100%">
				<option value="none" <?php selected( $type, 'none' ); ?>><?php esc_html_e( 'Žádné (vypnout pro tuto stránku)', 'palec-b-complex' ); ?></option>
				<option value="WebPage" <?php selected( $type, 'WebPage' ); ?>>WebPage</option>
				<option value="Article" <?php selected( $type, 'Article' ); ?>>Article</option>
				<option value="FAQPage" <?php selected( $type, 'FAQPage' ); ?>>FAQPage</option>
				<option value="Service" <?php selected( $type, 'Service' ); ?>>Service</option>
			</select>
		</p>
		<p>
			<label for="palec_schema_faq"><strong><?php esc_html_e( 'FAQ (pro FAQPage)', 'palec-b-complex' ); ?></strong></label><br />
			<textarea name="palec_schema_faq" id="palec_schema_faq" rows="6" style="width:100%" placeholder="<?php esc_attr_e( 'Otázka | Odpověď', 'palec-b-complex' ); ?>"><?php echo esc_textarea( $faq ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'Jeden pár na řádek: Otázka | Odpověď. Použije se jen při typu FAQPage.', 'palec-b-complex' ); ?></p>
		<?php
	}

	/**
	 * Save metabox.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['palec_schema_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['palec_schema_nonce'] ) ), 'palec_schema_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$type = isset( $_POST['palec_schema_type'] ) ? sanitize_key( wp_unslash( $_POST['palec_schema_type'] ) ) : 'WebPage';
		$allowed = array( 'none', 'WebPage', 'Article', 'FAQPage', 'Service' );
		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'WebPage';
		}
		update_post_meta( $post_id, self::META_TYPE, $type );

		$faq = isset( $_POST['palec_schema_faq'] ) ? sanitize_textarea_field( wp_unslash( $_POST['palec_schema_faq'] ) ) : '';
		update_post_meta( $post_id, self::META_FAQ, $faq );
	}
}
