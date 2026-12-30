<?php
/**
 * Change history: who did what in the administration (replaces Simple History).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * History module.
 */
class Palec_History {

	const PAGE_SLUG  = 'palec-historie';
	const CRON       = 'palec_history_cleanup';
	const DB_OPTION  = 'palec_history_db';
	const DB_VERSION = '1';
	const MAX_ROWS   = 20000;
	const PER_PAGE   = 50;

	/**
	 * Core settings worth recording.
	 */
	const OPTIONS = array( 'siteurl', 'home', 'blogname', 'blogdescription', 'admin_email', 'users_can_register', 'default_role', 'permalink_structure', 'show_on_front', 'page_on_front', 'page_for_posts', 'blog_public', 'WPLANG', 'timezone_string' );

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ) );
		add_action( 'wp_logout', array( $this, 'on_logout' ) );
		add_action( 'palec_login_as', array( $this, 'on_login_as' ), 10, 2 );

		add_action( 'transition_post_status', array( $this, 'on_post_status' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_post_deleted' ) );
		add_action( 'add_attachment', array( $this, 'on_attachment_added' ) );
		add_action( 'delete_attachment', array( $this, 'on_attachment_deleted' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'on_menu_updated' ) );
		add_action( 'palec_post_order_saved', array( $this, 'on_order_saved' ) );

		add_action( 'user_register', array( $this, 'on_user_created' ) );
		add_action( 'deleted_user', array( $this, 'on_user_deleted' ), 10, 3 );
		add_action( 'set_user_role', array( $this, 'on_role_changed' ), 10, 3 );
		add_action( 'profile_update', array( $this, 'on_profile_updated' ), 10, 2 );

		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ) );
		add_action( 'delete_plugin', array( $this, 'on_plugin_deleted' ) );
		add_action( 'switch_theme', array( $this, 'on_theme_switched' ) );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrade' ), 10, 2 );

		add_action( 'updated_option', array( $this, 'on_option_updated' ), 10, 3 );
		add_action( 'wp_mail_failed', array( $this, 'on_mail_failed' ) );

		add_action( self::CRON, array( $this, 'cleanup' ) );
		add_action( 'init', array( $this, 'schedule' ) );

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_head', array( $this, 'hide_menu_item' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_menu' ) );
	}

	/**
	 * Groups of events.
	 *
	 * @return array<string,string>
	 */
	private static function groups() {
		return array(
			'login'   => __( 'Přihlášení', 'palec-b-complex' ),
			'content' => __( 'Obsah', 'palec-b-complex' ),
			'users'   => __( 'Uživatelé', 'palec-b-complex' ),
			'system'  => __( 'Pluginy a šablony', 'palec-b-complex' ),
			'options' => __( 'Nastavení', 'palec-b-complex' ),
			'mail'    => __( 'Pošta', 'palec-b-complex' ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Storage
	 * ---------------------------------------------------------------------- */

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		return $GLOBALS['wpdb']->prefix . 'palec_history';
	}

	/**
	 * Create the table when it is needed for the first time.
	 */
	private static function maybe_install() {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . ' (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			time datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_login varchar(60) NOT NULL DEFAULT \'\',
			ip varchar(45) NOT NULL DEFAULT \'\',
			type varchar(20) NOT NULL DEFAULT \'\',
			message varchar(500) NOT NULL DEFAULT \'\',
			hits int(10) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			KEY time (time)
			) ' . $GLOBALS['wpdb']->get_charset_collate() . ';'
		);
		update_option( self::DB_OPTION, self::DB_VERSION );
	}

	/**
	 * Record an event. The same event repeated within an hour only raises a counter,
	 * so password guessing does not flood the table.
	 *
	 * @param string       $type    Group.
	 * @param string       $message Text.
	 * @param WP_User|null $user    Actor, when it is not the current user.
	 */
	private function write( $type, $message, $user = null ) {
		global $wpdb;
		self::maybe_install();

		$user  = $user ? $user : wp_get_current_user();
		$login = $user->exists() ? $user->user_login : '';
		if ( '' === $login && wp_doing_cron() ) {
			$login = 'WP-Cron';
		} elseif ( '' === $login && defined( 'WP_CLI' ) && WP_CLI ) {
			$login = 'WP-CLI';
		}
		$row = array(
			'user_id'    => (int) $user->ID,
			'user_login' => $login,
			'ip'         => wp_doing_cron() ? '' : Palec_Client_IP::get(),
			'type'       => $type,
			'message'    => mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $message ) ) ), 0, 500 ),
		);
		$now = gmdate( 'Y-m-d H:i:s' );

		// A failing history must never break the page or trigger alerts.
		$suppressed = $wpdb->suppress_errors( true );
		$previous   = $wpdb->last_error;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$table = self::table();
		$same  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM $table WHERE time > %s AND user_id = %d AND ip = %s AND type = %s AND message = %s ORDER BY id DESC LIMIT 1",
				gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
				$row['user_id'],
				$row['ip'],
				$row['type'],
				$row['message']
			)
		);
		if ( $same ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET hits = hits + 1, time = %s WHERE id = %d", $now, $same ) );
		} else {
			$wpdb->insert( $table, array( 'time' => $now ) + $row );
		}
		// phpcs:enable
		$wpdb->last_error = $previous;
		$wpdb->suppress_errors( $suppressed );
	}

	/**
	 * Daily cleanup.
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Delete old rows.
	 */
	public function cleanup() {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return;
		}
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE time < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) Palec_Settings::get( 'history_days', 90 ) ) ) );
		$limit = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table ORDER BY id DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) );
		if ( $limit ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id <= %d", $limit ) );
		}
		// phpcs:enable
	}

	/* -------------------------------------------------------------------------
	 * Events: login
	 * ---------------------------------------------------------------------- */

	/**
	 * Successful login.
	 *
	 * @param string       $login Login.
	 * @param WP_User|null $user  User.
	 */
	public function on_login( $login, $user = null ) {
		$user = $user instanceof WP_User ? $user : get_user_by( 'login', $login );
		$this->write( 'login', __( 'Uživatel se přihlásil', 'palec-b-complex' ), $user ? $user : null );
	}

	/**
	 * Failed login.
	 *
	 * @param string $login Login.
	 */
	public function on_login_failed( $login ) {
		/* translators: %s: login */
		$this->write( 'login', sprintf( __( 'Neúspěšné přihlášení, zadané jméno: %s', 'palec-b-complex' ), $login ) );
	}

	/**
	 * Logout.
	 *
	 * @param int $user_id User ID.
	 */
	public function on_logout( $user_id = 0 ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			$this->write( 'login', __( 'Uživatel se odhlásil', 'palec-b-complex' ), $user );
		}
	}

	/**
	 * A master account logged in as somebody else.
	 *
	 * @param int $master_id Master account.
	 * @param int $target_id Target account.
	 */
	public function on_login_as( $master_id, $target_id ) {
		$master = get_userdata( $master_id );
		/* translators: %s: login */
		$this->write( 'login', sprintf( __( 'Přepnutí do účtu %s', 'palec-b-complex' ), $this->login( $target_id ) ), $master ? $master : null );
	}

	/* -------------------------------------------------------------------------
	 * Events: content
	 * ---------------------------------------------------------------------- */

	/**
	 * Whether changes of the post are recorded. Orders and data stored by plugins
	 * on behalf of visitors (form messages…) are not.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private function is_tracked( $post ) {
		$type = get_post_type_object( $post->post_type );
		return $type && $type->show_ui
			&& ! in_array( $post->post_type, array( 'attachment', 'shop_order', 'shop_order_refund', 'customize_changeset', 'user_request' ), true )
			&& ( is_user_logged_in() || $type->public );
	}

	/**
	 * Name of a post for the message.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private function post_label( $post ) {
		$type  = get_post_type_object( $post->post_type );
		$title = '' !== $post->post_title ? $post->post_title : __( 'bez názvu', 'palec-b-complex' );
		return sprintf( '%s „%s“ (ID %d)', $type ? $type->labels->singular_name : $post->post_type, $title, $post->ID );
	}

	/**
	 * Post created, published, trashed…
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public function on_post_status( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || in_array( $new_status, array( 'auto-draft', 'inherit' ), true ) || ! $this->is_tracked( $post ) ) {
			return;
		}
		$is_new = in_array( $old_status, array( 'new', 'auto-draft' ), true );
		if ( 'trash' === $new_status ) {
			$text = __( 'Přesunuto do koše', 'palec-b-complex' );
		} elseif ( 'trash' === $old_status ) {
			$text = __( 'Obnoveno z koše', 'palec-b-complex' );
		} elseif ( 'publish' === $new_status ) {
			$text = __( 'Zveřejněno', 'palec-b-complex' );
		} elseif ( $is_new ) {
			$text = __( 'Vytvořeno', 'palec-b-complex' );
		} else {
			$object = get_post_status_object( $new_status );
			/* translators: %s: status */
			$text = sprintf( __( 'Změna stavu na „%s“', 'palec-b-complex' ), $object ? $object->label : $new_status );
		}
		$this->write( 'content', $text . ': ' . $this->post_label( $post ) );
	}

	/**
	 * Post edited without a change of status.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after   After.
	 * @param WP_Post $before  Before.
	 */
	public function on_post_updated( $post_id, $after, $before ) {
		if ( $after->post_status !== $before->post_status || 'auto-draft' === $after->post_status || ! $this->is_tracked( $after ) ) {
			return;
		}
		$fields  = array(
			'post_title'    => __( 'název', 'palec-b-complex' ),
			'post_content'  => __( 'obsah', 'palec-b-complex' ),
			'post_excerpt'  => __( 'perex', 'palec-b-complex' ),
			'post_name'     => __( 'adresa', 'palec-b-complex' ),
			'post_parent'   => __( 'nadřazená stránka', 'palec-b-complex' ),
			'post_author'   => __( 'autor', 'palec-b-complex' ),
			'post_password' => __( 'heslo stránky', 'palec-b-complex' ),
		);
		$changed = array();
		foreach ( $fields as $field => $label ) {
			if ( (string) $after->$field !== (string) $before->$field ) {
				$changed[] = $label;
			}
		}
		$this->write( 'content', __( 'Upraveno', 'palec-b-complex' ) . ': ' . $this->post_label( $after ) . ( $changed ? ' – ' . implode( ', ', $changed ) : '' ) );
	}

	/**
	 * Post deleted for good.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_post_deleted( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'auto-draft' !== $post->post_status && $this->is_tracked( $post ) ) {
			$this->write( 'content', __( 'Trvale smazáno', 'palec-b-complex' ) . ': ' . $this->post_label( $post ) );
		}
	}

	/**
	 * File uploaded.
	 *
	 * @param int $id Attachment ID.
	 */
	public function on_attachment_added( $id ) {
		/* translators: %s: file */
		$this->write( 'content', sprintf( __( 'Nahrán soubor %s', 'palec-b-complex' ), wp_basename( (string) get_attached_file( $id ) ) ) );
	}

	/**
	 * File deleted.
	 *
	 * @param int $id Attachment ID.
	 */
	public function on_attachment_deleted( $id ) {
		/* translators: %s: file */
		$this->write( 'content', sprintf( __( 'Smazán soubor %s', 'palec-b-complex' ), wp_basename( (string) get_attached_file( $id ) ) ) );
	}

	/**
	 * Menu saved.
	 *
	 * @param int $menu_id Menu ID.
	 */
	public function on_menu_updated( $menu_id ) {
		$menu = wp_get_nav_menu_object( $menu_id );
		/* translators: %s: menu */
		$this->write( 'content', sprintf( __( 'Upraveno menu „%s“', 'palec-b-complex' ), $menu ? $menu->name : $menu_id ) );
	}

	/**
	 * Manual order changed.
	 *
	 * @param string $type Post type.
	 */
	public function on_order_saved( $type ) {
		$object = get_post_type_object( $type );
		/* translators: %s: post type */
		$this->write( 'content', sprintf( __( 'Změněno pořadí: %s', 'palec-b-complex' ), $object ? $object->labels->name : $type ) );
	}

	/* -------------------------------------------------------------------------
	 * Events: users
	 * ---------------------------------------------------------------------- */

	/**
	 * Login of a user.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function login( $user_id ) {
		$user = get_userdata( $user_id );
		return $user ? $user->user_login : '#' . (int) $user_id;
	}

	/**
	 * User created.
	 *
	 * @param int $user_id User ID.
	 */
	public function on_user_created( $user_id ) {
		$user = get_userdata( $user_id );
		/* translators: 1: login, 2: roles */
		$this->write( 'users', sprintf( __( 'Vytvořen uživatel %1$s (role: %2$s)', 'palec-b-complex' ), $this->login( $user_id ), $user ? implode( ', ', $user->roles ) : '' ) );
	}

	/**
	 * User deleted.
	 *
	 * @param int          $user_id  User ID.
	 * @param int|null     $reassign New owner of the posts.
	 * @param WP_User|null $user     Deleted user.
	 */
	public function on_user_deleted( $user_id, $reassign = null, $user = null ) {
		/* translators: %s: login */
		$this->write( 'users', sprintf( __( 'Smazán uživatel %s', 'palec-b-complex' ), $user ? $user->user_login : '#' . (int) $user_id ) );
	}

	/**
	 * Role changed.
	 *
	 * @param int      $user_id   User ID.
	 * @param string   $role      New role.
	 * @param string[] $old_roles Old roles.
	 */
	public function on_role_changed( $user_id, $role, $old_roles ) {
		if ( $old_roles && array( $role ) !== array_values( $old_roles ) ) {
			/* translators: 1: login, 2: old roles, 3: new role */
			$this->write( 'users', sprintf( __( 'Změna role uživatele %1$s: %2$s → %3$s', 'palec-b-complex' ), $this->login( $user_id ), implode( ', ', $old_roles ), $role ) );
		}
	}

	/**
	 * E-mail or password changed.
	 *
	 * @param int     $user_id User ID.
	 * @param WP_User $old     Old data.
	 */
	public function on_profile_updated( $user_id, $old ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		if ( $user->user_pass !== $old->user_pass ) {
			/* translators: %s: login */
			$this->write( 'users', sprintf( __( 'Změněno heslo uživatele %s', 'palec-b-complex' ), $user->user_login ) );
		}
		if ( $user->user_email !== $old->user_email ) {
			/* translators: 1: login, 2: old e-mail, 3: new e-mail */
			$this->write( 'users', sprintf( __( 'Změněn e-mail uživatele %1$s: %2$s → %3$s', 'palec-b-complex' ), $user->user_login, $old->user_email, $user->user_email ) );
		}
	}

	/* -------------------------------------------------------------------------
	 * Events: plugins, themes, settings, mail
	 * ---------------------------------------------------------------------- */

	/**
	 * Plugin name with version.
	 *
	 * @param string $file Plugin file.
	 * @return string
	 */
	private function plugin_label( $file ) {
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( ! is_readable( $path ) ) {
			return $file;
		}
		$data = get_file_data(
			$path,
			array(
				'name'    => 'Plugin Name',
				'version' => 'Version',
			)
		);
		return trim( ( $data['name'] ? $data['name'] : $file ) . ' ' . $data['version'] );
	}

	/**
	 * Plugin activated.
	 *
	 * @param string $file Plugin file.
	 */
	public function on_plugin_activated( $file ) {
		/* translators: %s: plugin */
		$this->write( 'system', sprintf( __( 'Zapnut plugin %s', 'palec-b-complex' ), $this->plugin_label( $file ) ) );
	}

	/**
	 * Plugin deactivated.
	 *
	 * @param string $file Plugin file.
	 */
	public function on_plugin_deactivated( $file ) {
		/* translators: %s: plugin */
		$this->write( 'system', sprintf( __( 'Vypnut plugin %s', 'palec-b-complex' ), $this->plugin_label( $file ) ) );
	}

	/**
	 * Plugin is being deleted.
	 *
	 * @param string $file Plugin file.
	 */
	public function on_plugin_deleted( $file ) {
		/* translators: %s: plugin */
		$this->write( 'system', sprintf( __( 'Smazán plugin %s', 'palec-b-complex' ), $this->plugin_label( $file ) ) );
	}

	/**
	 * Theme switched.
	 *
	 * @param string $name Theme name.
	 */
	public function on_theme_switched( $name ) {
		/* translators: %s: theme */
		$this->write( 'system', sprintf( __( 'Zapnuta šablona %s', 'palec-b-complex' ), $name ) );
	}

	/**
	 * Installation or update finished.
	 *
	 * @param WP_Upgrader $upgrader Upgrader.
	 * @param array       $info     What was done.
	 */
	public function on_upgrade( $upgrader, $info ) {
		$type   = isset( $info['type'] ) ? $info['type'] : '';
		$action = isset( $info['action'] ) ? $info['action'] : '';

		if ( 'core' === $type ) {
			$this->write( 'system', __( 'Aktualizován WordPress', 'palec-b-complex' ) );
			return;
		}
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return;
		}

		$names = array();
		if ( 'install' === $action ) {
			$data    = isset( $upgrader->new_plugin_data ) ? $upgrader->new_plugin_data : ( isset( $upgrader->new_theme_data ) ? $upgrader->new_theme_data : array() );
			$names[] = trim( ( isset( $data['Name'] ) ? $data['Name'] : '?' ) . ' ' . ( isset( $data['Version'] ) ? $data['Version'] : '' ) );
		} else {
			foreach ( array( 'plugin', 'theme' ) as $key ) {
				$items = isset( $info[ $key . 's' ] ) ? (array) $info[ $key . 's' ] : array();
				if ( isset( $info[ $key ] ) ) {
					$items[] = $info[ $key ];
				}
				foreach ( $items as $item ) {
					$names[] = 'plugin' === $key ? $this->plugin_label( $item ) : $item;
				}
			}
		}
		$text = 'install' === $action
			? ( 'plugin' === $type ? __( 'Nainstalován plugin', 'palec-b-complex' ) : __( 'Nainstalována šablona', 'palec-b-complex' ) )
			: ( 'plugin' === $type ? __( 'Aktualizován plugin', 'palec-b-complex' ) : __( 'Aktualizována šablona', 'palec-b-complex' ) );
		foreach ( array_unique( $names ) as $name ) {
			$this->write( 'system', $text . ' ' . $name );
		}
	}

	/**
	 * Important settings changed. Values of the B-Complex settings are not recorded,
	 * there are keys among them.
	 *
	 * @param string $option Option.
	 * @param mixed  $old    Old value.
	 * @param mixed  $new    New value.
	 */
	public function on_option_updated( $option, $old, $new ) {
		if ( Palec_Settings::OPTION_KEY === $option ) {
			$flat    = static function ( $value ) {
				$value = is_array( $value ) ? $value : array();
				return $value + ( isset( $value['modules'] ) ? (array) $value['modules'] : array() );
			};
			$old     = $flat( $old );
			$changed = array();
			foreach ( $flat( $new ) as $key => $value ) {
				if ( 'modules' !== $key && array_key_exists( $key, $old ) && $old[ $key ] !== $value ) {
					$changed[] = $key;
				}
			}
			$this->write( 'options', __( 'Změněno nastavení B-Complexu', 'palec-b-complex' ) . ( $changed ? ': ' . implode( ', ', $changed ) : '' ) );
		} elseif ( 'palec_b_complex_snippets' === $option ) {
			$this->write( 'options', __( 'Změněny vlastní kódy', 'palec-b-complex' ) );
		} elseif ( in_array( $option, self::OPTIONS, true ) && is_scalar( $old ) && is_scalar( $new ) ) {
			/* translators: 1: setting, 2: old value, 3: new value */
			$this->write( 'options', sprintf( __( 'Změněno nastavení %1$s: „%2$s“ → „%3$s“', 'palec-b-complex' ), $option, $old, $new ) );
		}
	}

	/**
	 * Message could not be sent.
	 *
	 * @param WP_Error $error Error.
	 */
	public function on_mail_failed( $error ) {
		$data = $error->get_error_data();
		/* translators: 1: subject, 2: error */
		$this->write( 'mail', sprintf( __( 'E-mail „%1$s“ se nepodařilo odeslat: %2$s', 'palec-b-complex' ), isset( $data['subject'] ) ? $data['subject'] : '', $error->get_error_message() ) );
	}

	/* -------------------------------------------------------------------------
	 * Page
	 * ---------------------------------------------------------------------- */

	/**
	 * Page reached through a tab of the B-Complex settings.
	 */
	public function register_menu() {
		if ( Palec_Settings::current_user_can_manage() ) {
			$title = __( 'Historie změn', 'palec-b-complex' );
			add_options_page( $title, $title, 'manage_options', self::PAGE_SLUG, array( $this, 'render_page' ) );
		}
	}

	/**
	 * Hide the menu item. Removed only here: earlier, WordPress would refuse access.
	 */
	public function hide_menu_item() {
		remove_submenu_page( 'options-general.php', self::PAGE_SLUG );
	}

	/**
	 * Highlight B-Complex in the menu.
	 *
	 * @param string|null $file Submenu file.
	 * @return string|null
	 */
	public function highlight_menu( $file ) {
		return isset( $GLOBALS['plugin_page'] ) && self::PAGE_SLUG === $GLOBALS['plugin_page'] ? 'palec-b-complex' : $file;
	}

	/**
	 * List of events.
	 */
	public function render_page() {
		global $wpdb;
		if ( ! Palec_Settings::current_user_can_manage() ) {
			return;
		}
		self::maybe_install();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters only.
		$type   = isset( $_GET['typ'] ) ? sanitize_key( wp_unslash( $_GET['typ'] ) ) : '';
		$search = isset( $_GET['hledat'] ) ? sanitize_text_field( wp_unslash( $_GET['hledat'] ) ) : '';
		$page   = isset( $_GET['strana'] ) ? max( 1, absint( $_GET['strana'] ) ) : 1;
		// phpcs:enable
		$groups = self::groups();

		$where = '1 = 1';
		if ( isset( $groups[ $type ] ) ) {
			$where .= $wpdb->prepare( ' AND type = %s', $type );
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND ( message LIKE %s OR user_login LIKE %s OR ip LIKE %s )', $like, $like, $like );
		}
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- own table, conditions are prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
		$rows  = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY time DESC, id DESC" . $wpdb->prepare( ' LIMIT %d OFFSET %d', self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) );
		// phpcs:enable
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Palec.net B-Complex', 'palec-b-complex' ); ?></h1><hr class="wp-header-end">
			<?php Palec_Admin::render_nav( 'history' ); ?>
			<h2><?php esc_html_e( 'Historie změn', 'palec-b-complex' ); ?></h2>
			<p class="description">
				<?php
				/* translators: %d: days */
				echo esc_html( sprintf( __( 'Kdo a kdy se přihlásil a co na webu změnil. Záznamy se mažou po %d dnech, dobu změníte na kartě Dozor a e-mail.', 'palec-b-complex' ), (int) Palec_Settings::get( 'history_days', 90 ) ) );
				?>
			</p>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<p>
					<label class="screen-reader-text" for="palec_history_type"><?php esc_html_e( 'Druh', 'palec-b-complex' ); ?></label>
					<select name="typ" id="palec_history_type">
						<option value=""><?php esc_html_e( 'Všechny druhy', 'palec-b-complex' ); ?></option>
						<?php foreach ( $groups as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $type, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="screen-reader-text" for="palec_history_search"><?php esc_html_e( 'Hledat', 'palec-b-complex' ); ?></label>
					<input type="search" name="hledat" id="palec_history_search" class="regular-text" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'text, uživatel nebo IP adresa', 'palec-b-complex' ); ?>" />
					<button class="button"><?php esc_html_e( 'Filtrovat', 'palec-b-complex' ); ?></button>
				</p>
			</form>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Kdy', 'palec-b-complex' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kdo', 'palec-b-complex' ); ?></th>
					<th scope="col"><?php esc_html_e( 'IP adresa', 'palec-b-complex' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Co se stalo', 'palec-b-complex' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'j. n. Y H:i', strtotime( $row->time . ' UTC' ) ) ); ?></td>
						<td><?php echo esc_html( '' !== $row->user_login ? $row->user_login : __( 'nepřihlášený', 'palec-b-complex' ) ); ?></td>
						<td><?php echo esc_html( $row->ip ); ?></td>
						<td>
							<?php echo esc_html( $row->message ); ?>
							<?php if ( $row->hits > 1 ) : ?>
								<strong>(<?php echo (int) $row->hits; ?>×)</strong>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'Zatím tu nic není.', 'palec-b-complex' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'base'     => add_query_arg( 'strana', '%#%', $url ),
							'format'   => '',
							'current'  => $page,
							'total'    => (int) ceil( $total / self::PER_PAGE ),
							'add_args' => array_filter(
								array(
									'typ'    => $type,
									'hledat' => rawurlencode( $search ),
								)
							),
						)
					)
				);
				?>
			</div></div>
		</div>
		<?php
	}
}
