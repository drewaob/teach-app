<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** wp-admin (English): send announcements to the app, and chat settings. Administrators only. */
class Announcements_Admin {

	public static function init() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_teach_app_announce', array( self::class, 'handle_announce' ) );
		add_action( 'admin_post_teach_app_chat_settings', array( self::class, 'handle_settings' ) );
	}

	public static function menu() {
		add_menu_page( 'TEACH app', 'TEACH app', 'manage_options', 'teach-app-announce', array( self::class, 'render' ), 'dashicons-megaphone', 58 );
	}

	private static function audience_users( $aud ) {
		if ( 0 === strpos( $aud, 'course:' ) ) {
			global $wpdb;
			$cid = (int) substr( $aud, 7 );
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->prefix}learnpress_user_items WHERE item_type = 'lp_course' AND item_id = %d", $cid ) ) ); // phpcs:ignore WordPress.DB
		}
		return array_map( 'intval', get_users( array( 'fields' => 'ID', 'number' => 20000 ) ) );
	}

	public static function handle_announce() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'teach_app_announce' ) ) {
			wp_die( 'Not allowed.' );
		}
		$f = static function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$title = array( 'en' => $f( 'title_en' ), 'fr' => $f( 'title_fr' ), 'ar' => $f( 'title_ar' ) );
		$body  = array( 'en' => $f( 'body_en' ), 'fr' => $f( 'body_fr' ), 'ar' => $f( 'body_ar' ) );
		$aud   = isset( $_POST['audience'] ) ? sanitize_text_field( wp_unslash( $_POST['audience'] ) ) : 'all';
		if ( '' === $title['en'] || '' === $body['en'] ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'teach-app-announce', 'sent' => 'missing' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		global $wpdb;
		$wpdb->insert( Db::t( 'announcements' ), array( 'title' => wp_json_encode( $title ), 'body' => wp_json_encode( $body ), 'audience' => $aud, 'created_by' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
		$n = Notifications::broadcast( self::audience_users( $aud ), 'announcements', 'announcement', array( 'title' => $title, 'body' => $body ), array( 'screen' => 'notifications' ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'teach-app-announce', 'sent' => $n ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_settings() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'teach_app_chat_settings' ) ) {
			wp_die( 'Not allowed.' );
		}
		$policy = isset( $_POST['policy'] ) && 'everyone' === $_POST['policy'] ? 'everyone' : 'classmates';
		$groups = isset( $_POST['students_groups'] ) && 'no' === $_POST['students_groups'] ? 'no' : 'yes';
		$origins = isset( $_POST['cors_origins'] ) ? implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', sanitize_textarea_field( wp_unslash( $_POST['cors_origins'] ) ), -1, PREG_SPLIT_NO_EMPTY ) ) ) ) : '';
		update_option( 'teach_app_cors_origins', $origins );
		update_option( Chat::OPT_POLICY, $policy );
		update_option( Chat::OPT_GROUPS, $groups );
		wp_safe_redirect( add_query_arg( array( 'page' => 'teach-app-announce', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$courses = get_posts( array( 'post_type' => 'lp_course', 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC' ) );
		echo '<div class="wrap"><h1>TEACH app</h1>';
		if ( isset( $_GET['sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo 'missing' === $_GET['sent'] ? '<div class="notice notice-error"><p>English title and message are required.</p></div>' : '<div class="notice notice-success"><p>Announcement sent to ' . (int) $_GET['sent'] . ' people.</p></div>'; // phpcs:ignore
		}
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
		}
		echo '<h2>Send an announcement</h2><p>Appears in the app notification centre and as a push notification. English is required; French and Arabic are used for people whose app is in that language.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="teach_app_announce">';
		wp_nonce_field( 'teach_app_announce' );
		foreach ( array( 'en' => 'English', 'fr' => 'French', 'ar' => 'Arabic' ) as $l => $name ) {
			printf( '<p><strong>%1$s</strong><br><input type="text" name="title_%2$s" class="regular-text" maxlength="120" placeholder="Title (%1$s)"%4$s><br><textarea name="body_%2$s" rows="3" class="large-text" maxlength="400" placeholder="Message (%1$s)"%5$s></textarea></p>', esc_html( $name ), esc_attr( $l ), '', 'ar' === $l ? ' dir="rtl"' : '', 'ar' === $l ? ' dir="rtl"' : '' );
		}
		echo '<p><label><strong>Audience</strong><br><select name="audience"><option value="all">Everyone with an account</option>';
		foreach ( $courses as $c ) {
			printf( '<option value="course:%d">Students of: %s</option>', $c->ID, esc_html( Courses::plain( get_the_title( $c ) ) ) );
		}
		echo '</select></label></p><p><button class="button button-primary">Send</button></p></form>';
		echo '<hr><h2>Chat settings</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="teach_app_chat_settings">';
		wp_nonce_field( 'teach_app_chat_settings' );
		$pol = get_option( Chat::OPT_POLICY, 'classmates' );
		$grp = get_option( Chat::OPT_GROUPS, 'yes' );
		echo '<p><strong>Who can a student message?</strong><br><label><input type="radio" name="policy" value="classmates"' . checked( $pol, 'classmates', false ) . '> Classmates (same course) and staff</label><br><label><input type="radio" name="policy" value="everyone"' . checked( $pol, 'everyone', false ) . '> Every member</label></p>';
		echo '<p><strong>Can students create groups?</strong><br><label><input type="radio" name="students_groups" value="yes"' . checked( $grp, 'yes', false ) . '> Yes</label> <label><input type="radio" name="students_groups" value="no"' . checked( $grp, 'no', false ) . '> No, staff only</label></p>';
		echo '<p><strong>Web preview origins (CORS)</strong><br><textarea name="cors_origins" rows="3" cols="50" placeholder="https://drewaob.github.io">' . esc_textarea( (string) get_option( 'teach_app_cors_origins', '' ) ) . '</textarea><br><span class="description">One origin per line. Leave empty to disable browser access. Only used for the web version of the app.</span></p>';
		echo '<p><button class="button button-primary">Save settings</button></p></form></div>';
	}
}
