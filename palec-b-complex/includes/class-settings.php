<?php
/**
 * Plugin settings (DB options + optional wp-config overrides).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings helper.
 */
class Palec_Settings {

	const OPTION_KEY = 'palec_b_complex_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'modules'               => array(
				'security'         => 1,
				'login_protection' => 1,
				'user_guard'       => 1,
				'file_monitor'     => 1,
				'hardening'        => 1,
				'performance'      => 1,
				'typography'       => 1,
				'media'            => 1,
				'agency'           => 1,
				'acf'              => 1,
				'client_role'      => 1,
				'alerts'           => 1,
				'headers'          => 1,
				'db_cleanup'       => 1,
				'environment'      => 1,
				'mail_health'      => 1,
				'passwords'        => 1,
				'duplicate'        => 1,
				'comments'         => 1,
				'content_tweaks'   => 1,
				'analytics'        => 1,
				'login_as_user'    => 1,
				'admin_css'        => 1,
				'remote_monitor'   => 1,
				'pagespeed'        => 1,
				'ai_crawlers'      => 1,
				'schema'           => 1,
				'seo_inventory'    => 1,
				'admin_notices'    => 1,
				'snippets'         => 1,
				'smtp'             => 1,
				'history'          => 1,
				'login_url'        => 1,
				'post_order'       => 1,
				'avatar'           => 1,
			),
			'enable_2fa'              => 1,
			'enable_lightbox'         => 1,
			'protected_users'         => '',
			'locked_plugins'          => '',
			'login_max_attempts'      => 5,
			'login_lockout_minutes'   => 15,
			'login_country_limit'     => 1,
			'login_country_allowlist' => '',
			'block_xmlrpc'            => 1,
			'login_logo_url'          => '',
			'alert_email'             => '',
			'min_password_length'     => 12,
			'db_cleanup_auto'         => 0,
			'disable_comments'        => 1,
			'clean_archive_titles'    => 1,
			'allow_numeric_slugs'     => 1,
			'mail_from_name'          => '',
			'mail_from_email'         => '',
			'ga4_id'                  => '',
			'ga4_track_admins'        => 0,
			'ga4_on_non_production'     => 0,
			'admin_css'                 => '',
			'monitor_fatals'            => 1,
			'monitor_db_errors'         => 1,
			'monitor_filesystem'        => 1,
			'monitor_maintenance'       => 1,
			'monitor_maintenance_minutes' => 10,
			'monitor_updates'           => 1,
			'monitor_plugin_drops'      => 1,
			'monitor_wp_rocket'         => 1,
			'monitor_weekly_health'     => 1,
			'psi_enabled'               => 0,
			'psi_api_key'               => '',
			'psi_strategy'              => 'mobile',
			'psi_min_performance'       => 50,
			'psi_extra_urls'            => '',
			'psi_on_non_production'     => 0,
			'ai_crawlers_mode'          => 'allow',
			'schema_org_name'           => '',
			'schema_org_type'           => 'Organization',
			'schema_org_logo'           => '',
			'schema_website_search'     => 1,
			'schema_force_with_seo'     => 0,
			'seo_inventory_enabled'     => 1,
			'seo_inventory_min_published' => 10,
			'seo_inventory_min_ratio'   => 0.35,
			'hide_admin_notices'        => 1,
			'allow_application_passwords' => 0,
			'auto_update'               => 1,
			'smtp_enabled'              => 0,
			'smtp_host'                 => '',
			'smtp_port'                 => 587,
			'smtp_secure'               => 'tls',
			'smtp_user'                 => '',
			'smtp_password'             => '',
			'login_slug'                => '',
			'order_post_types'          => null, // Not chosen yet, see Palec_Post_Order::types().
			'history_days'              => 90,
			'support_email'             => '',
			'support_phone'             => '',
			'support_url'               => '',
			'admin_footer_text'         => '',
			'hide_wp_logo'              => 0,
			'login_background'          => '',
		);
	}

	/**
	 * Module slug => disable constant map.
	 *
	 * @return array<string,string>
	 */
	public static function module_constants() {
		return array(
			'security'         => 'PALEC_DISABLE_SECURITY',
			'login_protection' => 'PALEC_DISABLE_LOGIN_PROTECTION',
			'user_guard'       => 'PALEC_DISABLE_USER_GUARD',
			'file_monitor'     => 'PALEC_DISABLE_FILE_MONITOR',
			'hardening'        => 'PALEC_DISABLE_HARDENING',
			'performance'      => 'PALEC_DISABLE_PERFORMANCE',
			'typography'       => 'PALEC_DISABLE_TYPOGRAPHY',
			'media'            => 'PALEC_DISABLE_MEDIA',
			'agency'           => 'PALEC_DISABLE_AGENCY',
			'acf'              => 'PALEC_DISABLE_ACF',
			'client_role'      => 'PALEC_DISABLE_CLIENT_ROLE',
			'alerts'           => 'PALEC_DISABLE_ALERTS',
			'headers'          => 'PALEC_DISABLE_HEADERS',
			'db_cleanup'       => 'PALEC_DISABLE_DB_CLEANUP',
			'environment'      => 'PALEC_DISABLE_ENVIRONMENT',
			'mail_health'      => 'PALEC_DISABLE_MAIL_HEALTH',
			'passwords'        => 'PALEC_DISABLE_PASSWORDS',
			'duplicate'        => 'PALEC_DISABLE_DUPLICATE',
			'comments'         => 'PALEC_DISABLE_COMMENTS',
			'content_tweaks'   => 'PALEC_DISABLE_CONTENT_TWEAKS',
			'analytics'        => 'PALEC_DISABLE_ANALYTICS',
			'login_as_user'    => 'PALEC_DISABLE_LOGIN_AS_USER',
			'admin_css'        => 'PALEC_DISABLE_ADMIN_CSS',
			'remote_monitor'   => 'PALEC_DISABLE_REMOTE_MONITOR',
			'pagespeed'        => 'PALEC_DISABLE_PAGESPEED',
			'ai_crawlers'      => 'PALEC_DISABLE_AI_CRAWLERS',
			'schema'           => 'PALEC_DISABLE_SCHEMA',
			'seo_inventory'    => 'PALEC_DISABLE_SEO_INVENTORY',
			'admin_notices'    => 'PALEC_DISABLE_ADMIN_NOTICES',
			'snippets'         => 'PALEC_DISABLE_SNIPPETS',
			'smtp'             => 'PALEC_DISABLE_SMTP',
			'history'          => 'PALEC_DISABLE_HISTORY',
			'login_url'        => 'PALEC_DISABLE_LOGIN_URL',
			'post_order'       => 'PALEC_DISABLE_POST_ORDER',
			'avatar'           => 'PALEC_DISABLE_AVATAR',
		);
	}

	/**
	 * Human labels for modules.
	 *
	 * @return array<string,string>
	 */
	public static function module_labels() {
		return array(
			'security'         => __( 'Základní bezpečnost webu', 'palec-b-complex' ),
			'login_protection' => __( 'Ochrana přihlášení', 'palec-b-complex' ),
			'user_guard'       => __( 'Ochrana master účtů', 'palec-b-complex' ),
			'file_monitor'     => __( 'Hlídání kritických souborů', 'palec-b-complex' ),
			'hardening'        => __( 'Úklid HTML hlavičky', 'palec-b-complex' ),
			'performance'      => __( 'Odlehčení výkonu', 'palec-b-complex' ),
			'typography'       => __( 'Česká typografie', 'palec-b-complex' ),
			'media'            => __( 'Média (SVG)', 'palec-b-complex' ),
			'agency'           => __( 'Agenturní administrace', 'palec-b-complex' ),
			'acf'              => __( 'Ochrana Advanced Custom Fields', 'palec-b-complex' ),
			'client_role'      => __( 'Role „Klient“', 'palec-b-complex' ),
			'alerts'           => __( 'Bezpečnostní e-mailové alerty', 'palec-b-complex' ),
			'headers'          => __( 'Security HTTP hlavičky', 'palec-b-complex' ),
			'db_cleanup'       => __( 'Úklid databáze', 'palec-b-complex' ),
			'environment'      => __( 'Staging / neprodukční prostředí', 'palec-b-complex' ),
			'mail_health'      => __( 'Kontrola odchozího e-mailu', 'palec-b-complex' ),
			'passwords'        => __( 'Silná hesla', 'palec-b-complex' ),
			'duplicate'        => __( 'Duplikace stránek a příspěvků', 'palec-b-complex' ),
			'comments'         => __( 'Komentáře', 'palec-b-complex' ),
			'content_tweaks'   => __( 'Drobné úpravy obsahu', 'palec-b-complex' ),
			'analytics'        => __( 'Google Analytics 4', 'palec-b-complex' ),
			'login_as_user'    => __( 'Přihlásit se jako uživatel', 'palec-b-complex' ),
			'admin_css'        => __( 'Vlastní CSS v administraci', 'palec-b-complex' ),
			'remote_monitor'   => __( 'Vzdálený dozor (alerty jen při problémech)', 'palec-b-complex' ),
			'pagespeed'        => __( 'PageSpeed / Core Web Vitals', 'palec-b-complex' ),
			'ai_crawlers'      => __( 'AI crawlery (robots.txt)', 'palec-b-complex' ),
			'schema'           => __( 'Schema.org / FAQ (základ)', 'palec-b-complex' ),
			'seo_inventory'    => __( 'SEO inventura (obsah vs sitemap)', 'palec-b-complex' ),
			'admin_notices'    => __( 'Skrýt admin hlášky pluginů/šablon', 'palec-b-complex' ),
			'snippets'         => __( 'Vlastní kódy', 'palec-b-complex' ),
			'smtp'             => __( 'Odesílání pošty přes SMTP', 'palec-b-complex' ),
			'history'          => __( 'Historie změn', 'palec-b-complex' ),
			'login_url'        => __( 'Vlastní adresa přihlášení', 'palec-b-complex' ),
			'post_order'       => __( 'Řazení příspěvků', 'palec-b-complex' ),
			'avatar'           => __( 'Vlastní profilový obrázek', 'palec-b-complex' ),
		);
	}

	/**
	 * Longer explanations for each module (shown under the toggle).
	 *
	 * @return array<string,string>
	 */
	public static function module_descriptions() {
		return array(
			'security'         => __( 'Vypne XML-RPC (častý vektor brute-force; úplné zablokování souboru xmlrpc.php je samostatná volba níže), skryje výpis uživatelů přes ?author= a veřejný REST endpoint /wp/v2/users, odstraní hlášení verze WordPressu a zakáže úpravu kódu šablon/pluginů přímo v administraci. REST API jako takové nechává zapnuté — Application Passwords pro automatizovanou synchronizaci se ovládají zvlášť níže.', 'palec-b-complex' ),
			'login_protection' => __( 'Na wp-login.php přidá viditelnou matematickou captcha, po opakovaných neúspěšných pokusech zablokuje IP a u administrátorů vyžaduje druhý krok — kód z e-mailu (2FA lze zvlášť vypnout níže). Výrazně zpomalí uhádnutí hesla a zneužití uniklých přihlašovacích údajů.', 'palec-b-complex' ),
			'user_guard'       => __( 'Účty uvedené v „Chráněné user ID“ nelze ostatními administrátory smazat, editovat ani jim měnit roli/heslo; ze seznamu uživatelů jsou pro ně skryté. Zachrání master účet agentury před tím, že si klient „omylem“ převezme nebo smaže přístup.', 'palec-b-complex' ),
			'file_monitor'     => __( 'Pravidelně spočítá hash souborů wp-config.php a .htaccess. Při neočekávané změně pošle e-mail. Pomáhá včas odhalit zásah malware nebo nechtěnou úpravu na hostingu — bez zbytečné zátěže při každém načtení webu.', 'palec-b-complex' ),
			'hardening'        => __( 'Odstraní z HTML hlavičky stránky zastaralé a zbytečné odkazy (RSD, Windows Live Writer, shortlink, oEmbed discovery) a vypne emoji skripty WordPressu. Méně requestů, méně balastu, menší stopa pro skenery.', 'palec-b-complex' ),
			'performance'      => __( 'Vypne Heartbeat API na frontendu (méně zátěže hostingu), v administraci ho zpomalí a omezí počet ukládaných revizí příspěvků. Databáze méně bobtná a server není zbytečně „pingán“ každých pár sekund.', 'palec-b-complex' ),
			'typography'       => __( 'Do nadpisů, obsahu a perexu automaticky vkládá nedělitelnou mezeru za jednopísmenné a krátké předložky/spojky (a, i, k, s, v, z, do, na…). Text se na konci řádku „nevisí“ osamocené předložky — typické pro kvalitní českou sazbu.', 'palec-b-complex' ),
			'media'            => __( 'Povolí nahrávání SVG do knihovny médií pouze administrátorům a před uložením v nich ponechá jen bezpečné kreslicí prvky (žádné skripty ani odkazy na cizí soubory). Lightbox (samostatná volba níže) otevře odkazy na obrázky v lehkém překryvu bez těžkého pluginu třetí strany.', 'palec-b-complex' ),
			'agency'           => __( 'Upraví přihlašovací obrazovku, přidá dashboard widget s kontaktem na podporu, schová riziková menu (nástroje, šablony…) nechráněným adminům a u vybraných pluginů skryje tlačítko Deaktivovat. Snižuje riziko, že klient rozbije provoz webu.', 'palec-b-complex' ),
			'acf'              => __( 'Na produkčním prostředí skryje administrační rozhraní Advanced Custom Fields, aby klient nesmazal nebo nepřejmenoval pole a neshodil frontend. Pokud téma obsahuje složku acf-json, preferuje synchronizaci přes Local JSON.', 'palec-b-complex' ),
			'client_role'      => __( 'Vytvoří roli „Klient“ (palec_client): může spravovat obsah a média, ale nesmí instalovat pluginy, měnit šablony, uživatele ani nastavení webu. Ideální místo Administrator pro běžné klientské účty — méně oprávnění = méně nehod.', 'palec-b-complex' ),
			'alerts'           => __( 'Pošle e-mail při vytvoření nového administrátora, při změně role (zejm. na/admin) a při změně e-mailu privilegovaného účtu. Často první signál, že někdo získal nebo upravuje přístup — dřív, než si všimnete výpadku.', 'palec-b-complex' ),
			'headers'          => __( 'Odešle bezpečnostní HTTP hlavičky (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, na HTTPS i HSTS). Ztíží clickjacking, MIME sniffing a únik citlivých refererů — bez nutnosti dalšího security pluginu.', 'palec-b-complex' ),
			'db_cleanup'       => __( 'Umožní smazat staré revize, spam komentáře, příspěvky v koši a expirované transienty. Zmenšuje databázi a zrychluje zálohy. Spouští se ručně v Nástrojích; volitelně i automaticky jednou týdně (nastavení níže).', 'palec-b-complex' ),
			'environment'      => __( 'Když WP_ENVIRONMENT_TYPE není „production“ (staging, development, local), zobrazí výrazný banner v admin baru, upozornění v administraci a vynutí noindex. Chrání před indexací testovacího webu ve vyhledávačích a před záměnou prostředí.', 'palec-b-complex' ),
			'mail_health'      => __( 'Sleduje selhání wp_mail() a v administraci zobrazí varování. Bez funkčního e-mailu nefunguje 2FA ani bezpečnostní alerty — tento modul na to včas upozorní. Testovací e-mail odešlete tlačítkem v Nástrojích.', 'palec-b-complex' ),
			'passwords'        => __( 'Při změně hesla u rolí Administrator, Editor a Klient vynutí minimální délku, velká/malá písmena, číslici a speciální znak. Slabá hesla privilegovaných účtů jsou nejčastější důvod úspěšného průniku.', 'palec-b-complex' ),
			'duplicate'        => __( 'Do seznamu stránek a příspěvků přidá odkaz „Duplikovat“. Vytvoří koncept se stejným obsahem, taxonomiemi a meta poli. Nahrazuje Duplicate Page / Yoast Duplicate Post — ideální pro šablonové stránky bez dalšího pluginu.', 'palec-b-complex' ),
			'comments'         => __( 'U typických firemních webů komentáře často nechcete. Modul je umí globálně vypnout (frontend i admin menu). Podrobnosti jsou níže na této kartě.', 'palec-b-complex' ),
			'content_tweaks'   => __( 'Vyčistí názvy archivů (bez prefixu „Kategorie:“) a umožní čistě číselné slugy (např. /2024/). Nahrazuje drobné utility pluginy typu Archive Title / Allow Numeric Slugs.', 'palec-b-complex' ),
			'analytics'        => __( 'Vloží oficiální GA4 (gtag) snippet podle Measurement ID. Ve výchozím stavu neměří přihlášené administrátory ani neprodukční prostředí — ať si nezkreslíte statistiky. Nahrazuje jednoduché GA pluginy.', 'palec-b-complex' ),
			'login_as_user'    => __( 'Master účty (chránění / správa B-Complex) můžou v seznamu uživatelů kliknout „Přihlásit se jako“ a ověřit, co klient vidí. V admin baru je pak „Zpět na …“. Nepřístupné běžným adminům klienta.', 'palec-b-complex' ),
			'admin_css'        => __( 'Umožní vložit vlastní CSS do administrace (a login obrazovky) — drobné white-label úpravy bez dalšího MU pluginu. Kód se vypisuje jen v adminu, ne na frontendu webu.', 'palec-b-complex' ),
			'remote_monitor'   => __( 'E-mailové alerty jen když něco selže: fatální PHP chyba, chyba DB, nečitelný filesystem, zaseknutý .maintenance po updatu (InfiniteWP), chyba aktualizace, neočekávaně vypnutý plugin, rozbitý WP Rocket. Jednou týdně zkontroluje Site Health — mail přijde pouze pokud jsou critical/recommended nálezy. Žádné „vše OK“ zprávy.', 'palec-b-complex' ),
			'pagespeed'        => __( 'Přes PageSpeed Insights API (ne GSC OAuth) týdně zkontroluje homepage: field CWV (LCP SLOW), Lighthouse Performance, kontrast barev, neoptimalizované / zastaralé formáty obrázků. Mail jen při problémech. Vyžaduje Google Cloud API klíč — viz nastavení níže.', 'palec-b-complex' ),
			'ai_crawlers'      => __( 'Do robots.txt přidá pravidla pro GPTBot, ClaudeBot, Google-Extended, Bytespider a další AI boty. Režim „Povolit“ = nepřidá nic (výchozí chování webu). „Blokovat“ = Disallow: / pro tyto boty. Neovlivní běžný Googlebot.', 'palec-b-complex' ),
			'schema'           => __( 'Lehké JSON-LD: Organization/LocalBusiness + WebSite, u příspěvků/stránek typ schématu (WebPage, Article, FAQPage, Service) a FAQ řádky Otázka | Odpověď. Pokud běží Rank Math / Yoast, výstup se automaticky vypne (aby nevznikly duplicitní schema).', 'palec-b-complex' ),
			'seo_inventory'    => __( 'Týdně porovná počet publikovaných položek s počtem URL ve sitemap. Upozorní na chybějící/rozbitou sitemap nebo velký nesoulad. Neumí nahradit GSC „Page indexing“ (to vyžaduje OAuth u každé property) — hlídá lokální příčiny děr v indexaci.', 'palec-b-complex' ),
			'admin_notices'    => __( 'Skryje vyskakovací / horní hlášky a nabídky z pluginů a šablon (Woo, Rank Math, Elementor, licence, „upgradujte“…). Chráněné (master) účty je stále vidí. Bez vyplněných chráněných ID se hlášky skryjí jen uživatelům bez práv administrátora. Na stránce nastavení B-Complex zůstávají naše vlastní hlášky viditelné.', 'palec-b-complex' ),
			'snippets'         => __( 'Vlastní PHP, HTML, CSS a JavaScript bez zásahu do šablony (karta Vlastní kódy). Nahrazuje WPCode Lite a umí z něj kódy převzít. Upravovat je smí jen chráněné (master) účty; pokud žádné nejsou nastavené, pak všichni administrátoři. Vypnutím modulu přestanou běžet všechny vlastní kódy, uložené ale zůstanou.', 'palec-b-complex' ),
			'smtp'             => __( 'Posílá poštu webu přes vaši e-mailovou schránku (SMTP), aby nekončila ve spamu. Bez vyplněných údajů nic nemění. Nahrazuje WP Mail SMTP a FluentSMTP a umí z nich účet převzít.', 'palec-b-complex' ),
			'history'          => __( 'Zapisuje, kdo se přihlásil (i neúspěšně) a co změnil: stránky, soubory, uživatele, pluginy a důležitá nastavení. Záznamy najdete na kartě Historie změn. Nahrazuje Simple History. Ukládá i IP adresy, staré záznamy se samy mažou.', 'palec-b-complex' ),
			'login_url'        => __( 'Přesune přihlášení z wp-login.php na adresu, kterou si zvolíte níže. Bez vyplněné adresy nic nemění. Nahrazuje WPS Hide Login.', 'palec-b-complex' ),
			'post_order'       => __( 'Ruční řazení příspěvků přetažením myší v seznamu. Typy obsahu vyberete níže. Nahrazuje Simple Custom Post Order a Post Types Order a jejich uložené pořadí zachová.', 'palec-b-complex' ),
			'avatar'           => __( 'V profilu uživatele půjde vybrat obrázek z knihovny médií, zobrazí se místo Gravataru. Nahrazuje One User Avatar a jeho obrázky převezme.', 'palec-b-complex' ),
		);
	}

	/**
	 * Merged settings.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$defaults = self::defaults();
		$merged   = array_merge( $defaults, $stored );

		if ( isset( $stored['modules'] ) && is_array( $stored['modules'] ) ) {
			$merged['modules'] = array_merge( $defaults['modules'], $stored['modules'] );
		}

		return $merged;
	}

	/**
	 * Get a setting value (DB only; use typed getters for constant overrides).
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Whether a module is enabled.
	 * wp-config PALEC_DISABLE_* wins when defined.
	 *
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public static function is_module_enabled( $slug ) {
		$map = self::module_constants();
		if ( isset( $map[ $slug ] ) && defined( $map[ $slug ] ) ) {
			return ! constant( $map[ $slug ] );
		}

		$modules = self::get( 'modules', array() );
		return ! empty( $modules[ $slug ] );
	}

	/**
	 * Whether email 2FA is enforced: switched on and outbound mail is proven.
	 *
	 * @return bool
	 */
	public static function is_2fa_enabled() {
		return self::is_2fa_requested() && Palec_Mail_Verification::allows_2fa();
	}

	/**
	 * Whether email 2FA is switched on (it may still wait for mail verification).
	 *
	 * @return bool
	 */
	public static function is_2fa_requested() {
		if ( defined( 'PALEC_DISABLE_2FA' ) ) {
			return ! PALEC_DISABLE_2FA;
		}
		return (bool) self::get( 'enable_2fa', 1 );
	}

	/**
	 * Whether lightbox is enabled.
	 *
	 * @return bool
	 */
	public static function is_lightbox_enabled() {
		if ( defined( 'PALEC_DISABLE_LIGHTBOX' ) ) {
			return ! PALEC_DISABLE_LIGHTBOX;
		}
		return (bool) self::get( 'enable_lightbox', 1 );
	}

	/**
	 * Whether Application Passwords (REST Basic Auth) are allowed.
	 * Default is off. wp-config PALEC_ALLOW_APPLICATION_PASSWORDS wins when defined.
	 *
	 * @return bool
	 */
	public static function is_application_passwords_allowed() {
		if ( defined( 'PALEC_ALLOW_APPLICATION_PASSWORDS' ) ) {
			return (bool) PALEC_ALLOW_APPLICATION_PASSWORDS;
		}
		return (bool) self::get( 'allow_application_passwords', 0 );
	}

	/**
	 * Protected user IDs.
	 *
	 * @return int[]
	 */
	public static function get_protected_users() {
		if ( defined( 'PALEC_PROTECTED_USERS' ) && is_array( PALEC_PROTECTED_USERS ) ) {
			return array_values( array_filter( array_map( 'intval', PALEC_PROTECTED_USERS ) ) );
		}

		$raw = (string) self::get( 'protected_users', '' );
		if ( '' === trim( $raw ) ) {
			return array();
		}

		$parts = preg_split( '/[\s,;]+/', $raw );
		return array_values( array_filter( array_map( 'intval', $parts ) ) );
	}

	/**
	 * Locked plugin basenames.
	 *
	 * @return string[]
	 */
	public static function get_locked_plugins() {
		if ( defined( 'PALEC_LOCKED_PLUGINS' ) && is_array( PALEC_LOCKED_PLUGINS ) ) {
			return array_values( array_filter( array_map( 'strval', PALEC_LOCKED_PLUGINS ) ) );
		}

		$raw = (string) self::get( 'locked_plugins', '' );
		if ( '' === trim( $raw ) ) {
			return array();
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Max login attempts.
	 *
	 * @return int
	 */
	public static function get_login_max_attempts() {
		if ( defined( 'PALEC_LOGIN_MAX_ATTEMPTS' ) ) {
			return max( 1, (int) PALEC_LOGIN_MAX_ATTEMPTS );
		}
		return max( 1, (int) self::get( 'login_max_attempts', 5 ) );
	}

	/**
	 * Lockout minutes.
	 *
	 * @return int
	 */
	public static function get_login_lockout_minutes() {
		if ( defined( 'PALEC_LOGIN_LOCKOUT_MINUTES' ) ) {
			return max( 1, (int) PALEC_LOGIN_LOCKOUT_MINUTES );
		}
		return max( 1, (int) self::get( 'login_lockout_minutes', 15 ) );
	}

	/**
	 * Whether the login page is limited to the allowed countries.
	 *
	 * @return bool
	 */
	public static function is_login_country_limited() {
		if ( defined( 'PALEC_DISABLE_LOGIN_COUNTRY' ) && PALEC_DISABLE_LOGIN_COUNTRY ) {
			return false;
		}
		return (bool) self::get( 'login_country_limit', 1 );
	}

	/**
	 * Login logo URL.
	 *
	 * @return string
	 */
	public static function get_login_logo_url() {
		if ( defined( 'PALEC_LOGIN_LOGO_URL' ) && PALEC_LOGIN_LOGO_URL ) {
			return (string) PALEC_LOGIN_LOGO_URL;
		}
		return (string) self::get( 'login_logo_url', '' );
	}

	/**
	 * Alert recipient e-mail.
	 *
	 * @return string
	 */
	public static function get_alert_email() {
		$custom = trim( (string) self::get( 'alert_email', '' ) );
		if ( is_email( $custom ) ) {
			return $custom;
		}
		return (string) get_option( 'admin_email' );
	}

	/**
	 * Minimum password length for privileged roles.
	 *
	 * @return int
	 */
	public static function get_min_password_length() {
		return max( 8, (int) self::get( 'min_password_length', 12 ) );
	}

	/**
	 * Whether current user may manage plugin settings.
	 * If protected users are configured, only they can open settings.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$protected = self::get_protected_users();
		if ( empty( $protected ) ) {
			return true;
		}

		return in_array( (int) get_current_user_id(), $protected, true );
	}

	/**
	 * Sanitize settings from admin form.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$output   = self::all();

		if ( ! is_array( $input ) ) {
			return $output;
		}

		$output['modules'] = array();
		foreach ( array_keys( $defaults['modules'] ) as $slug ) {
			$output['modules'][ $slug ] = ! empty( $input['modules'][ $slug ] ) ? 1 : 0;
		}

		$output['enable_2fa']            = ! empty( $input['enable_2fa'] ) ? 1 : 0;
		$output['auto_update']           = ! empty( $input['auto_update'] ) ? 1 : 0;
		$output['enable_lightbox']       = ! empty( $input['enable_lightbox'] ) ? 1 : 0;
		$output['allow_application_passwords'] = ! empty( $input['allow_application_passwords'] ) ? 1 : 0;
		$output['db_cleanup_auto']       = ! empty( $input['db_cleanup_auto'] ) ? 1 : 0;
		$output['disable_comments']      = ! empty( $input['disable_comments'] ) ? 1 : 0;
		$output['clean_archive_titles']  = ! empty( $input['clean_archive_titles'] ) ? 1 : 0;
		$output['allow_numeric_slugs']   = ! empty( $input['allow_numeric_slugs'] ) ? 1 : 0;
		$output['ga4_track_admins']      = ! empty( $input['ga4_track_admins'] ) ? 1 : 0;
		$output['ga4_on_non_production'] = ! empty( $input['ga4_on_non_production'] ) ? 1 : 0;
		$output['protected_users']       = isset( $input['protected_users'] ) ? sanitize_text_field( $input['protected_users'] ) : '';
		$output['locked_plugins']        = isset( $input['locked_plugins'] ) ? sanitize_textarea_field( $input['locked_plugins'] ) : '';
		$output['login_max_attempts']    = isset( $input['login_max_attempts'] ) ? max( 1, absint( $input['login_max_attempts'] ) ) : 5;
		$output['login_lockout_minutes'] = isset( $input['login_lockout_minutes'] ) ? max( 1, absint( $input['login_lockout_minutes'] ) ) : 15;
		$output['block_xmlrpc']          = ! empty( $input['block_xmlrpc'] ) ? 1 : 0;

		$allowlist   = isset( $input['login_country_allowlist'] ) ? Palec_Client_IP::parse_ranges( sanitize_textarea_field( $input['login_country_allowlist'] ) ) : array();
		$was_limited = ! empty( $output['login_country_limit'] );
		$output['login_country_allowlist'] = implode( "\n", $allowlist );
		$output['login_country_limit']     = ! empty( $input['login_country_limit'] ) ? 1 : 0;

		// Never let an administrator switch on a limit that would lock them out.
		if ( $output['login_country_limit'] && ! $was_limited ) {
			$check = Palec_Client_IP::check_login_country( $output['login_country_allowlist'] );
			if ( ! $check['allowed'] ) {
				$output['login_country_limit'] = 0;
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error(
						self::OPTION_KEY,
						'palec_login_country',
						sprintf(
							/* translators: %s: IP address */
							__( 'Omezení přihlášení na ČR a SR zůstalo vypnuté: vaše IP adresa %s není z ČR ani SR a zamkli byste se. Přidejte ji mezi povolené adresy a uložte znovu.', 'palec-b-complex' ),
							$check['ip']
						)
					);
				}
			}
		}

		$output['login_logo_url']        = isset( $input['login_logo_url'] ) ? esc_url_raw( $input['login_logo_url'] ) : '';
		$output['min_password_length']   = isset( $input['min_password_length'] ) ? max( 8, absint( $input['min_password_length'] ) ) : 12;
		$output['mail_from_name']        = isset( $input['mail_from_name'] ) ? sanitize_text_field( $input['mail_from_name'] ) : '';
		$output['admin_css']             = isset( $input['admin_css'] ) ? wp_strip_all_tags( (string) $input['admin_css'] ) : '';

		$alert = isset( $input['alert_email'] ) ? sanitize_email( $input['alert_email'] ) : '';
		$output['alert_email'] = is_email( $alert ) ? $alert : '';

		$from_email = isset( $input['mail_from_email'] ) ? sanitize_email( $input['mail_from_email'] ) : '';
		$output['mail_from_email'] = is_email( $from_email ) ? $from_email : '';

		$ga = isset( $input['ga4_id'] ) ? strtoupper( sanitize_text_field( $input['ga4_id'] ) ) : '';
		$output['ga4_id'] = preg_match( '/^G-[A-Z0-9]+$/', $ga ) ? $ga : '';

		$output['monitor_fatals']        = ! empty( $input['monitor_fatals'] ) ? 1 : 0;
		$output['monitor_db_errors']     = ! empty( $input['monitor_db_errors'] ) ? 1 : 0;
		$output['monitor_filesystem']    = ! empty( $input['monitor_filesystem'] ) ? 1 : 0;
		$output['monitor_maintenance']   = ! empty( $input['monitor_maintenance'] ) ? 1 : 0;
		$output['monitor_updates']       = ! empty( $input['monitor_updates'] ) ? 1 : 0;
		$output['monitor_plugin_drops']  = ! empty( $input['monitor_plugin_drops'] ) ? 1 : 0;
		$output['monitor_wp_rocket']     = ! empty( $input['monitor_wp_rocket'] ) ? 1 : 0;
		$output['monitor_weekly_health'] = ! empty( $input['monitor_weekly_health'] ) ? 1 : 0;
		$output['monitor_maintenance_minutes'] = isset( $input['monitor_maintenance_minutes'] )
			? max( 3, absint( $input['monitor_maintenance_minutes'] ) )
			: 10;

		$output['psi_enabled']           = ! empty( $input['psi_enabled'] ) ? 1 : 0;
		$output['psi_on_non_production'] = ! empty( $input['psi_on_non_production'] ) ? 1 : 0;
		$output['psi_api_key']           = isset( $input['psi_api_key'] ) ? sanitize_text_field( $input['psi_api_key'] ) : '';
		$output['psi_extra_urls']        = isset( $input['psi_extra_urls'] ) ? sanitize_textarea_field( $input['psi_extra_urls'] ) : '';
		$output['psi_min_performance']   = isset( $input['psi_min_performance'] ) ? max( 1, min( 100, absint( $input['psi_min_performance'] ) ) ) : 50;
		$strategy = isset( $input['psi_strategy'] ) ? sanitize_key( $input['psi_strategy'] ) : 'mobile';
		$output['psi_strategy'] = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';

		$ai_mode = isset( $input['ai_crawlers_mode'] ) ? sanitize_key( $input['ai_crawlers_mode'] ) : 'allow';
		$output['ai_crawlers_mode'] = in_array( $ai_mode, array( 'allow', 'block' ), true ) ? $ai_mode : 'allow';

		$output['schema_org_name']       = isset( $input['schema_org_name'] ) ? sanitize_text_field( $input['schema_org_name'] ) : '';
		$output['schema_org_logo']       = isset( $input['schema_org_logo'] ) ? esc_url_raw( $input['schema_org_logo'] ) : '';
		$output['schema_website_search'] = ! empty( $input['schema_website_search'] ) ? 1 : 0;
		$output['schema_force_with_seo'] = ! empty( $input['schema_force_with_seo'] ) ? 1 : 0;
		$org_type = isset( $input['schema_org_type'] ) ? sanitize_text_field( $input['schema_org_type'] ) : 'Organization';
		$output['schema_org_type'] = in_array( $org_type, array( 'Organization', 'LocalBusiness' ), true ) ? $org_type : 'Organization';

		$output['seo_inventory_enabled']       = ! empty( $input['seo_inventory_enabled'] ) ? 1 : 0;
		$output['seo_inventory_min_published'] = isset( $input['seo_inventory_min_published'] ) ? max( 1, absint( $input['seo_inventory_min_published'] ) ) : 10;
		$ratio = isset( $input['seo_inventory_min_ratio'] ) ? (float) $input['seo_inventory_min_ratio'] : 0.35;
		$output['seo_inventory_min_ratio'] = min( 0.95, max( 0.1, $ratio ) );
		$output['hide_admin_notices']      = ! empty( $input['hide_admin_notices'] ) ? 1 : 0;

		require_once PALEC_PATH . 'modules/class-smtp.php';
		$output = array_merge( $output, Palec_SMTP::sanitize( $input, $output ) );

		require_once PALEC_PATH . 'modules/class-login-url.php';
		$slug = Palec_Login_URL::sanitize_slug( isset( $input['login_slug'] ) ? (string) $input['login_slug'] : '' );
		if ( ! is_wp_error( $slug ) ) {
			$output['login_slug'] = $slug;
		} elseif ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION_KEY, 'palec_login_slug', $slug->get_error_message() );
		}

		$output['order_post_types']  = isset( $input['order_post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $input['order_post_types'] ) ) ) : array();
		$output['history_days']      = isset( $input['history_days'] ) ? min( 3650, max( 1, absint( $input['history_days'] ) ) ) : 90;
		$output['support_email']     = isset( $input['support_email'] ) ? sanitize_email( $input['support_email'] ) : '';
		$output['support_phone']     = isset( $input['support_phone'] ) ? sanitize_text_field( $input['support_phone'] ) : '';
		$output['support_url']       = isset( $input['support_url'] ) ? esc_url_raw( $input['support_url'] ) : '';
		$output['admin_footer_text'] = isset( $input['admin_footer_text'] ) ? sanitize_text_field( $input['admin_footer_text'] ) : '';
		$output['hide_wp_logo']      = ! empty( $input['hide_wp_logo'] ) ? 1 : 0;
		$output['login_background']  = isset( $input['login_background'] ) ? (string) sanitize_hex_color( $input['login_background'] ) : '';

		return $output;
	}

	/**
	 * Export settings as array for JSON.
	 *
	 * @return array
	 */
	public static function export_payload() {
		$settings = self::all();
		unset( $settings['smtp_password'] ); // The file travels between sites and people.

		return array(
			'plugin'   => 'palec-b-complex',
			'version'  => PALEC_VERSION,
			'settings' => $settings,
		);
	}

	/**
	 * Import settings payload.
	 *
	 * @param array $payload Decoded JSON.
	 * @return true|WP_Error
	 */
	public static function import_payload( $payload ) {
		if ( ! is_array( $payload ) || empty( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
			return new WP_Error( 'palec_import', __( 'Neplatný soubor nastavení.', 'palec-b-complex' ) );
		}

		// A file from an older version does not know the newer options: keep them as they are.
		$current  = self::all();
		$settings = array_merge( $current, $payload['settings'] );
		if ( isset( $payload['settings']['modules'] ) && is_array( $payload['settings']['modules'] ) ) {
			$settings['modules'] = array_merge( $current['modules'], $payload['settings']['modules'] );
		}

		$clean = self::sanitize( $settings );
		update_option( self::OPTION_KEY, $clean, false );
		return true;
	}
}
