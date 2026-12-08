<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Meta box on the course edit screen: which moderators may read/edit this course in the app. */
class Course_Access_Admin {

	public static function init() {
		add_action( 'add_meta_boxes_' . Courses::POST_TYPE, array( self::class, 'add_box' ) );
		add_action( 'save_post_' . Courses::POST_TYPE, array( self::class, 'save' ), 10, 2 );
	}

	public static function add_box() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return; // Only administrators can grant access.
		}
		add_meta_box( 'teach_app_moderators', 'App access: moderators', array( self::class, 'render' ), Courses::POST_TYPE, 'side', 'default' );
	}

	public static function render( \WP_Post $post ) {
		$slugs = Access::moderator_role_slugs();
		$users = $slugs ? get_users( array( 'role__in' => $slugs, 'orderby' => 'display_name', 'number' => 500 ) ) : array();
		wp_nonce_field( 'teach_app_moderators_' . $post->ID, 'teach_app_moderators_nonce' );
		echo '<p class="description">Moderators ticked here can read and edit this course in the TEACH app. Administrators always have access; instructors have access to their own courses.</p>';
		if ( ! $users ) {
			echo '<p><em>No user has the Course Moderator role yet.</em></p>';
			return;
		}
		echo '<div style="max-height:220px;overflow:auto">';
		foreach ( $users as $user ) {
			printf(
				'<label style="display:block;margin:2px 0"><input type="checkbox" name="teach_app_moderators[]" value="%d" %s> %s</label>',
				(int) $user->ID,
				checked( Access::is_granted( $post->ID, $user->ID ), true, false ),
				esc_html( $user->display_name )
			);
		}
		echo '</div>';
	}

	public static function save( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['teach_app_moderators_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['teach_app_moderators_nonce'] ) ), 'teach_app_moderators_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || Courses::POST_TYPE !== $post->post_type ) {
			return;
		}
		$ids   = isset( $_POST['teach_app_moderators'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['teach_app_moderators'] ) ) : array();
		$valid = array();
		foreach ( $ids as $id ) { // Only real moderators can be granted.
			$u = get_userdata( $id );
			if ( $u && array_intersect( (array) $u->roles, Access::moderator_role_slugs() ) ) {
				$valid[] = $id;
			}
		}
		Access::set_granted( $post_id, $valid );
	}
}
