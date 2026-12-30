<?php
/**
 * Own profile picture from the media library (replaces One User Avatar and similar plugins).
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Avatar module.
 */
class Palec_Avatar {

	const META = 'palec_avatar';

	/**
	 * Hook registrations.
	 */
	public function __construct() {
		add_filter( 'pre_get_avatar_data', array( $this, 'filter_avatar' ), 10, 2 );
		add_action( 'show_user_profile', array( $this, 'render_field' ) );
		add_action( 'edit_user_profile', array( $this, 'render_field' ) );
		add_action( 'personal_options_update', array( $this, 'save_field' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_field' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Picture of a user. Until one is chosen here, the one from One User Avatar
	 * (formerly WP User Avatar) is used. A stored 0 means "none".
	 *
	 * @param int $user_id User ID.
	 * @return int Attachment ID or 0.
	 */
	private function get( $user_id ) {
		global $wpdb;
		$id = get_user_meta( $user_id, self::META, true );
		if ( '' === $id ) {
			$id = get_user_meta( $user_id, $wpdb->get_blog_prefix() . 'user_avatar', true );
		}
		return absint( $id );
	}

	/**
	 * User behind the various arguments of get_avatar().
	 *
	 * @param mixed $who User ID, e-mail, user, post or comment.
	 * @return int
	 */
	private function user_id( $who ) {
		if ( is_numeric( $who ) ) {
			return absint( $who );
		}
		if ( $who instanceof WP_User ) {
			return (int) $who->ID;
		}
		if ( $who instanceof WP_Post ) {
			return (int) $who->post_author;
		}
		if ( $who instanceof WP_Comment ) {
			return (int) $who->user_id;
		}
		$user = is_string( $who ) && is_email( $who ) ? get_user_by( 'email', $who ) : false;
		return $user ? (int) $user->ID : 0;
	}

	/**
	 * Use the picture instead of Gravatar.
	 *
	 * @param array $args Avatar data.
	 * @param mixed $who  User ID, e-mail, user, post or comment.
	 * @return array
	 */
	public function filter_avatar( $args, $who ) {
		if ( ! empty( $args['force_default'] ) || ! empty( $args['url'] ) ) {
			return $args;
		}
		$user_id = $this->user_id( $who );
		$image   = $user_id ? $this->get( $user_id ) : 0;
		$url     = $image ? wp_get_attachment_image_url( $image, array( (int) $args['size'], (int) $args['size'] ) ) : false;
		if ( $url ) {
			$args['url']          = $url;
			$args['found_avatar'] = true;
		}
		return $args;
	}

	/**
	 * Media library on the profile page.
	 *
	 * @param string $hook Admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script(
			'media-editor',
			'jQuery(function($){
				var input=$("#palec_avatar"),image=$("#palec_avatar_image"),remove=$("#palec_avatar_remove"),frame;
				function set(id,url){input.val(id);image.attr("src",url||"").toggle(!!url);remove.toggle(!!url);}
				$("#palec_avatar_choose").on("click",function(){
					if(!frame){
						frame=wp.media({title:' . wp_json_encode( __( 'Profilový obrázek', 'palec-b-complex' ) ) . ',library:{type:"image"},multiple:false});
						frame.on("select",function(){var f=frame.state().get("selection").first().toJSON();set(f.id,(f.sizes&&f.sizes.thumbnail||f).url);});
					}
					frame.open();
				});
				remove.on("click",function(){set(0,"");});
			});'
		);
		wp_add_inline_style( 'media-views', '#palec_avatar_image{display:block;width:96px;height:96px;object-fit:cover;border-radius:50%;margin-bottom:10px}' );
	}

	/**
	 * Field in the user profile.
	 *
	 * @param WP_User $user User.
	 */
	public function render_field( $user ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$id  = $this->get( $user->ID );
		$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		?>
		<h2><?php esc_html_e( 'Vlastní profilový obrázek', 'palec-b-complex' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Obrázek', 'palec-b-complex' ); ?></th>
				<td>
					<img id="palec_avatar_image" src="<?php echo esc_url( (string) $url ); ?>" alt="" <?php echo $url ? '' : 'style="display:none"'; ?> />
					<input type="hidden" id="palec_avatar" name="palec_avatar" value="<?php echo esc_attr( (string) $id ); ?>" />
					<button type="button" class="button" id="palec_avatar_choose"><?php esc_html_e( 'Vybrat z médií', 'palec-b-complex' ); ?></button>
					<button type="button" class="button" id="palec_avatar_remove" <?php echo $url ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Odebrat', 'palec-b-complex' ); ?></button>
					<p class="description"><?php esc_html_e( 'Zobrazí se místo Gravataru. Ideální je čtvercová fotka. Uloží se tlačítkem dole na stránce.', 'palec-b-complex' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the field. WordPress has already verified the nonce of the profile form.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_field( $user_id ) {
		if ( ! isset( $_POST['palec_avatar'] ) || ! current_user_can( 'edit_user', $user_id ) || ! current_user_can( 'upload_files' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$id = absint( $_POST['palec_avatar'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $id !== $this->get( $user_id ) ) {
			update_user_meta( $user_id, self::META, $id && wp_attachment_is_image( $id ) ? $id : 0 );
		}
	}
}
