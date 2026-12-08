<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Own profile: edit, avatar, password, grades, certificates, account deletion. Every route acts on the current user only. */
class Profile {

	const AVATAR_META = 'teach_app_avatar';

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_filter( 'pre_get_avatar_data', array( self::class, 'avatar_data' ), 10, 2 );
	}

	public static function register_routes() {
		$ns   = TEACH_APP_API_NAMESPACE;
		$auth = 'is_user_logged_in';
		register_rest_route( $ns, '/me/profile', array(
			array( 'methods' => 'GET', 'callback' => array( self::class, 'get_profile' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( self::class, 'update_profile' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( $ns, '/me/avatar', array(
			array( 'methods' => 'POST', 'callback' => array( self::class, 'set_avatar' ), 'permission_callback' => $auth ),
			array( 'methods' => 'DELETE', 'callback' => array( self::class, 'remove_avatar' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( $ns, '/me/password', array( 'methods' => 'POST', 'callback' => array( self::class, 'change_password' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/me/delete', array( 'methods' => 'POST', 'callback' => array( self::class, 'delete_account' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/me/grades', array( 'methods' => 'GET', 'callback' => array( self::class, 'grades' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/me/certificates', array( 'methods' => 'GET', 'callback' => array( self::class, 'certificates' ), 'permission_callback' => $auth ) );
	}

	/** Our avatar wins over Gravatar everywhere get_avatar() is used. */
	public static function avatar_data( $args, $id_or_email ) {
		$uid = is_numeric( $id_or_email ) ? (int) $id_or_email : ( $id_or_email instanceof \WP_User ? $id_or_email->ID : 0 );
		if ( $uid ) {
			$att = (int) get_user_meta( $uid, self::AVATAR_META, true );
			$url = $att ? wp_get_attachment_image_url( $att, 'thumbnail' ) : '';
			if ( $url ) {
				$args['url']          = $url;
				$args['found_avatar'] = true;
			}
		}
		return $args;
	}

	private static function payload( \WP_User $u ) {
		return array(
			'id'           => (int) $u->ID,
			'first_name'   => (string) $u->first_name,
			'last_name'    => (string) $u->last_name,
			'display_name' => Courses::plain( $u->display_name ),
			'email'        => $u->user_email,
			'bio'          => (string) get_user_meta( $u->ID, 'description', true ),
			'avatar'       => get_avatar_url( $u->ID, array( 'size' => 160 ) ) ?: null,
			'has_avatar'   => (bool) get_user_meta( $u->ID, self::AVATAR_META, true ),
		);
	}

	public static function get_profile() {
		return rest_ensure_response( self::payload( wp_get_current_user() ) );
	}

	public static function update_profile( \WP_REST_Request $request ) {
		$u    = wp_get_current_user();
		$data = array( 'ID' => $u->ID );
		foreach ( array( 'first_name', 'last_name', 'display_name' ) as $f ) {
			if ( null !== $request->get_param( $f ) ) {
				$data[ $f ] = sanitize_text_field( mb_substr( (string) $request->get_param( $f ), 0, 80 ) );
			}
		}
		if ( isset( $data['display_name'] ) && '' === $data['display_name'] ) {
			return new \WP_Error( 'invalid', 'Display name is required.', array( 'status' => 400 ) );
		}
		if ( null !== $request->get_param( 'bio' ) ) {
			$data['description'] = sanitize_textarea_field( mb_substr( (string) $request->get_param( 'bio' ), 0, 1000 ) );
		}
		$email = $request->get_param( 'email' );
		if ( null !== $email && strtolower( trim( (string) $email ) ) !== strtolower( $u->user_email ) ) {
			// Changing the e-mail (a login / recovery identifier) requires the current password.
			if ( ! wp_check_password( (string) $request->get_param( 'current_password' ), $u->user_pass, $u->ID ) ) {
				return new \WP_Error( 'bad_password', 'Current password is required to change the e-mail.', array( 'status' => 403 ) );
			}
			$email = sanitize_email( (string) $email );
			if ( ! is_email( $email ) || ( email_exists( $email ) && email_exists( $email ) !== $u->ID ) ) {
				return new \WP_Error( 'invalid_email', 'This e-mail cannot be used.', array( 'status' => 400 ) );
			}
			$data['user_email'] = $email;
		}
		$res = wp_update_user( $data );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'update_failed', 'Could not update the profile.', array( 'status' => 400 ) );
		}
		$fresh = get_userdata( $u->ID );
		return rest_ensure_response( array( 'profile' => self::payload( $fresh ), 'user' => Auth::user_payload( $fresh ) ) );
	}

	public static function set_avatar( \WP_REST_Request $request ) {
		$raw = base64_decode( (string) $request->get_param( 'image' ), true );
		if ( false === $raw || strlen( $raw ) < 100 || strlen( $raw ) > 3 * MB_IN_BYTES ) {
			return new \WP_Error( 'invalid_image', 'Invalid image (max 3 MB).', array( 'status' => 400 ) );
		}
		$info = @getimagesizefromstring( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$exts = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' );
		if ( ! $info || ! isset( $exts[ $info[2] ] ) ) {
			return new \WP_Error( 'invalid_image', 'Use a JPEG, PNG or WebP image.', array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$uid    = get_current_user_id();
		$upload = wp_upload_bits( 'teach-avatar-' . $uid . '-' . wp_generate_password( 8, false ) . '.' . $exts[ $info[2] ], null, $raw );
		if ( ! empty( $upload['error'] ) ) {
			return new \WP_Error( 'upload_failed', 'Upload failed.', array( 'status' => 500 ) );
		}
		$att = wp_insert_attachment( array( 'post_mime_type' => $info['mime'], 'post_title' => 'Avatar ' . $uid, 'post_status' => 'inherit' ), $upload['file'] );
		if ( ! $att || is_wp_error( $att ) ) {
			return new \WP_Error( 'upload_failed', 'Upload failed.', array( 'status' => 500 ) );
		}
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $upload['file'] ) );
		$old = (int) get_user_meta( $uid, self::AVATAR_META, true );
		update_user_meta( $uid, self::AVATAR_META, $att );
		if ( $old ) {
			wp_delete_attachment( $old, true );
		}
		return rest_ensure_response( self::payload( get_userdata( $uid ) ) );
	}

	public static function remove_avatar() {
		$uid = get_current_user_id();
		$old = (int) get_user_meta( $uid, self::AVATAR_META, true );
		delete_user_meta( $uid, self::AVATAR_META );
		if ( $old ) {
			wp_delete_attachment( $old, true );
		}
		return rest_ensure_response( self::payload( get_userdata( $uid ) ) );
	}

	public static function change_password( \WP_REST_Request $request ) {
		$u   = wp_get_current_user();
		if ( Rate_Limiter::is_blocked( 'pwchange', (string) $u->ID, 5 ) ) {
			return new \WP_Error( 'rate_limited', 'Too many attempts.', array( 'status' => 429 ) );
		}
		if ( ! wp_check_password( (string) $request->get_param( 'current_password' ), $u->user_pass, $u->ID ) ) {
			Rate_Limiter::hit( 'pwchange', (string) $u->ID, 15 * MINUTE_IN_SECONDS );
			return new \WP_Error( 'bad_password', 'Current password is incorrect.', array( 'status' => 403 ) );
		}
		$new = (string) $request->get_param( 'new_password' );
		if ( strlen( $new ) < 10 ) {
			return new \WP_Error( 'weak_password', 'Use at least 10 characters.', array( 'status' => 400 ) );
		}
		wp_set_password( $new, $u->ID ); // Bumps the token version through Auth::maybe_revoke_on_password_change.
		Auth::revoke_all( $u->ID );
		$fresh  = get_userdata( $u->ID );
		$device = sanitize_text_field( (string) $request->get_param( 'device' ) );
		return rest_ensure_response( Auth::session_response( $fresh, $device ) );
	}

	public static function delete_account( \WP_REST_Request $request ) {
		$u = wp_get_current_user();
		if ( user_can( $u, 'manage_options' ) || user_can( $u, 'edit_others_posts' ) ) {
			return new \WP_Error( 'forbidden', 'Staff accounts must be removed by an administrator.', array( 'status' => 403 ) );
		}
		if ( Rate_Limiter::is_blocked( 'pwchange', (string) $u->ID, 5 ) ) {
			return new \WP_Error( 'rate_limited', 'Too many attempts.', array( 'status' => 429 ) );
		}
		if ( ! wp_check_password( (string) $request->get_param( 'password' ), $u->user_pass, $u->ID ) ) {
			Rate_Limiter::hit( 'pwchange', (string) $u->ID, 15 * MINUTE_IN_SECONDS );
			return new \WP_Error( 'bad_password', 'Password is incorrect.', array( 'status' => 403 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		Auth::revoke_all( $u->ID );
		wp_delete_user( $u->ID );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/** Latest LearnPress course rows of the user. */
	private static function course_rows( $uid ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ui.item_id, ui.status, ui.graduation, ui.start_time, ui.end_time FROM {$wpdb->prefix}learnpress_user_items ui
			 JOIN ( SELECT item_id, MAX(user_item_id) AS m FROM {$wpdb->prefix}learnpress_user_items WHERE user_id = %d AND item_type = 'lp_course' GROUP BY item_id ) x ON x.m = ui.user_item_id
			 ORDER BY ui.start_time DESC",
			$uid
		) );
	}

	public static function grades() {
		$uid = get_current_user_id();
		$out = array();
		$att = get_user_meta( $uid, Quizzes::META_ATTEMPTS, true );
		$att = is_array( $att ) ? $att : array();
		foreach ( self::course_rows( $uid ) as $r ) {
			$cid  = (int) $r->item_id;
			$post = get_post( $cid );
			if ( ! Courses::is_live( $post ) ) {
				continue;
			}
			$items = Lessons::ordered_items( $cid );
			$done  = Lessons::completed_ids( $cid, $uid );
			$quiz  = array();
			foreach ( $items as $it ) {
				if ( 'quiz' !== $it['type'] ) {
					continue;
				}
				$tries = $att[ $it['id'] ] ?? array();
				$best  = $tries ? max( array_map( static function ( $a ) {
					return (int) $a['percent'];
				}, $tries ) ) : null;
				$quiz[] = array( 'id' => $it['id'], 'title' => Courses::plain( get_the_title( $it['id'] ) ), 'attempts' => count( $tries ), 'best_percent' => $best, 'completed' => isset( $done[ $it['id'] ] ) );
			}
			$out[] = array(
				'course_id' => $cid,
				'title'     => Courses::plain( get_the_title( $post ) ),
				'status'    => (string) $r->status,
				'result'    => (string) $r->graduation, // passed / failed / in-progress (LearnPress).
				'progress'  => Lessons::progress( $items, $done ),
				'started'   => $r->start_time,
				'finished'  => $r->end_time && '0000-00-00 00:00:00' !== $r->end_time ? $r->end_time : null,
				'quizzes'   => $quiz,
			);
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	public static function certificates() {
		$uid = get_current_user_id();
		$out = array();
		foreach ( self::course_rows( $uid ) as $r ) {
			if ( ! in_array( $r->status, array( 'finished', 'completed' ), true ) || 'failed' === $r->graduation ) {
				continue;
			}
			$post = get_post( (int) $r->item_id );
			if ( ! Courses::is_live( $post ) ) {
				continue;
			}
			$out[] = array(
				'course_id' => (int) $r->item_id,
				'title'     => Courses::plain( get_the_title( $post ) ),
				'finished'  => $r->end_time && '0000-00-00 00:00:00' !== $r->end_time ? $r->end_time : null,
				// Certificate file URL: provided by LearnPress Certificates when a site integration supplies it.
				'url'       => apply_filters( 'teach_app_certificate_url', null, (int) $r->item_id, $uid ),
			);
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}
}
