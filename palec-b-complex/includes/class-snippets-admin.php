<?php
/**
 * Snippet editor (Settings → Vlastní kódy) and the import from WPCode Lite.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snippets admin UI.
 */
class Palec_Snippets_Admin {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_post' ) );
		add_action( 'admin_notices', array( $this, 'error_notice' ) );
		add_action( 'admin_head', array( $this, 'hide_menu_item' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Whether the current user may write code. On multisite only the network
	 * administrator, because PHP reaches all sites of the network.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return Palec_Settings::current_user_can_manage() && ( ! is_multisite() || is_super_admin() );
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Palec_Snippets::PAGE_SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Menu item.
	 */
	public function register_menu() {
		if ( ! self::can_manage() ) {
			return;
		}
		add_options_page(
			__( 'Vlastní kódy', 'palec-b-complex' ),
			__( 'Vlastní kódy', 'palec-b-complex' ),
			'manage_options',
			Palec_Snippets::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The page is reached through a tab of the B-Complex settings, not from the menu.
	 * Removed only here: earlier, WordPress would refuse access to the page.
	 */
	public function hide_menu_item() {
		remove_submenu_page( 'options-general.php', Palec_Snippets::PAGE_SLUG );
	}

	/**
	 * Highlight B-Complex in the menu while editing snippets.
	 *
	 * @param string|null $file Submenu file.
	 * @return string|null
	 */
	public function highlight_menu( $file ) {
		return isset( $GLOBALS['plugin_page'] ) && Palec_Snippets::PAGE_SLUG === $GLOBALS['plugin_page'] ? 'palec-b-complex' : $file;
	}

	/**
	 * Code editor with highlighting.
	 *
	 * @param string $hook Admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_' . Palec_Snippets::PAGE_SLUG !== $hook || ! isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		// Loads all needed modes; linting is off, PHP is checked on save.
		$editor = wp_enqueue_code_editor(
			array(
				'type'       => 'application/x-httpd-php',
				'codemirror' => array(
					'lint'    => false,
					'gutters' => array(),
				),
			)
		);
		if ( false === $editor ) {
			return; // Highlighting is off in the user profile.
		}

		wp_add_inline_script(
			'code-editor',
			'jQuery(function(){
				var modes={html:"htmlmixed",css:"css",js:"javascript",php:"text/x-php"};
				var place=document.getElementById("palec_place");
				var cm=wp.codeEditor.initialize("palec_code",' . wp_json_encode( $editor ) . ').codemirror;
				function sync(){cm.setOption("mode",modes[place.value.split("_")[0]]);}
				place.addEventListener("change",sync);sync();
			});'
		);
	}

	/**
	 * Tell master accounts about failing snippets.
	 */
	public function error_notice() {
		if ( ! self::can_manage() ) {
			return;
		}

		foreach ( Palec_Snippets::all() as $id => $item ) {
			if ( '' === $item['error'] ) {
				continue;
			}
			$text = $item['active']
				/* translators: 1: snippet name, 2: error */
				? __( 'Vlastní kód „%1$s“ hlásí chybu, zůstává ale zapnutý: %2$s', 'palec-b-complex' )
				/* translators: 1: snippet name, 2: error */
				: __( 'Vlastní kód „%1$s“ je kvůli chybě vypnutý: %2$s', 'palec-b-complex' );
			printf(
				'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
				esc_html( sprintf( $text, $item['name'], $item['error'] ) ),
				esc_url( $this->url( array( 'edit' => $id ) ) ),
				esc_html__( 'Opravit', 'palec-b-complex' )
			);
		}
	}

	/* -------------------------------------------------------------------------
	 * Saving
	 * ---------------------------------------------------------------------- */

	/**
	 * Handle the forms. They post to the editor page itself, where snippets do not
	 * run, so even a snippet that breaks the whole administration can be switched off.
	 */
	public function handle_post() {
		if ( ! isset( $_POST['palec_snippet_action'], $_GET['page'] ) || Palec_Snippets::PAGE_SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'palec_snippets' );

		$action = sanitize_key( wp_unslash( $_POST['palec_snippet_action'] ) );
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$items  = Palec_Snippets::all();
		$args   = array( 'hotovo' => $action );

		if ( 'save' === $action ) {
			$args['edit'] = $this->save_from_form( isset( $items[ $id ] ) ? $id : 0, $items );
		} elseif ( 'toggle' === $action && isset( $items[ $id ] ) ) {
			Palec_Snippets::save( $id, $this->with_state( $items[ $id ], ! $items[ $id ]['active'] ) );
		} elseif ( 'delete' === $action && isset( $items[ $id ] ) ) {
			Palec_Snippets::delete( $id );
		} elseif ( 'import' === $action ) {
			$args['pocet'] = $this->import_wpcode();
		}

		wp_safe_redirect( $this->url( $args ) );
		exit;
	}

	/**
	 * Save the edit form.
	 *
	 * @param int   $id    Existing ID or 0.
	 * @param array $items All snippets.
	 * @return int Snippet ID.
	 */
	private function save_from_form( $id, array $items ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		$item          = $id ? $items[ $id ] : Palec_Snippets::blank();
		$place         = isset( $_POST['place'] ) ? sanitize_key( wp_unslash( $_POST['place'] ) ) : '';
		$name          = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$item['name']  = '' !== $name ? $name : __( 'Bez názvu', 'palec-b-complex' );
		$item['place'] = isset( Palec_Snippets::places()[ $place ] ) ? $place : 'html_head';
		$item['note']  = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		// The code must stay exactly as written.
		$item['code'] = isset( $_POST['code'] ) ? self::normalize_code( (string) wp_unslash( $_POST['code'] ), $item['place'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$active       = ! empty( $_POST['active'] );
		// phpcs:enable

		return Palec_Snippets::save( $id, $this->with_state( $item, $active ) );
	}

	/**
	 * Switch a snippet on or off. PHP with a syntax error is kept, but stays off.
	 *
	 * @param array $item   Snippet.
	 * @param bool  $active Wanted state.
	 * @return array
	 */
	private function with_state( array $item, $active ) {
		$item['error']     = '';
		$item['active']    = $active ? 1 : 0;
		$item['activated'] = $active ? time() : 0;

		if ( $active && 0 === strpos( $item['place'], 'php_' ) ) {
			$error = self::php_syntax_error( $item['code'] );
			if ( '' !== $error ) {
				$item['active'] = 0;
				$item['error']  = $error;
			}
		}
		return $item;
	}

	/**
	 * Check PHP syntax without running the code.
	 *
	 * @param string $code Code without the opening tag.
	 * @return string Error or empty string.
	 */
	private static function php_syntax_error( $code ) {
		if ( ! function_exists( 'token_get_all' ) ) {
			return '';
		}
		try {
			token_get_all( '<?php ' . $code, TOKEN_PARSE );
		} catch ( Throwable $e ) {
			/* translators: 1: error, 2: line number */
			return sprintf( __( '%1$s (řádek %2$d)', 'palec-b-complex' ), $e->getMessage(), $e->getLine() );
		}
		return '';
	}

	/**
	 * Remove the wrapping tags people paste along with the code.
	 *
	 * @param string $code  Code.
	 * @param string $place Place.
	 * @return string
	 */
	private static function normalize_code( $code, $place ) {
		$code = str_replace( array( "\r\n", "\r" ), "\n", $code );
		$type = strtok( $place, '_' );

		if ( 'php' === $type ) {
			$code = preg_replace( '/^\s*<\?php\b[ \t]*\n?/i', '', $code );
		} elseif ( 'js' === $type && preg_match( '#^\s*<script>(.*)</script>\s*$#is', $code, $m ) ) {
			$code = trim( $m[1], "\n" );
		} elseif ( 'css' === $type && preg_match( '#^\s*<style>(.*)</style>\s*$#is', $code, $m ) ) {
			$code = trim( $m[1], "\n" );
		}
		return $code;
	}

	/* -------------------------------------------------------------------------
	 * Import from WPCode Lite
	 * ---------------------------------------------------------------------- */

	/**
	 * WPCode snippets that were not imported yet.
	 *
	 * @return array{posts:WP_Post[],global:array<string,string>}
	 */
	private function find_wpcode() {
		global $wpdb;

		$items = Palec_Snippets::all();
		$done  = array_map( 'intval', array_column( $items, 'wpcode_id' ) );
		$found = array(
			'posts'  => array(),
			'global' => array(),
		);

		// Direct query: the post type is not registered when WPCode is inactive.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wpcode' AND post_status IN ('publish','draft') ORDER BY ID" );
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post && ! in_array( (int) $id, $done, true ) ) {
				$found['posts'][] = $post;
			}
		}

		$existing = array_column( $items, 'code' );
		foreach ( array(
			'ihaf_insert_header' => 'html_head',
			'ihaf_insert_body'   => 'html_body',
			'ihaf_insert_footer' => 'html_footer',
		) as $option => $place ) {
			// WPCode stores these fields slashed.
			$code = self::normalize_code( (string) wp_unslash( get_option( $option, '' ) ), $place );
			if ( '' !== trim( $code ) && ! in_array( $code, $existing, true ) ) {
				$found['global'][ $place ] = $code;
			}
		}

		return $found;
	}

	/**
	 * Copy snippets from WPCode. All arrive switched off, so nothing runs twice.
	 *
	 * @return int Number of imported snippets.
	 */
	private function import_wpcode() {
		$found = $this->find_wpcode();
		$count = 0;

		foreach ( array( 'wpcode_type', 'wpcode_location' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, 'wpcode', array( 'public' => false ) );
			}
		}

		foreach ( $found['posts'] as $post ) {
			Palec_Snippets::save( 0, $this->convert_wpcode( $post ) );
			++$count;
		}

		foreach ( $found['global'] as $place => $code ) {
			Palec_Snippets::save(
				0,
				array(
					'name'  => 'WPCode: Header & Footer',
					'place' => $place,
					'code'  => $code,
					'note'  => __( 'Převzato z WPCode, tam zapnuto.', 'palec-b-complex' ),
				)
			);
			++$count;
		}

		return $count;
	}

	/**
	 * Convert one WPCode snippet.
	 *
	 * @param WP_Post $post Snippet post.
	 * @return array
	 */
	private function convert_wpcode( WP_Post $post ) {
		$type     = $this->first_term( $post->ID, 'wpcode_type' );
		$location = $this->first_term( $post->ID, 'wpcode_location' );
		$auto     = (int) get_post_meta( $post->ID, '_wpcode_auto_insert', true );
		$code     = $post->post_content;
		$note     = array(
			'publish' === $post->post_status
				? __( 'Převzato z WPCode, tam zapnuto.', 'palec-b-complex' )
				: __( 'Převzato z WPCode, tam vypnuto.', 'palec-b-complex' ),
		);

		$spots  = array(
			'site_wide_header' => array( 'head', 'wp_head' ),
			'site_wide_body'   => array( 'body', 'wp_body_open' ),
			'site_wide_footer' => array( 'footer', 'wp_footer' ),
		);
		$places = array(
			'everywhere'    => 'php_all',
			'frontend_only' => 'php_front',
			'admin_only'    => 'php_admin',
		);
		$spot   = $auto && isset( $spots[ $location ] ) ? $spots[ $location ] : null;
		$known  = ! $auto || $spot;

		if ( 'php' === $type || 'universal' === $type ) {
			if ( 'universal' === $type ) {
				$code = "?>\n" . $code . "\n<?php"; // HTML mixed with PHP.
			}
			if ( $spot ) {
				$code  = "add_action( '" . $spot[1] . "', function () {\n" . $code . "\n} );";
				$place = 'php_front';
			} elseif ( $auto && isset( $places[ $location ] ) ) {
				$place = $places[ $location ];
				$known = true;
			} else {
				$place = 'php_shortcode';
			}
		} elseif ( 'css' === $type ) {
			$place = 'css_head';
			$known = (bool) $spot;
		} elseif ( 'js' === $type ) {
			$place = $spot && 'footer' !== $spot[0] ? 'js_head' : 'js_footer';
			$known = (bool) $spot;
		} else {
			$place = $spot ? 'html_' . $spot[0] : 'html_shortcode';
			$known = $known && in_array( $type, array( 'html', 'text' ), true );
		}

		if ( ! $known ) {
			/* translators: 1: type, 2: location */
			$note[] = sprintf( __( 'POZOR: původní umístění „%2$s“ (typ %1$s) nemá přesnou náhradu, zkontrolujte, kde se má kód vložit.', 'palec-b-complex' ), $type, $location );
		}
		if ( get_post_meta( $post->ID, '_wpcode_conditional_logic_enabled', true )
			|| array_filter( (array) get_post_meta( $post->ID, '_wpcode_schedule', true ) )
			|| ! in_array( get_post_meta( $post->ID, '_wpcode_device_type', true ), array( '', 'any' ), true ) ) {
			$note[] = __( 'POZOR: kód měl ve WPCode podmínky zobrazení, které se nepřevádějí. Teď by se spouštěl všude.', 'palec-b-complex' );
		}

		return array(
			'name'      => '' !== $post->post_title ? $post->post_title : __( 'Bez názvu', 'palec-b-complex' ),
			'place'     => $place,
			'code'      => self::normalize_code( $code, $place ),
			'note'      => implode( "\n", $note ),
			'wpcode_id' => $post->ID,
		);
	}

	/**
	 * Slug of the first term.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private function first_term( $post_id, $taxonomy ) {
		$terms = wp_get_post_terms( $post_id, $taxonomy );
		return is_array( $terms ) && $terms ? $terms[0]->slug : '';
	}

	/* -------------------------------------------------------------------------
	 * Pages
	 * ---------------------------------------------------------------------- */

	/**
	 * Render the list or the edit form.
	 */
	public function render_page() {
		if ( ! self::can_manage() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$done  = isset( $_GET['hotovo'] ) ? sanitize_key( wp_unslash( $_GET['hotovo'] ) ) : '';
		$count = isset( $_GET['pocet'] ) ? absint( $_GET['pocet'] ) : 0;
		$edit  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : null;
		// phpcs:enable

		$messages = array(
			'save'   => __( 'Uloženo.', 'palec-b-complex' ),
			'toggle' => __( 'Stav kódu změněn.', 'palec-b-complex' ),
			'delete' => __( 'Kód smazán.', 'palec-b-complex' ),
			/* translators: %d: number of snippets */
			'import' => sprintf( __( 'Převzato kódů: %d. Jsou vypnuté. Zkontrolujte je, vypněte je ve WPCode a teprve potom je zapněte tady.', 'palec-b-complex' ), $count ),
		);

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Palec.net B-Complex', 'palec-b-complex' ) . '</h1><hr class="wp-header-end">';
		Palec_Admin::render_nav( 'snippets' );
		if ( null === $edit ) {
			printf(
				'<h2 class="wp-heading-inline">%s</h2> <a href="%s" class="page-title-action">%s</a>',
				esc_html__( 'Vlastní kódy', 'palec-b-complex' ),
				esc_url( $this->url( array( 'edit' => 0 ) ) ),
				esc_html__( 'Přidat kód', 'palec-b-complex' )
			);
		} else {
			printf( '<h2>%s</h2>', $edit ? esc_html__( 'Upravit kód', 'palec-b-complex' ) : esc_html__( 'Nový kód', 'palec-b-complex' ) );
		}
		if ( isset( $messages[ $done ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $done ] ) );
		}

		if ( null === $edit ) {
			$this->render_list();
		} else {
			$this->render_form( $edit );
		}
		echo '</div>';
	}

	/**
	 * Small form with one button.
	 *
	 * @param string $action  Action.
	 * @param int    $id      Snippet ID.
	 * @param string $label   Button label.
	 * @param string $class   Button class.
	 * @param string $confirm Question asked first.
	 */
	private function button_form( $action, $id, $label, $class = 'button button-small', $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( $this->url() ); ?>" style="display:inline"
			<?php if ( '' !== $confirm ) : ?>
				onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( $confirm ) ); ?>)"
			<?php endif; ?>
		>
			<?php wp_nonce_field( 'palec_snippets', '_wpnonce', false ); ?>
			<input type="hidden" name="palec_snippet_action" value="<?php echo esc_attr( $action ); ?>" />
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>" />
			<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * List of snippets.
	 */
	private function render_list() {
		$items  = Palec_Snippets::all();
		$places = Palec_Snippets::places();
		$wpcode = $this->find_wpcode();
		$old    = count( $wpcode['posts'] ) + count( $wpcode['global'] );
		?>
		<p style="max-width:860px">
			<?php esc_html_e( 'Měřicí kódy, úpravy vzhledu a drobné funkce v PHP. Kódy tady nahrazují plugin WPCode Lite. PHP se před zapnutím zkontroluje; když kód do hodiny od zapnutí (nebo přihlášenému administrátorovi) shodí stránku, sám se vypne. Na této stránce se vlastní kódy nespouštějí, takže se sem dostanete vždy. Nouzové vypnutí všech ve wp-config.php:', 'palec-b-complex' ); ?>
			<code>define( 'PALEC_DISABLE_SNIPPETS', true );</code>
		</p>

		<?php if ( $old ) : ?>
			<div class="notice notice-info inline"><p>
				<?php
				/* translators: %d: number of snippets */
				echo esc_html( sprintf( __( 'Na webu jsou kódy z WPCode, které tu ještě nejsou: %d.', 'palec-b-complex' ), $old ) );
				echo ' ';
				$this->button_form( 'import', 0, __( 'Převzít je sem (vypnuté)', 'palec-b-complex' ), 'button' );
				?>
			</p></div>
		<?php endif; ?>

		<table class="wp-list-table widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Název', 'palec-b-complex' ); ?></th>
				<th><?php esc_html_e( 'Typ a umístění', 'palec-b-complex' ); ?></th>
				<th><?php esc_html_e( 'Stav', 'palec-b-complex' ); ?></th>
				<th><?php esc_html_e( 'Akce', 'palec-b-complex' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $items ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Zatím tu žádný kód není.', 'palec-b-complex' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $items as $id => $item ) : ?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( $this->url( array( 'edit' => $id ) ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a></strong>
						<?php if ( '' !== $item['note'] ) : ?>
							<br /><span class="description"><?php echo nl2br( esc_html( $item['note'] ) ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php echo esc_html( isset( $places[ $item['place'] ] ) ? $places[ $item['place'] ] : $item['place'] ); ?>
						<?php if ( '_shortcode' === substr( $item['place'], -10 ) ) : ?>
							<br /><code>[<?php echo esc_html( Palec_Snippets::SHORTCODE ); ?> id="<?php echo (int) $id; ?>"]</code>
						<?php endif; ?>
					</td>
					<td><?php echo $item['active'] ? '<strong>' . esc_html__( 'Zapnuto', 'palec-b-complex' ) . '</strong>' : esc_html__( 'Vypnuto', 'palec-b-complex' ); ?></td>
					<td>
						<?php
						$this->button_form( 'toggle', $id, $item['active'] ? __( 'Vypnout', 'palec-b-complex' ) : __( 'Zapnout', 'palec-b-complex' ) );
						/* translators: %s: snippet name */
						$this->button_form( 'delete', $id, __( 'Smazat', 'palec-b-complex' ), 'button button-small button-link-delete', sprintf( __( 'Opravdu smazat kód „%s“? Nejde to vrátit.', 'palec-b-complex' ), $item['name'] ) );
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Edit form.
	 *
	 * @param int $id Snippet ID, 0 for a new one.
	 */
	private function render_form( $id ) {
		$items = Palec_Snippets::all();
		if ( $id && ! isset( $items[ $id ] ) ) {
			echo '<p>' . esc_html__( 'Tento kód už neexistuje.', 'palec-b-complex' ) . '</p>';
			return;
		}
		$item = $id ? $items[ $id ] : Palec_Snippets::blank();
		?>
		<p><a href="<?php echo esc_url( $this->url() ); ?>">&larr; <?php esc_html_e( 'Zpět na seznam', 'palec-b-complex' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( $this->url() ); ?>">
			<?php wp_nonce_field( 'palec_snippets' ); ?>
			<input type="hidden" name="palec_snippet_action" value="save" />
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="palec_name"><?php esc_html_e( 'Název', 'palec-b-complex' ); ?></label></th>
					<td><input type="text" class="regular-text" id="palec_name" name="name" required value="<?php echo esc_attr( $item['name'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="palec_place"><?php esc_html_e( 'Typ a umístění', 'palec-b-complex' ); ?></label></th>
					<td>
						<select id="palec_place" name="place">
							<?php foreach ( Palec_Snippets::places() as $place => $label ) : ?>
								<option value="<?php echo esc_attr( $place ); ?>" <?php selected( $item['place'], $place ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $id && '_shortcode' === substr( $item['place'], -10 ) ) : ?>
							<code>[<?php echo esc_html( Palec_Snippets::SHORTCODE ); ?> id="<?php echo (int) $id; ?>"]</code>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="palec_code"><?php esc_html_e( 'Kód', 'palec-b-complex' ); ?></label></th>
					<td>
						<?php // The empty line keeps a leading line break of the code, which browsers drop. ?>
						<textarea id="palec_code" name="code" rows="20" class="large-text code" spellcheck="false">
<?php echo esc_textarea( $item['code'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'U PHP nepište úvodní značku <?php, u CSS a JavaScriptu nepište značky style a script.', 'palec-b-complex' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="palec_note"><?php esc_html_e( 'Poznámka', 'palec-b-complex' ); ?></label></th>
					<td><textarea id="palec_note" name="note" rows="2" class="large-text"><?php echo esc_textarea( $item['note'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Stav', 'palec-b-complex' ); ?></th>
					<td><label><input type="checkbox" name="active" value="1" <?php checked( ! empty( $item['active'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Uložit kód', 'palec-b-complex' ) ); ?>
		</form>
		<?php
	}
}
