<?php
/**
 * Admin settings page.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Palec_Admin {

	const PAGE_SLUG = 'palec-b-complex';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_export' ) );
		add_action( 'admin_init', array( $this, 'handle_import' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PALEC_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Settings page styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		$css = '
			.palec-admin-intro{max-width:860px;margin:0 0 1.5em;padding:12px 16px;background:#fff;border-left:4px solid #1e293b;box-shadow:0 1px 1px rgba(0,0,0,.04)}
			.palec-admin-intro p{margin:0 0 .6em;font-size:14px;line-height:1.55}
			.palec-admin-intro p:last-child{margin-bottom:0}
			.palec-section-lead{max-width:860px;color:#50575e;margin:-4px 0 1em;line-height:1.5}
			.palec-module-desc{max-width:640px;margin:.45em 0 0;color:#50575e;line-height:1.5}
			.palec-field-desc{max-width:640px;margin:.5em 0 0;color:#50575e;line-height:1.55}
			.palec-tools{max-width:860px;padding:16px;background:#f6f7f7;border:1px solid #dcdcde;margin:1em 0 2em}
			.palec-tools .button{margin:0 8px 8px 0}
			.palec-tools-block{margin:0 0 1.25em}
			.palec-tools-block:last-child{margin-bottom:0}
			.palec-search{margin:16px 0 4px}
			.palec-search [role=status]{margin-left:8px;color:#50575e}
			.palec-save{position:sticky;bottom:0;z-index:1;padding:12px 0;background:#f0f0f1;border-top:1px solid #dcdcde}
			.palec-panel{scroll-margin-top:3000px}
			.palec-js .palec-panel:not(.is-open),.palec-panel [hidden],.palec-save[hidden]{display:none!important}
		';
		wp_register_style( 'palec-admin', false, array(), PALEC_VERSION );
		wp_enqueue_style( 'palec-admin' );
		wp_add_inline_style( 'palec-admin', $css );
		wp_enqueue_script( 'palec-admin', PALEC_URL . 'assets/js/admin-tabs.js', array(), PALEC_VERSION, true );
	}

	/**
	 * Settings link on Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			return $links;
		}

		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Nastavení', 'palec-b-complex' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Register settings page under Settings.
	 */
	public function register_menu() {
		if ( ! Palec_Settings::current_user_can_manage() ) {
			return;
		}

		add_options_page(
			__( 'Palec.net B-Complex', 'palec-b-complex' ),
			__( 'B-Complex', 'palec-b-complex' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register option.
	 */
	public function register_settings() {
		register_setting(
			'palec_b_complex_group',
			Palec_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Palec_Settings', 'sanitize' ),
				'default'           => Palec_Settings::defaults(),
			)
		);
	}

	/**
	 * Download settings JSON.
	 */
	public function handle_export() {
		if ( ! isset( $_GET['palec_export'] ) || '1' !== $_GET['palec_export'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}

		check_admin_referer( 'palec_export_settings' );

		$payload  = wp_json_encode( Palec_Settings::export_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$filename = 'palec-b-complex-settings-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Import settings JSON upload.
	 */
	public function handle_import() {
		if ( ! isset( $_POST['palec_import_settings'] ) ) {
			return;
		}

		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die( esc_html__( 'Přístup odepřen.', 'palec-b-complex' ), 403 );
		}

		check_admin_referer( 'palec_import_settings' );

		if ( empty( $_FILES['palec_import_file']['tmp_name'] ) ) {
			$this->redirect_with_flag( 'palec_import_fail' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw    = file_get_contents( $_FILES['palec_import_file']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data   = json_decode( (string) $raw, true );
		$result = Palec_Settings::import_payload( $data );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_flag( 'palec_import_fail' );
		}

		$this->redirect_with_flag( 'palec_import_ok' );
	}

	/**
	 * Redirect back to settings with a query flag.
	 *
	 * @param string $flag Query flag.
	 */
	private function redirect_with_flag( $flag ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					$flag  => 1,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! Palec_Settings::current_user_can_manage() ) {
			wp_die(
				esc_html__( 'Nastavení B-Complex je dostupné jen pro chráněné (master) účty.', 'palec-b-complex' ),
				esc_html__( 'Přístup odepřen', 'palec-b-complex' ),
				array( 'response' => 403 )
			);
		}

		$settings = Palec_Settings::all();
		$this->render_notices();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Palec.net B-Complex', 'palec-b-complex' ); ?> <span class="description">v<?php echo esc_html( PALEC_VERSION ); ?></span></h1>

			<?php self::render_nav( 'security' ); ?>
			<p class="palec-search">
				<label for="palec-search"><?php esc_html_e( 'Hledat v nastavení:', 'palec-b-complex' ); ?></label>
				<input type="search" id="palec-search" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'např. SVG, 2FA, heslo', 'palec-b-complex' ); ?>" />
				<span id="palec-search-status" role="status"></span>
			</p>

			<?php // One form for all tabs: saving treats a missing field as switched off. ?>
			<form method="post" action="options.php" id="palec-form">
				<?php
				settings_fields( 'palec_b_complex_group' );
				foreach ( self::tab_modules() as $tab => $slugs ) {
					printf( '<div class="palec-panel" id="karta-%s">', esc_attr( $tab ) );
					$this->render_modules( $slugs, $settings );
					$this->{'render_tab_' . $tab}( $settings );
					echo '</div>';
				}
				?>
				<div class="palec-save"><?php submit_button( __( 'Uložit nastavení', 'palec-b-complex' ), 'primary', 'submit', false ); ?></div>
			</form>

			<div class="palec-panel" id="karta-tools">

			<h2><?php esc_html_e( 'Nástroje', 'palec-b-complex' ); ?></h2>
			<p class="palec-section-lead">
				<?php esc_html_e( 'Jednorázové akce — neukládají se jako nastavení, spustí se ihned po kliknutí.', 'palec-b-complex' ); ?>
			</p>

			<div class="palec-tools">
				<?php Palec_Mail_Verification::render_tool(); ?>
				<?php Palec_Updater::render_tool(); ?>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'Úklid databáze', 'palec-b-complex' ); ?></strong></p>
					<p class="description">
						<?php esc_html_e( 'Hned teď odstraní revize, spam, koš a prošlé transienty. Vhodné po migraci, před zálohou nebo když databáze nabobtnala. Vyžaduje zapnutý modul Úklid databáze.', 'palec-b-complex' ); ?>
					</p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_db_cleanup' ), 'palec_db_cleanup' ) ); ?>">
						<?php esc_html_e( 'Spustit úklid databáze teď', 'palec-b-complex' ); ?>
					</a>
				</div>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'SEO inventura teď', 'palec-b-complex' ); ?></strong></p>
					<p class="description"><?php esc_html_e( 'Porovná publikovaný obsah se sitemap. E-mail jen při nesouladu.', 'palec-b-complex' ); ?></p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_seo_inventory' ), 'palec_seo_inventory' ) ); ?>">
						<?php esc_html_e( 'Spustit SEO inventuru', 'palec-b-complex' ); ?>
					</a>
				</div>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'PageSpeed kontrola teď', 'palec-b-complex' ); ?></strong></p>
					<p class="description">
						<?php esc_html_e( 'Spustí PSI proti homepage (+ extra URL). E-mail jen při problémech nebo chybě API; jinak jen hláška v adminu.', 'palec-b-complex' ); ?>
					</p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_pagespeed_check' ), 'palec_pagespeed_check' ) ); ?>">
						<?php esc_html_e( 'Spustit PageSpeed teď', 'palec-b-complex' ); ?>
					</a>
				</div>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'Kontrola vzdáleného dozoru teď', 'palec-b-complex' ); ?></strong></p>
					<p class="description">
						<?php esc_html_e( 'Spustí stejnou Site Health / dozor kontrolu jako týdenní cron. E-mail odejde jen pokud najde problém; pokud je vše v pořádku, dostanete jen zelenou hlášku v administraci — žádný „all clear“ mail.', 'palec-b-complex' ); ?>
					</p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_monitor_test' ), 'palec_monitor_test' ) ); ?>">
						<?php esc_html_e( 'Zkontrolovat dozor teď', 'palec-b-complex' ); ?>
					</a>
				</div>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'Test odchozího e-mailu', 'palec-b-complex' ); ?></strong></p>
					<p class="description">
						<?php esc_html_e( 'Odešle zkušební zprávu na „E-mail pro alerty“ (nebo admin_email). Když nedorazí, nefunguje 2FA ani bezpečnostní upozornění — na hostingu je potřeba SMTP nebo oprava mailové funkce. Při selhání wp_mail() uvidíte v administraci i trvalé varování.', 'palec-b-complex' ); ?>
					</p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_mail_test' ), 'palec_mail_test' ) ); ?>">
						<?php esc_html_e( 'Odeslat testovací e-mail', 'palec-b-complex' ); ?>
					</a>
				</div>

				<div class="palec-tools-block">
					<p><strong><?php esc_html_e( 'Export a import nastavení', 'palec-b-complex' ); ?></strong></p>
					<p class="description">
						<?php esc_html_e( 'Export stáhne JSON se všemi volbami B-Complex — ideální pro zkopírování stejné konfigurace na další klientský web. Import soubor přepíše aktuální nastavení na tomto webu (nedá se vrátit tlačítkem Zpět). Chráněná user ID v importu zkontrolujte: na novém webu mohou mít master účty jiná čísla.', 'palec-b-complex' ); ?>
					</p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&palec_export=1' ), 'palec_export_settings' ) ); ?>">
						<?php esc_html_e( 'Exportovat nastavení (JSON)', 'palec-b-complex' ); ?>
					</a>
					<form method="post" enctype="multipart/form-data" action="" style="margin-top:12px;">
						<?php wp_nonce_field( 'palec_import_settings' ); ?>
						<label for="palec_import_file"><?php esc_html_e( 'Soubor JSON k importu', 'palec-b-complex' ); ?></label><br />
						<input type="file" name="palec_import_file" id="palec_import_file" accept="application/json,.json" required />
						<?php submit_button( __( 'Importovat nastavení', 'palec-b-complex' ), 'secondary', 'palec_import_settings', false ); ?>
					</form>
				</div>
			</div>

			<h2><?php esc_html_e( 'Nápověda', 'palec-b-complex' ); ?></h2>
			<div class="palec-admin-intro">
				<p>
					<?php esc_html_e( 'Tento plugin sjednocuje bezpečnost, odlehčení a „blbuvzdornost“ napříč klientskými weby. Jednotlivé funkce zapnete nebo vypnete na kartách — vypínejte jen to, co konkrétnímu webu opravdu překáží (např. konflikt s jiným řešením).', 'palec-b-complex' ); ?>
				</p>
				<p>
					<?php esc_html_e( 'Po prvním spuštění doporučujeme: 1) uložit své user ID do „Chráněné user ID“, 2) na této kartě ověřit poštu kódem z e-mailu (tím se zapne 2FA), 3) klientům přiřadit roli „Klient“ místo plného Administrátora. Konstanty v wp-config.php (pokud je použijete) mají vždy přednost před touto stránkou.', 'palec-b-complex' ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Aktualizace z GitHubu:', 'palec-b-complex' ); ?></strong>
					<?php esc_html_e( 'nové verze uvidíte na stránce Pluginy i v InfiniteWP. Plugin musí zůstat v wp-content/plugins/ (ne mu-plugins).', 'palec-b-complex' ); ?>
					<a href="#palec-update"><?php esc_html_e( 'Stav a ruční kontrola', 'palec-b-complex' ); ?></a>
				</p>
			</div>

			<div class="palec-admin-intro">
				<p>
					<strong><?php esc_html_e( 'Tip k roli Klient:', 'palec-b-complex' ); ?></strong>
					<?php esc_html_e( 'Po zapnutí modulu Role „Klient“ najdete novou roli v Uživatelé → Přidat / Upravit. Přiřaďte ji běžným klientům místo Administrator. Master účet agentury nechte jako Administrátora a přidejte ho do Chráněných user ID.', 'palec-b-complex' ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Tip ke stagingu:', 'palec-b-complex' ); ?></strong>
					<?php esc_html_e( 'Na testovacím webu nastavte v wp-config.php řádek define( \'WP_ENVIRONMENT_TYPE\', \'staging\' ); — B-Complex pak zobrazí oranžový banner a zabrání indexaci ve vyhledávačích.', 'palec-b-complex' ); ?>
				</p>
			</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Tabs of the settings page.
	 *
	 * @return array<string,string>
	 */
	private static function tabs() {
		return array(
			'security'    => __( 'Zabezpečení', 'palec-b-complex' ),
			'admin'       => __( 'Administrace', 'palec-b-complex' ),
			'content'     => __( 'Obsah a média', 'palec-b-complex' ),
			'seo'         => __( 'SEO a měření', 'palec-b-complex' ),
			'performance' => __( 'Výkon a úklid', 'palec-b-complex' ),
			'monitor'     => __( 'Dozor a e-mail', 'palec-b-complex' ),
			'tools'       => __( 'Nástroje a nápověda', 'palec-b-complex' ),
		);
	}

	/**
	 * Which modules are switched on which tab.
	 *
	 * @return array<string,string[]>
	 */
	private static function tab_modules() {
		$map = array(
			'security'    => array( 'security', 'login_protection', 'login_url', 'passwords', 'user_guard', 'alerts', 'file_monitor', 'headers' ),
			'admin'       => array( 'agency', 'client_role', 'login_as_user', 'admin_notices', 'admin_css', 'avatar', 'acf', 'environment' ),
			'content'     => array( 'snippets', 'duplicate', 'post_order', 'media', 'typography', 'comments', 'content_tweaks' ),
			'seo'         => array( 'analytics', 'ai_crawlers', 'seo_inventory', 'schema' ),
			'performance' => array( 'performance', 'hardening', 'db_cleanup', 'pagespeed' ),
			'monitor'     => array( 'history', 'remote_monitor', 'smtp', 'mail_health' ),
		);

		// A module missing on the page would be switched off by the next save.
		$missing      = array_diff( array_keys( Palec_Settings::module_labels() ), array_merge( ...array_values( $map ) ) );
		$map['admin'] = array_merge( $map['admin'], array_values( $missing ) );

		return $map;
	}

	/**
	 * Tab bar shared by the settings, snippets and history pages.
	 *
	 * @param string $current Current tab.
	 */
	public static function render_nav( $current ) {
		$pages = array();
		if ( class_exists( 'Palec_Snippets_Admin' ) && Palec_Snippets_Admin::can_manage() ) {
			$pages['snippets'] = array( Palec_Snippets::PAGE_SLUG, __( 'Vlastní kódy', 'palec-b-complex' ) );
		}
		if ( class_exists( 'Palec_History' ) ) {
			$pages['history'] = array( Palec_History::PAGE_SLUG, __( 'Historie změn', 'palec-b-complex' ) );
		}
		$on_settings = ! isset( $pages[ $current ] );
		$base        = $on_settings ? '' : admin_url( 'options-general.php?page=' . self::PAGE_SLUG );

		echo '<nav class="nav-tab-wrapper" id="palec-tabs" aria-label="' . esc_attr__( 'Části nastavení B-Complex', 'palec-b-complex' ) . '">';
		foreach ( self::tabs() as $tab => $label ) {
			foreach ( 'tools' === $tab ? $pages : array() as $key => $page ) {
				printf(
					'<a class="nav-tab%s" href="%s">%s</a>',
					$key === $current ? ' nav-tab-active' : '',
					esc_url( admin_url( 'options-general.php?page=' . $page[0] ) ),
					esc_html( $page[1] )
				);
			}
			printf(
				'<a class="nav-tab%s" href="%s" data-tab="%s">%s</a>',
				$tab === $current ? ' nav-tab-active' : '',
				esc_url( $base . '#karta-' . $tab ),
				esc_attr( $tab ),
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	/**
	 * Module switches of one tab.
	 *
	 * @param string[] $slugs    Module slugs.
	 * @param array    $settings Settings.
	 */
	private function render_modules( array $slugs, array $settings ) {
		$labels = Palec_Settings::module_labels();
		$descs  = Palec_Settings::module_descriptions();
		?>
		<h2 class="title"><?php esc_html_e( 'Moduly', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $slugs as $slug ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $labels[ $slug ] ); ?></th>
					<td>
						<label>
							<input type="checkbox"
								name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[modules][<?php echo esc_attr( $slug ); ?>]"
								value="1"
								<?php checked( ! empty( $settings['modules'][ $slug ] ) ); ?>
							/>
							<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
						</label>
						<?php if ( ! empty( $descs[ $slug ] ) ) : ?>
							<p class="palec-module-desc"><?php echo esc_html( $descs[ $slug ] ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Settings of the "security" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_security( array $settings ) {
		require_once PALEC_PATH . 'modules/class-login-url.php'; // The module may be off.
		?>
		<h2 class="title"><?php esc_html_e( 'Přihlášení', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_login_slug"><?php esc_html_e( 'Adresa přihlášení', 'palec-b-complex' ); ?></label></th>
				<td>
					<code><?php echo esc_html( home_url( '/' ) ); ?></code>
					<input type="text" class="regular-text" id="palec_login_slug" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_slug]" value="<?php echo esc_attr( (string) $settings['login_slug'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'whl_page', 'muj-vstup' ) ); ?>" autocomplete="off" spellcheck="false" />
					<p><strong><?php echo esc_html( $this->login_url_status() ); ?></strong></p>
					<p class="palec-field-desc"><?php esc_html_e( 'Prázdné pole = přihlášení zůstane na wp-login.php. S vyplněnou adresou vrátí wp-login.php i wp-admin nepřihlášeným chybu 404, takže roboti nemají kam zkoušet hesla. Adresu si uložte do záložek, nikde na webu ji nenajdete. Když ji zapomenete, vypněte ji ve wp-config.php řádkem define( \'PALEC_DISABLE_LOGIN_URL\', true );', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'E-mailová 2FA pro administrátory', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[enable_2fa]" value="1" <?php checked( ! empty( $settings['enable_2fa'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Po zadání správného hesla musí uživatel s právem „Spravovat nastavení“ (typicky Administrátor) ještě vyplnit 6místný kód z e-mailu. I když útočník heslo zná, bez přístupu k schránce se nepřihlásí. Vyžaduje funkční odchozí poštu na hostingu (test najdete na kartě Nástroje a nápověda). Začne platit až po ověření, že e-mail z webu opravdu dorazí.', 'palec-b-complex' ); ?>
					</p>
					<p><strong><?php echo esc_html( Palec_Mail_Verification::status_text() ); ?></strong></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Přihlášení jen z ČR a SR', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_country_limit]" value="1" <?php checked( ! empty( $settings['login_country_limit'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Stránku wp-login.php uvidí jen návštěvníci z České republiky a Slovenska, ostatním se vrátí chyba 403. Týká se i obnovy hesla. Odhlášení, stránky chráněné heslem a přihlášení přes vlastní formulář (např. Můj účet ve WooCommerce) fungují odkudkoliv. Vypněte na webech, kde se přes wp-login.php přihlašují lidé ze zahraničí. Vyžaduje zapnutý modul Ochrana přihlášení. Nouzové vypnutí ve wp-config.php: define( \'PALEC_DISABLE_LOGIN_COUNTRY\', true );', 'palec-b-complex' ); ?>
					</p>
					<p><strong><?php echo esc_html( $this->login_country_status() ); ?></strong></p>
					<p class="palec-field-desc">
						<label for="palec_login_country_allowlist"><?php esc_html_e( 'Povolené IP adresy odjinud (jedna na řádek, lze i rozsah, např. 203.0.113.0/24):', 'palec-b-complex' ); ?></label>
					</p>
					<textarea class="large-text code" rows="3" style="max-width:640px" id="palec_login_country_allowlist"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_country_allowlist]"><?php echo esc_textarea( $settings['login_country_allowlist'] ); ?></textarea>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_login_max_attempts"><?php esc_html_e( 'Max. pokusů o přihlášení', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="1" class="small-text" id="palec_login_max_attempts"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_max_attempts]"
						value="<?php echo esc_attr( (string) $settings['login_max_attempts'] ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Kolikrát smí jedna IP adresa zadat špatné heslo (nebo captcha), než dojde k dočasnému zablokování. Nižší číslo = přísnější ochrana, ale při překlepech se běžný uživatel dřív „zamkne“. Doporučení pro produkci: 5.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_login_lockout_minutes"><?php esc_html_e( 'Doba lockoutu (minuty)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="1" class="small-text" id="palec_login_lockout_minutes"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_lockout_minutes]"
						value="<?php echo esc_attr( (string) $settings['login_lockout_minutes'] ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Jak dlouho po překročení limitu daná IP nemůže zkoušet další přihlášení. Delší lockout víc brzdí útok, ale při sdílené firemní IP může na chvíli zablokovat i kolegy. Doporučení: 15 minut.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_min_password_length"><?php esc_html_e( 'Min. délka hesla', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="8" class="small-text" id="palec_min_password_length"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[min_password_length]"
						value="<?php echo esc_attr( (string) $settings['min_password_length'] ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Platí při změně hesla u rolí Administrator, Editor a Klient (modul Silná hesla musí být zapnutý). Kromě délky se vyžadují velká i malá písmena, číslice a speciální znak. Neovlivní stávající hesla — pouze nově nastavovaná. Minimum v pluginu je 8; doporučení: 12+.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Účty a vzdálený přístup', 'palec-b-complex' ); ?></h2>
		<p class="palec-section-lead"><?php esc_html_e( 'Kdo je „nedotknutelný“ master, které pluginy nesmí klient vypnout a co smí přistupovat k webu zvenku.', 'palec-b-complex' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_protected_users"><?php esc_html_e( 'Chráněné user ID', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_protected_users"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[protected_users]"
						value="<?php echo esc_attr( $settings['protected_users'] ); ?>"
						placeholder="1, 12" />
					<p class="palec-field-desc">
						<?php
						printf(
							/* translators: %d: current user ID */
							esc_html__( 'Čísla uživatelských ID oddělená čárkou (např. 1, 12). Tyto účty ostatní administrátoři neuvidí v seznamu uživatelů a nemohou je upravit, smazat ani jim změnit heslo/roli. Zároveň po vyplnění tohoto pole uvidí stránku nastavení B-Complex jen tyto chráněné účty — klientský admin ji ztratí. Vaše aktuální ID: %d — pokud sem sebe nepřidáte a uložíte, můžete si zamknout přístup k tomuto nastavení.', 'palec-b-complex' ),
							(int) get_current_user_id()
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_locked_plugins"><?php esc_html_e( 'Zamčené pluginy', 'palec-b-complex' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="4" id="palec_locked_plugins"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[locked_plugins]"
						placeholder="advanced-custom-fields-pro/acf.php"><?php echo esc_textarea( $settings['locked_plugins'] ); ?></textarea>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Jeden plugin na řádek ve tvaru „složka/hlavní-soubor.php“ — stejný identifikátor, jaký WordPress ukazuje v seznamu pluginů (např. advanced-custom-fields-pro/acf.php). U těchto pluginů nechránění administrátoři neuvidí akci Deaktivovat. Nechrání před smazáním přes FTP; jde o pojistku proti nechtěnému kliknutí v administraci. Chráněné (master) účty Deaktivovat stále vidí.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Application Passwords (REST API)', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[allow_application_passwords]" value="1" <?php checked( ! empty( $settings['allow_application_passwords'] ) ); ?> />
						<?php esc_html_e( 'Povolit', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Ve výchozím stavu vypnuto. Zapněte jen když potřebujete automatizovanou synchronizaci (externí XML → příspěvky, kontakty…) přes REST API a aplikační heslo. XML-RPC a veřejný výpis uživatelů zůstávají vypnuté v Základní bezpečnosti. Vytvořte vyhrazený účet s minimálními právy (ne master admin) a heslo vygenerujte v Uživatelé → Profil. Vyžaduje HTTPS. Lze vynutit konstantou PALEC_ALLOW_APPLICATION_PASSWORDS v wp-config.php.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Zablokovat xmlrpc.php', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[block_xmlrpc]" value="1" <?php checked( ! empty( $settings['block_xmlrpc'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Na každý požadavek na xmlrpc.php odpoví chybou 403 a vypne příchozí pingbacky a trackbacky. Na webu propojeném přes Jetpack (i WooPayments) se neuplatní, protože ten soubor potřebuje. Vypněte, pokud web spravujete mobilní aplikací WordPress. Vyžaduje zapnutý modul Základní bezpečnost webu.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Settings of the "admin" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_admin( array $settings ) {
		?>
		<h2 class="title"><?php esc_html_e( 'Vzhled a hlášky', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_login_logo_url"><?php esc_html_e( 'URL loga na přihlášení', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="palec_login_logo_url"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_logo_url]"
						value="<?php echo esc_attr( $settings['login_logo_url'] ); ?>"
						placeholder="https://" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Absolutní URL obrázku (PNG/SVG/WebP), který nahradí výchozí logo WordPressu na stránce přihlášení. Prázdné pole = ponechá výchozí vzhled (styling B-Complex ale zůstane). Ideálně logo klienta nebo agentury — profesionálnější dojem a lehčí orientace, na kterém webu se právě přihlašujete.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_login_background"><?php esc_html_e( 'Barva pozadí přihlášení', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="small-text code" style="width:8em" id="palec_login_background" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[login_background]" value="<?php echo esc_attr( (string) $settings['login_background'] ); ?>" placeholder="#f0f2f5" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" />
					<p class="palec-field-desc"><?php esc_html_e( 'Kód barvy ve tvaru #1e293b. Prázdné = světle šedá.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_support_email"><?php esc_html_e( 'Kontakt na podporu', 'palec-b-complex' ); ?></label></th>
				<td>
					<p><label for="palec_support_email"><?php esc_html_e( 'E-mail', 'palec-b-complex' ); ?></label><br />
					<input type="email" class="regular-text" id="palec_support_email" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[support_email]" value="<?php echo esc_attr( (string) $settings['support_email'] ); ?>" placeholder="info@palec.net" />
					</p>
					<p><label for="palec_support_phone"><?php esc_html_e( 'Telefon', 'palec-b-complex' ); ?></label><br />
					<input type="tel" class="regular-text" id="palec_support_phone" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[support_phone]" value="<?php echo esc_attr( (string) $settings['support_phone'] ); ?>" />
					</p>
					<p><label for="palec_support_url"><?php esc_html_e( 'Web', 'palec-b-complex' ); ?></label><br />
					<input type="url" class="regular-text" id="palec_support_url" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[support_url]" value="<?php echo esc_attr( (string) $settings['support_url'] ); ?>" placeholder="https://palec.net" />
					</p>
					<p class="palec-field-desc"><?php esc_html_e( 'Ukáže se klientovi na nástěnce v bloku Podpora.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_admin_footer_text"><?php esc_html_e( 'Text v patičce administrace', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_admin_footer_text" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[admin_footer_text]" value="<?php echo esc_attr( (string) $settings['admin_footer_text'] ); ?>" />
					<p class="palec-field-desc"><?php esc_html_e( 'Nahradí větu „Děkujeme, že používáte WordPress“.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Skrýt logo WordPressu', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[hide_wp_logo]" value="1" <?php checked( ! empty( $settings['hide_wp_logo'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Odstraní ikonu WordPressu s nabídkou z horní lišty.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Skrýt admin hlášky ostatním', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[hide_admin_notices]" value="1" <?php checked( ! empty( $settings['hide_admin_notices'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Vypne nags a marketingové hlášky pluginů/šablon pro uživatele, kteří nejsou v „Chráněné user ID“. Master účty (vy) je dál vidí — ať víte o aktualizacích a chybách. Dokud chráněná ID nevyplníte, skryje se to jen ne-administrátorům (Editor, Klient…). Po vyplnění master ID už klientský Administrátor ty vyskakovací nabídky neuvidí. Modul „Skrýt admin hlášky…“ musí být zapnutý (výše na této kartě).', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_admin_css"><?php esc_html_e( 'CSS kód', 'palec-b-complex' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="8" id="palec_admin_css"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[admin_css]"
						placeholder="#wpadminbar { background: #1e293b; }"><?php echo esc_textarea( $settings['admin_css'] ); ?></textarea>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Čisté CSS (bez HTML tagů a bez JavaScriptu). Hodí se na skrytí konkrétních menu položek, barvu admin baru nebo drobné brandování. Modul „Vlastní CSS v administraci“ musí být zapnutý. HTML se při uložení odstraní.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Settings of the "content" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_content( array $settings ) {
		require_once PALEC_PATH . 'modules/class-post-order.php'; // The module may be off.
		?>
		<h2 class="title"><?php esc_html_e( 'Obrázky, komentáře a adresy', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Řadit přetažením', 'palec-b-complex' ); ?></th>
				<td>
					<?php foreach ( Palec_Post_Order::available_types() as $name => $label ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[order_post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, Palec_Post_Order::types(), true ) ); ?> /> <?php echo esc_html( $label ); ?></label><br />
					<?php endforeach; ?>
					<?php if ( Palec_Post_Order::has_conflict() ) : ?>
						<p><strong><?php esc_html_e( 'Řazení teď řídí jiný plugin. Až ho vypnete, převezme to B-Complex i s pořadím.', 'palec-b-complex' ); ?></strong></p>
					<?php endif; ?>
					<p class="palec-field-desc"><?php esc_html_e( 'U vybraných typů obsahu změníte pořadí v seznamu v administraci přetažením řádku a stejně se pak řadí na webu. Nové položky jsou nahoře. Neplatí tam, kde má výpis v šabloně nebo Elementoru nastavené vlastní řazení; v Elementoru zvolte „Menu Order“ a vzestupně.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Lightbox u obrázků', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[enable_lightbox]" value="1" <?php checked( ! empty( $settings['enable_lightbox'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Obrázky s odkazem na velkou verzi otevře přes celou obrazovku a jde listovat všemi obrázky na stránce (šipky, přejetí prstem). Nahrazuje Simple Lightbox. Galerie v Elementoru otevírá vlastní lightbox Elementoru; pokud ho v Nastavení webu → Lightbox vypnete, převezme je tenhle. Vypněte, když lightbox řeší téma nebo jiný plugin.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Globálně vypnout komentáře', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[disable_comments]" value="1" <?php checked( ! empty( $settings['disable_comments'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Zavře komentáře i trackbacky na celém webu, schová menu Komentáře a widget na nástěnce. Staré komentáře se přestanou zobrazovat, ale nesmažou se. Ve WooCommerce vypne i recenze produktů. Vhodné pro firemní / brochure weby bez diskuse. Pokud klient komentáře opravdu používá (blog s moderací), odškrtněte — nebo celý modul Komentáře vypněte.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Čisté názvy archivů', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[clean_archive_titles]" value="1" <?php checked( ! empty( $settings['clean_archive_titles'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Místo „Kategorie: Novinky“ zobrazí jen „Novinky“. Funguje u kategorií, štítků, autorů, dat a CPT archivů. Vyžaduje, aby šablona používala get_the_archive_title() (moderní témata ano).', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Povolit číselné slugy', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[allow_numeric_slugs]" value="1" <?php checked( ! empty( $settings['allow_numeric_slugs'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'WordPress jinak slug typu „2024“ přepisuje na „2024-2“, aby nekolidoval s archivy dat. Pokud potřebujete čistě číselné URL (např. výroční stránky), nechte zapnuto. Při konfliktu se stejným slugem u jiného příspěvku WP stále doplní příponu.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Settings of the "seo" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_seo( array $settings ) {
		?>
		<h2 class="title"><?php esc_html_e( 'Google Analytics', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_ga4_id"><?php esc_html_e( 'GA4 Measurement ID', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_ga4_id"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[ga4_id]"
						value="<?php echo esc_attr( $settings['ga4_id'] ); ?>"
						placeholder="G-XXXXXXXXXX" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'ID z Google Analytics 4 (začíná na G-). Prázdné = žádný tracking kód. Cookie lištu / CMP (Complianz, CookieYes) tím nenahrazujete — právní souhlas řešte dál samostatně; toto jen vloží gtag.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'GA4: měřit i administrátory', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[ga4_track_admins]" value="1" <?php checked( ! empty( $settings['ga4_track_admins'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Ve výchozím stavu se přihlášení uživatelé s právem manage_options do GA neposílají (nekazí statistiky při úpravách webu). Zapněte jen pokud to opravdu chcete.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'GA4: i mimo produkci', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[ga4_on_non_production]" value="1" <?php checked( ! empty( $settings['ga4_on_non_production'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Na staging/dev se GA4 ve výchozím stavu nenačítá (podle WP_ENVIRONMENT_TYPE). Zapněte jen pro ladění měření na testu.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Vyhledávače a AI', 'palec-b-complex' ); ?></h2>
		<p class="palec-section-lead"><?php esc_html_e( 'Počet zaindexovaných adres Google přes API spolehlivě nesděluje, proto se porovnává obsah webu se sitemapou.', 'palec-b-complex' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI crawlery', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="radio" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[ai_crawlers_mode]" value="allow" <?php checked( $settings['ai_crawlers_mode'], 'allow' ); ?> /> <?php esc_html_e( 'Povolit (výchozí — nepřidávat pravidla)', 'palec-b-complex' ); ?></label><br />
					<label><input type="radio" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[ai_crawlers_mode]" value="block" <?php checked( $settings['ai_crawlers_mode'], 'block' ); ?> /> <?php esc_html_e( 'Blokovat (GPTBot, ClaudeBot, Google-Extended, Bytespider…)', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Zapisuje se do virtuálního robots.txt WordPressu. Googlebot (běžné vyhledávání) se neblokuje. Google-Extended = trénování Gemini z obsahu webu.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'SEO inventura (obsah vs sitemap)', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[seo_inventory_enabled]" value="1" <?php checked( ! empty( $settings['seo_inventory_enabled'] ) ); ?> /> <?php esc_html_e( 'Týdenní kontrola zapnuta', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Mail jen při problému: sitemap nejde načíst, 0 URL při desítkách publikovaných položek, nebo sitemap má výrazně méně URL než publikovaný obsah (výchozí práh 35 %).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_seo_inv_min"><?php esc_html_e( 'Inventura: min. publikovaných pro alert', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="1" class="small-text" id="palec_seo_inv_min"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[seo_inventory_min_published]"
						value="<?php echo esc_attr( (string) $settings['seo_inventory_min_published'] ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_seo_inv_ratio"><?php esc_html_e( 'Inventura: min. poměr sitemap/obsah', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="0.1" max="0.95" step="0.05" class="small-text" id="palec_seo_inv_ratio"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[seo_inventory_min_ratio]"
						value="<?php echo esc_attr( (string) $settings['seo_inventory_min_ratio'] ); ?>" />
					<p class="palec-field-desc"><?php esc_html_e( 'Např. 0.35 = alert, když sitemap URL &lt; 35 % publikovaných položek. Sitemap často obsahuje i taxonomie, proto poměr není 100 %.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Schema.org', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_schema_org_name"><?php esc_html_e( 'Schema: název organizace', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_schema_org_name"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[schema_org_name]"
						value="<?php echo esc_attr( $settings['schema_org_name'] ); ?>"
						placeholder="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_schema_org_type"><?php esc_html_e( 'Schema: typ organizace', 'palec-b-complex' ); ?></label></th>
				<td>
					<select id="palec_schema_org_type" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[schema_org_type]">
						<option value="Organization" <?php selected( $settings['schema_org_type'], 'Organization' ); ?>>Organization</option>
						<option value="LocalBusiness" <?php selected( $settings['schema_org_type'], 'LocalBusiness' ); ?>>LocalBusiness</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_schema_org_logo"><?php esc_html_e( 'Schema: URL loga', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="url" class="regular-text" id="palec_schema_org_logo"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[schema_org_logo]"
						value="<?php echo esc_attr( $settings['schema_org_logo'] ); ?>" placeholder="https://" />
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Schema: SearchAction na webu', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[schema_website_search]" value="1" <?php checked( ! empty( $settings['schema_website_search'] ) ); ?> /> <?php esc_html_e( 'Zapnuto (WebSite potentialAction)', 'palec-b-complex' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Schema i vedle Rank Math / Yoast', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[schema_force_with_seo]" value="1" <?php checked( ! empty( $settings['schema_force_with_seo'] ) ); ?> /> <?php esc_html_e( 'Vynutit (nedoporučeno — riziko duplicitního JSON-LD)', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Na webech s Rank Math (u vás časté) nechte vypnuté — schema řeší SEO plugin. Metabox B-Complex Schema je u příspěvku/stránky (typ + FAQ).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Settings of the "performance" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_performance( array $settings ) {
		?>
		<h2 class="title"><?php esc_html_e( 'Databáze', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Automatický úklid DB (týdně)', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[db_cleanup_auto]" value="1" <?php checked( ! empty( $settings['db_cleanup_auto'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'Jednou týdně (přes WP-Cron) smaže revize příspěvků, spam komentáře, obsah v koši a expirované transienty. Zmenšuje databázi a zrychluje zálohy. Pozor: smazané revize nejdou snadno vrátit — pokud klient často „vrací starší verze textu“, nechte vypnuto a spouštějte úklid jen ručně po domluvě. Modul Úklid databáze musí být zapnutý výše.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'PageSpeed / Core Web Vitals', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Zapnout týdenní PageSpeed kontrolu', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_enabled]" value="1" <?php checked( ! empty( $settings['psi_enabled'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Modul PageSpeed musí být zapnutý výše. Kontrola běží jen na production (pokud níže nepovolíte jinak).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_psi_api_key"><?php esc_html_e( 'Google API klíč (PageSpeed Insights API)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_psi_api_key" autocomplete="off"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_api_key]"
						value="<?php echo esc_attr( $settings['psi_api_key'] ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'V Google Cloud Console vytvořte projekt → povolte „PageSpeed Insights API“ → vytvořte API klíč. Stejný klíč můžete sdílet napříč weby. Alternativa: define( \'PALEC_PSI_API_KEY\', \'...\' ); ve wp-config (má přednost).', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_psi_strategy"><?php esc_html_e( 'Strategie', 'palec-b-complex' ); ?></label></th>
				<td>
					<select id="palec_psi_strategy" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_strategy]">
						<option value="mobile" <?php selected( $settings['psi_strategy'], 'mobile' ); ?>><?php esc_html_e( 'Mobile (doporučeno)', 'palec-b-complex' ); ?></option>
						<option value="desktop" <?php selected( $settings['psi_strategy'], 'desktop' ); ?>><?php esc_html_e( 'Desktop', 'palec-b-complex' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_psi_min_performance"><?php esc_html_e( 'Min. Performance skóre (0–100)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="1" max="100" class="small-text" id="palec_psi_min_performance"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_min_performance]"
						value="<?php echo esc_attr( (string) $settings['psi_min_performance'] ); ?>" />
					<p class="palec-field-desc"><?php esc_html_e( 'Pod tímto Lighthouse skóre přijde alert. Sledujeme také LCP/CLS, color-contrast a image audity (optimized/modern/responsive/offscreen).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_psi_extra_urls"><?php esc_html_e( 'Další URL ke kontrole', 'palec-b-complex' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="3" id="palec_psi_extra_urls"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_extra_urls]"
						placeholder="https://example.cz/kontakt/"><?php echo esc_textarea( $settings['psi_extra_urls'] ); ?></textarea>
					<p class="palec-field-desc"><?php esc_html_e( 'Homepage se kontroluje vždy. Sem případně klíčové šablony (1 URL na řádek). Pozor na kvóty API — u desítek webů stačí homepage.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'PageSpeed i mimo produkci', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[psi_on_non_production]" value="1" <?php checked( ! empty( $settings['psi_on_non_production'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Settings of the "monitor" tab.
	 *
	 * @param array $settings Settings.
	 */
	private function render_tab_monitor( array $settings ) {
		require_once PALEC_PATH . 'modules/class-smtp.php'; // The module may be off.
		$import = Palec_Settings::is_module_enabled( 'smtp' ) ? Palec_SMTP::find_import() : null;
		?>
		<h2 class="title"><?php esc_html_e( 'E-mail', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_alert_email"><?php esc_html_e( 'E-mail pro alerty', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="palec_alert_email"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[alert_email]"
						value="<?php echo esc_attr( $settings['alert_email'] ); ?>"
						placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Kam chodí bezpečnostní upozornění (nový admin, změna role, změna e-mailu účtu), hlášení o změně wp-config/.htaccess a testovací e-mail z Nástrojů. Pokud pole necháte prázdné, použije se adresa „E-mail pro administraci“ z Nastavení → Obecné. Doporučujeme schránku agentury, ne osobní e-mail klienta — ať alerty neuletí nepovšimnuté.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_mail_from_name"><?php esc_html_e( 'Jméno odesílatele (From name)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_mail_from_name"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[mail_from_name]"
						value="<?php echo esc_attr( $settings['mail_from_name'] ); ?>"
						placeholder="<?php echo esc_attr( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ); ?>" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Text, který příjemce vidí jako jméno odesílatele u mailů z webu (kontaktní formuláře, 2FA, WordPress notifikace). Prázdné = výchozí chování WordPressu / SMTP pluginu.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_mail_from_email"><?php esc_html_e( 'E-mail odesílatele (From)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="palec_mail_from_email"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[mail_from_email]"
						value="<?php echo esc_attr( $settings['mail_from_email'] ); ?>"
						placeholder="noreply@example.cz" />
					<p class="palec-field-desc">
						<?php esc_html_e( 'Adresa v hlavičce From. Měla by být z domény webu (nebo domény povolené v SMTP), jinak maily padají do spamu. Vyžaduje zapnutý modul Kontrola odchozího e-mailu. Po změně vždy použijte „Odeslat testovací e-mail“.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Odesílání přes SMTP', 'palec-b-complex' ); ?></h2>
		<p class="palec-section-lead"><?php esc_html_e( 'Údaje najdete u poskytovatele e-mailu. Při uložení se B-Complex k serveru zkusí přihlásit; když to nejde, odesílání nezapne. Po změně účtu je potřeba znovu ověřit poštu pro 2FA na kartě Nástroje a nápověda.', 'palec-b-complex' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Posílat přes SMTP', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_enabled]" value="1" <?php checked( ! empty( $settings['smtp_enabled'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p><strong><?php echo esc_html( Palec_SMTP::status_text() ); ?></strong></p>
					<?php if ( $import ) : ?>
						<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=palec_smtp_import' ), 'palec_smtp_import' ) ); ?>">
							<?php
							/* translators: 1: plugin, 2: server */
							echo esc_html( sprintf( __( 'Převzít účet z pluginu %1$s (%2$s)', 'palec-b-complex' ), $import['plugin'], $import['host'] ) );
							?>
						</a></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_smtp_host"><?php esc_html_e( 'SMTP server', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_smtp_host" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_host]" value="<?php echo esc_attr( (string) $settings['smtp_host'] ); ?>" placeholder="smtp.seznam.cz" autocomplete="off" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_smtp_secure"><?php esc_html_e( 'Zabezpečení', 'palec-b-complex' ); ?></label></th>
				<td>
					<select id="palec_smtp_secure" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_secure]">
						<option value="tls" <?php selected( $settings['smtp_secure'], 'tls' ); ?>>STARTTLS (587)</option>
						<option value="ssl" <?php selected( $settings['smtp_secure'], 'ssl' ); ?>>SSL/TLS (465)</option>
						<option value="none" <?php selected( $settings['smtp_secure'], 'none' ); ?>><?php esc_html_e( 'Žádné (nedoporučeno)', 'palec-b-complex' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_smtp_port"><?php esc_html_e( 'Port', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="palec_smtp_port" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_port]" value="<?php echo esc_attr( (string) $settings['smtp_port'] ); ?>" min="1" max="65535" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_smtp_user"><?php esc_html_e( 'Přihlašovací jméno', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="palec_smtp_user" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_user]" value="<?php echo esc_attr( (string) $settings['smtp_user'] ); ?>" placeholder="web@example.cz" autocomplete="off" />
					<p class="palec-field-desc"><?php esc_html_e( 'Obvykle celá e-mailová adresa. Když výše nevyplníte e-mail odesílatele, použije se tahle.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_smtp_password"><?php esc_html_e( 'Heslo', 'palec-b-complex' ); ?></label></th>
				<td>
					<?php if ( defined( 'PALEC_SMTP_PASSWORD' ) ) : ?>
						<p><?php esc_html_e( 'Heslo je nastavené ve wp-config.php (PALEC_SMTP_PASSWORD).', 'palec-b-complex' ); ?></p>
					<?php else : ?>
						<input type="password" class="regular-text" id="palec_smtp_password" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[smtp_password_new]" value="" autocomplete="new-password" placeholder="<?php echo '' !== $settings['smtp_password'] ? esc_attr__( 'uložené, vyplňte jen při změně', 'palec-b-complex' ) : ''; ?>" />
					<?php endif; ?>
					<p class="palec-field-desc"><?php esc_html_e( 'Ukládá se zašifrované a do exportu nastavení se nedostane. U Gmailu a Microsoftu je potřeba heslo aplikace, běžné heslo nefunguje.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Co hlídat', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="palec_history_days"><?php esc_html_e( 'Uchovávat historii změn (dny)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="palec_history_days" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[history_days]" value="<?php echo esc_attr( (string) $settings['history_days'] ); ?>" min="1" max="3650" />
					<p class="palec-field-desc"><?php esc_html_e( 'Starší záznamy se jednou denně smažou.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Fatální PHP chyby', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_fatals]" value="1" <?php checked( ! empty( $settings['monitor_fatals'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Při E_ERROR / parse / compile chybě pošle mail se souborem, řádkem a URI. Zachytí pády pluginů po updatu dřív, než zavolá klient.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Chyby databáze', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_db_errors]" value="1" <?php checked( ! empty( $settings['monitor_db_errors'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Pokud WordPress na konci requestu hlásí wpdb->last_error, dostanete upozornění (nefunkční SQL, rozbitá tabulka, práva…).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Souborový systém', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_filesystem]" value="1" <?php checked( ! empty( $settings['monitor_filesystem'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Kontroluje zapisovatelnost wp-content / uploads a čitelnost drop-inů (advanced-cache, object-cache).', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Zaseknutý .maintenance', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_maintenance]" value="1" <?php checked( ! empty( $settings['monitor_maintenance'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Každých 10 minut: pokud soubor .maintenance visí déle než limit níže, jde o typický nedokončený InfiniteWP/update — web je pro návštěvníky „v údržbě“ a vy byste se to jinak nedozvěděli.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="palec_monitor_maintenance_minutes"><?php esc_html_e( 'Limit údržby (minuty)', 'palec-b-complex' ); ?></label></th>
				<td>
					<input type="number" min="3" class="small-text" id="palec_monitor_maintenance_minutes"
						name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_maintenance_minutes]"
						value="<?php echo esc_attr( (string) $settings['monitor_maintenance_minutes'] ); ?>" />
					<p class="palec-field-desc"><?php esc_html_e( 'Po kolika minutách existence .maintenance poslat alert. Doporučení: 10. Minimum 3.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Chyby aktualizací', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_updates]" value="1" <?php checked( ! empty( $settings['monitor_updates'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Hlásí WP_Error z upgraderu a selhání automatických aktualizací. Po úspěšném updatu navíc naplánuje brzkou kontrolu .maintenance.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Neočekávaně vypnuté pluginy', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_plugin_drops]" value="1" <?php checked( ! empty( $settings['monitor_plugin_drops'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Když plugin zmizí z active_plugins bez běžné deaktivace v adminu (pád, recovery mode, rozbitý update), přijde mail. Ruční Deaktivovat alert nespustí.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Kontrola WP Rocket', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_wp_rocket]" value="1" <?php checked( ! empty( $settings['monitor_wp_rocket'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Jen pokud je WP Rocket aktivní: chybějící WP_CACHE, advanced-cache.php nebo nezapisovatelná konfigurace.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Týdenní Site Health (jen problémy)', 'palec-b-complex' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[monitor_weekly_health]" value="1" <?php checked( ! empty( $settings['monitor_weekly_health'] ) ); ?> /> <?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?></label>
					<p class="palec-field-desc"><?php esc_html_e( 'Jednou týdně spustí vybrané Site Health testy (PHP, SQL, HTTPS, cron, pluginy/šablony…). Mail odejde jen při critical/recommended, nebo když dozorce najde .maintenance / recent fatal / rozbitý Rocket / force-deactivated pluginy. Když je vše OK, mlčí.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
		</table>
		<h2 class="title"><?php esc_html_e( 'Aktualizace', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Automatické aktualizace B-Complexu', 'palec-b-complex' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( Palec_Settings::OPTION_KEY ); ?>[auto_update]" value="1" <?php checked( ! empty( $settings['auto_update'] ) ); ?> />
						<?php esc_html_e( 'Zapnuto', 'palec-b-complex' ); ?>
					</label>
					<p class="palec-field-desc">
						<?php esc_html_e( 'WordPress sám nainstaluje novou verzi vydanou na GitHubu. Když volbu vypnete, aktualizujete ručně na stránce Pluginy.', 'palec-b-complex' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * State of the login address.
	 *
	 * @return string
	 */
	private function login_url_status() {
		$slug = (string) Palec_Settings::get( 'login_slug', '' );
		if ( defined( 'WPS_HIDE_LOGIN_VERSION' ) ) {
			return __( 'Adresu teď řídí plugin WPS Hide Login. Vyplňte ji sem a pak ho vypněte.', 'palec-b-complex' );
		}
		if ( '' === $slug || ! Palec_Settings::is_module_enabled( 'login_url' ) ) {
			return __( 'Přihlášení je na původní adrese wp-login.php.', 'palec-b-complex' );
		}
		if ( ! Palec_Login_URL::is_active() ) {
			return __( 'Vlastní adresa neplatí: vyžaduje hezké adresy (Nastavení → Trvalé odkazy) a nefunguje v multisite.', 'palec-b-complex' );
		}
		/* translators: %s: URL */
		return sprintf( __( 'Přihlašujete se na %s', 'palec-b-complex' ), Palec_Login_URL::url( $slug ) );
	}

	/**
	 * How the country limit sees the current administrator.
	 *
	 * @return string
	 */
	private function login_country_status() {
		$check   = Palec_Client_IP::check_login_country();
		$reasons = array(
			'country'   => __( 'je z ČR nebo SR, přihlásíte se', 'palec-b-complex' ),
			'allowlist' => __( 'je mezi povolenými, přihlásíte se', 'palec-b-complex' ),
			'local'     => __( 'je z vnitřní sítě. Web zřejmě běží za proxy, která skutečnou adresu nepředává, a omezení proto nikoho nezastaví', 'palec-b-complex' ),
			'no_data'   => __( 'nejde ověřit, chybí soubor data/ip-ranges.php. Omezení nikoho nezastaví', 'palec-b-complex' ),
			'foreign'   => __( 'není z ČR ani SR. Než omezení zapnete, přidejte ji mezi povolené', 'palec-b-complex' ),
			'unknown'   => __( 'není známá, omezení nikoho nezastaví', 'palec-b-complex' ),
		);

		return sprintf(
			/* translators: 1: IP address, 2: result */
			__( 'Vaše IP adresa %1$s %2$s.', 'palec-b-complex' ),
			$check['ip'],
			$reasons[ $check['reason'] ]
		);
	}

	/**
	 * Flash notices from tools.
	 */
	private function render_notices() {
		if ( isset( $_GET['palec_cleanup_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$del = isset( $_GET['palec_del'] ) ? (int) $_GET['palec_del'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: deleted rows approx */
						__( 'Úklid databáze dokončen. Odstraněno položek: %d.', 'palec-b-complex' ),
						$del
					)
				)
			);
		}

		if ( isset( $_GET['palec_mail_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Testovací e-mail byl odeslán. Zkontrolujte schránku (i spam).', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_mail_fail'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Odeslání testovacího e-mailu selhalo. Bez funkční pošty nebude fungovat 2FA ani bezpečnostní alerty — nastavte SMTP nebo kontaktujte hosting.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_import_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Nastavení bylo importováno. Zkontrolujte zejména Chráněné user ID — na tomto webu mohou být čísla účtů jiná.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_import_fail'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Import nastavení selhal. Očekává se platný JSON exportovaný z B-Complex.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_monitor_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Kontrola dozoru: žádné problémy k odeslání — e-mail neodešel (úmyslně).', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_monitor_issues'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Kontrola dozoru našla problémy — detail byl odeslán na e-mail pro alerty.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_psi_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'PageSpeed: žádné problémy k odeslání — e-mail neodešel.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_psi_issues'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'PageSpeed našel problémy — report odeslán na e-mail pro alerty.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_psi_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$err = get_transient( 'palec_psi_last_error' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $err ? $err : __( 'PageSpeed API selhalo (klíč / kvóta / síť).', 'palec-b-complex' ) ) . '</p></div>';
		}

		if ( isset( $_GET['palec_seo_inv_ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'SEO inventura: bez problémů — e-mail neodešel.', 'palec-b-complex' ) . '</p></div>';
		}

		if ( isset( $_GET['palec_seo_inv_issues'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'SEO inventura našla nesoulad — report odeslán na e-mail pro alerty.', 'palec-b-complex' ) . '</p></div>';
		}
	}
}
