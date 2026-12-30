<?php
/**
 * Agency branding, dashboard, menu locks, plugin deactivation locks.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Agency module.
 */
class Palec_Agency {

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_assets' ) );
		add_filter( 'login_headerurl', array( $this, 'login_logo_url' ) );
		add_filter( 'login_headertext', array( $this, 'login_logo_text' ) );

		add_action( 'wp_dashboard_setup', array( $this, 'setup_dashboard' ) );
		add_action( 'admin_menu', array( $this, 'hide_menus' ), 999 );
		add_filter( 'plugin_action_links', array( $this, 'lock_plugin_actions' ), 10, 2 );

		if ( Palec_Settings::get( 'hide_wp_logo' ) ) {
			add_action( 'admin_bar_menu', array( $this, 'remove_wp_logo' ), 999 );
		}
		if ( '' !== Palec_Settings::get( 'admin_footer_text', '' ) ) {
			add_filter( 'admin_footer_text', array( $this, 'footer_text' ), 999 );
		}
	}

	/**
	 * Remove the WordPress logo from the admin bar.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function remove_wp_logo( $bar ) {
		$bar->remove_node( 'wp-logo' );
	}

	/**
	 * Own text in the footer of the administration.
	 *
	 * @return string
	 */
	public function footer_text() {
		return esc_html( Palec_Settings::get( 'admin_footer_text', '' ) );
	}

	/**
	 * Protected user IDs.
	 *
	 * @return int[]
	 */
	private function protected_ids() {
		return Palec_Settings::get_protected_users();
	}

	/**
	 * Whether current user is a protected agency account.
	 *
	 * @return bool
	 */
	private function current_is_protected() {
		$ids = $this->protected_ids();
		if ( empty( $ids ) ) {
			// No protected list configured — do not hide menus from anyone.
			return true;
		}
		return in_array( (int) get_current_user_id(), $ids, true );
	}

	/**
	 * Login screen CSS / logo.
	 */
	public function enqueue_login_assets() {
		wp_enqueue_style(
			'palec-login',
			PALEC_URL . 'assets/css/login.css',
			array(),
			PALEC_VERSION
		);

		$logo = Palec_Settings::get_login_logo_url();
		if ( $logo ) {
			$css = sprintf(
				'body.login h1 a{background-image:url(%s)!important;background-size:contain;width:240px;height:80px;}',
				esc_url( $logo )
			);
			wp_add_inline_style( 'palec-login', $css );
		}

		$background = sanitize_hex_color( Palec_Settings::get( 'login_background', '' ) );
		if ( $background ) {
			// Links under the form must stay readable on a dark background.
			$rgb   = array_map( 'hexdec', str_split( substr( 4 === strlen( $background ) ? preg_replace( '/([0-9a-f])/i', '$1$1', $background ) : $background, 1 ), 2 ) );
			$color = $rgb[0] * 0.299 + $rgb[1] * 0.587 + $rgb[2] * 0.114 < 140 ? '#fff' : '#1e293b';
			wp_add_inline_style( 'palec-login', sprintf( 'body.login{background:%1$s}body.login #nav a,body.login #backtoblog a,body.login .privacy-policy-page-link a{color:%2$s}', $background, $color ) );
		}
	}

	/**
	 * Login logo link.
	 *
	 * @return string
	 */
	public function login_logo_url() {
		return home_url( '/' );
	}

	/**
	 * Login logo title.
	 *
	 * @return string
	 */
	public function login_logo_text() {
		return get_bloginfo( 'name' );
	}

	/**
	 * Replace default dashboard widgets with agency panel.
	 */
	public function setup_dashboard() {
		remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );

		wp_add_dashboard_widget(
			'palec_support_widget',
			__( 'Podpora', 'palec-b-complex' ),
			array( $this, 'render_support_widget' )
		);
	}

	/**
	 * Support widget markup.
	 */
	public function render_support_widget() {
		$email = Palec_Settings::get( 'support_email', '' );
		$phone = Palec_Settings::get( 'support_phone', '' );
		$url   = Palec_Settings::get( 'support_url', '' );
		$email = $email ? $email : 'info@palec.net';
		$url   = $url ? $url : 'https://palec.net';
		?>
		<p><?php esc_html_e( 'Potřebujete pomoct s webem? Ozvěte se nám.', 'palec-b-complex' ); ?></p>
		<p>
			<strong><?php esc_html_e( 'E-mail:', 'palec-b-complex' ); ?></strong>
			<a href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo esc_html( $email ); ?></a><br />
			<strong><?php esc_html_e( 'Web:', 'palec-b-complex' ); ?></strong>
			<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) preg_replace( '#^https?://(www\.)?|/$#', '', $url ) ); ?></a>
			<?php if ( $phone ) : ?>
				<br /><strong><?php esc_html_e( 'Telefon:', 'palec-b-complex' ); ?></strong>
				<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a>
			<?php endif; ?>
		</p>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: plugin version */
					__( 'Palec.net B-Complex %s', 'palec-b-complex' ),
					PALEC_VERSION
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * Hide sensitive menus from non-protected admins.
	 */
	public function hide_menus() {
		if ( $this->current_is_protected() ) {
			return;
		}

		remove_menu_page( 'tools.php' );
		remove_submenu_page( 'themes.php', 'theme-editor.php' );
		remove_submenu_page( 'plugins.php', 'plugin-editor.php' );
		remove_submenu_page( 'themes.php', 'themes.php' );
	}

	/**
	 * Remove Deactivate for locked plugins.
	 *
	 * @param array  $actions     Action links.
	 * @param string $plugin_file Plugin basename.
	 * @return array
	 */
	public function lock_plugin_actions( $actions, $plugin_file ) {
		if ( $this->current_is_protected() ) {
			return $actions;
		}

		$locked = Palec_Settings::get_locked_plugins();

		if ( in_array( $plugin_file, $locked, true ) ) {
			unset( $actions['deactivate'] );
		}

		return $actions;
	}
}
