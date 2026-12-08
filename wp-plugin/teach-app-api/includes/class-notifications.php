<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/** In-app notifications + Expo push. Text is composed per language from a type and params. */
class Notifications {

	const EXPO_URL  = 'https://exp.host/--/api/v2/push/send';
	const CATEGORIES = array( 'messages', 'courses', 'events', 'announcements' );

	/** @return array{0:string,1:string} [title, body]. Pure. */
	public static function text( $type, array $p, $lang ) {
		$lang = in_array( $lang, array( 'fr', 'ar' ), true ) ? $lang : 'en';
		$t    = array(
			'chat.added'    => array(
				'en' => array( '%1$s', '%2$s added you to the group "%3$s".' ),
				'fr' => array( '%1$s', '%2$s vous a ajouté au groupe « %3$s ».' ),
				'ar' => array( '%1$s', 'أضافك %2$s إلى المجموعة «%3$s».' ),
			),
			'course.lesson' => array(
				'en' => array( 'New lesson', '"%1$s" is now available in %2$s.' ),
				'fr' => array( 'Nouvelle leçon', '« %1$s » est disponible dans %2$s.' ),
				'ar' => array( 'درس جديد', 'أصبح «%1$s» متاحًا في %2$s.' ),
			),
			'live.scheduled' => array(
				'en' => array( 'Live class', '"%1$s" is scheduled on %2$s.' ),
				'fr' => array( 'Cours en direct', '« %1$s » est prévu le %2$s.' ),
				'ar' => array( 'حصة مباشرة', 'تم تحديد موعد «%1$s» في %2$s.' ),
			),
			'event.created' => array(
				'en' => array( 'New event', '"%1$s" was added to the calendar.' ),
				'fr' => array( 'Nouvel événement', '« %1$s » a été ajouté au calendrier.' ),
				'ar' => array( 'فعالية جديدة', 'تمت إضافة «%1$s» إلى التقويم.' ),
			),
			'quiz.result'   => array(
				'en' => array( 'Exam result', 'You scored %1$s%% on "%2$s".' ),
				'fr' => array( 'Résultat d\'examen', 'Vous avez obtenu %1$s %% à « %2$s ».' ),
				'ar' => array( 'نتيجة الامتحان', 'حصلت على %1$s٪ في «%2$s».' ),
			),
		);
		if ( 'chat.message' === $type ) {
			return array( (string) ( $p['sender'] ?? '' ), (string) ( $p['excerpt'] ?? '' ) );
		}
		if ( 'announcement' === $type ) {
			$title = $p['title'][ $lang ] ?? $p['title']['en'] ?? '';
			$body  = $p['body'][ $lang ] ?? $p['body']['en'] ?? '';
			return array( (string) $title, (string) $body );
		}
		if ( ! isset( $t[ $type ] ) ) {
			return array( 'TEACH', '' );
		}
		$a = array_values( $p );
		return array(
			vsprintf( $t[ $type ][ $lang ][0], array_pad( $a, 3, '' ) ),
			vsprintf( $t[ $type ][ $lang ][1], array_pad( $a, 3, '' ) ),
		);
	}

	public static function prefs( $uid ) {
		$saved = get_user_meta( $uid, 'teach_app_notif_prefs', true );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::CATEGORIES as $c ) {
			$out[ $c ] = isset( $saved[ $c ] ) ? (bool) $saved[ $c ] : true;
		}
		return $out;
	}

	private static function tokens( $uid ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT token, lang FROM ' . Db::t( 'push_tokens' ) . ' WHERE user_id = %d', $uid ) ); // phpcs:ignore WordPress.DB
	}

	/** Sends pushes (fire and forget). $messages: [ [token,title,body,data] ]. */
	private static function send_push( array $messages ) {
		foreach ( array_chunk( $messages, 90 ) as $chunk ) {
			$body = array();
			foreach ( $chunk as $m ) {
				$body[] = array( 'to' => $m[0], 'title' => mb_substr( $m[1], 0, 120 ), 'body' => mb_substr( $m[2], 0, 180 ), 'data' => $m[3], 'sound' => 'default', 'channelId' => 'default' );
			}
			wp_remote_post( self::EXPO_URL, array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
				'body'     => wp_json_encode( $body ),
			) );
		}
	}

	/** Pushes to one user, honoring their category preference. */
	public static function push( $uid, $category, $type, array $params, array $data = array() ) {
		if ( ! ( self::prefs( $uid )[ $category ] ?? true ) ) {
			return;
		}
		$msgs = array();
		foreach ( self::tokens( $uid ) as $tk ) {
			list( $title, $body ) = self::text( $type, $params, $tk->lang );
			$msgs[]               = array( $tk->token, $title, $body, $data );
		}
		if ( $msgs ) {
			self::send_push( $msgs );
		}
	}

	/** Stores an in-app notification and pushes it. */
	public static function add( $uid, $category, $type, array $params, array $data = array() ) {
		global $wpdb;
		if ( ! ( self::prefs( $uid )[ $category ] ?? true ) ) {
			return 0;
		}
		$wpdb->insert( Db::t( 'notifications' ), array( // phpcs:ignore WordPress.DB
			'user_id'    => $uid,
			'category'   => $category,
			'type'       => $type,
			'params'     => wp_json_encode( $params ),
			'data'       => wp_json_encode( $data ),
			'created_at' => current_time( 'mysql', true ),
			'pushed_at'  => current_time( 'mysql', true ),
		) );
		self::push( $uid, $category, $type, $params, $data );
		return (int) $wpdb->insert_id;
	}

	/** Same notification to many users: rows inserted one by one, pushes batched by 90 tokens. */
	public static function broadcast( array $uids, $category, $type, array $params, array $data = array() ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$msgs = array();
		foreach ( $uids as $uid ) {
			$uid = (int) $uid;
			if ( ! ( self::prefs( $uid )[ $category ] ?? true ) ) {
				continue;
			}
			$wpdb->insert( Db::t( 'notifications' ), array( 'user_id' => $uid, 'category' => $category, 'type' => $type, 'params' => wp_json_encode( $params ), 'data' => wp_json_encode( $data ), 'created_at' => $now, 'pushed_at' => $now ) ); // phpcs:ignore WordPress.DB
			foreach ( self::tokens( $uid ) as $tk ) {
				list( $title, $body ) = self::text( $type, $params, $tk->lang );
				$msgs[]               = array( $tk->token, $title, $body, $data );
			}
		}
		if ( $msgs ) {
			self::send_push( $msgs );
		}
		return count( $uids );
	}

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns   = TEACH_APP_API_NAMESPACE;
		$auth = 'is_user_logged_in';
		register_rest_route( $ns, '/push/register', array( 'methods' => 'POST', 'callback' => array( self::class, 'register_token' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/push/unregister', array( 'methods' => 'POST', 'callback' => array( self::class, 'unregister_token' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/notifications', array( 'methods' => 'GET', 'callback' => array( self::class, 'list_items' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/notifications/read', array( 'methods' => 'POST', 'callback' => array( self::class, 'mark_read' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/notifications/prefs', array(
			array( 'methods' => 'GET', 'callback' => array( self::class, 'get_prefs' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( self::class, 'set_prefs' ), 'permission_callback' => $auth ),
		) );
	}

	public static function register_token( \WP_REST_Request $r ) {
		global $wpdb;
		$token = (string) $r->get_param( 'token' );
		if ( ! preg_match( '/^(Expo|Exponent)PushToken\[[A-Za-z0-9_\-]{10,60}\]$/', $token ) ) {
			return new \WP_Error( 'invalid_token', 'Invalid push token.', array( 'status' => 400 ) );
		}
		$lang = sanitize_key( (string) $r->get_param( 'lang' ) );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'INSERT INTO ' . Db::t( 'push_tokens' ) . ' (user_id, token, platform, device, lang, updated_at) VALUES (%d, %s, %s, %s, %s, %s)
			 ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), platform = VALUES(platform), device = VALUES(device), lang = VALUES(lang), updated_at = VALUES(updated_at)',
			get_current_user_id(),
			$token,
			sanitize_key( (string) $r->get_param( 'platform' ) ),
			mb_substr( sanitize_text_field( (string) $r->get_param( 'device' ) ), 0, 80 ),
			in_array( $lang, array( 'en', 'fr', 'ar' ), true ) ? $lang : 'en',
			current_time( 'mysql', true )
		) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function unregister_token( \WP_REST_Request $r ) {
		global $wpdb;
		$wpdb->delete( Db::t( 'push_tokens' ), array( 'user_id' => get_current_user_id(), 'token' => (string) $r->get_param( 'token' ) ) ); // phpcs:ignore WordPress.DB
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function list_items( \WP_REST_Request $r ) {
		global $wpdb;
		$uid  = get_current_user_id();
		$lang = in_array( $r->get_param( 'lang' ), array( 'fr', 'ar' ), true ) ? $r->get_param( 'lang' ) : 'en';
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'SELECT * FROM ' . Db::t( 'notifications' ) . ' WHERE user_id = %d ORDER BY id DESC LIMIT 60',
			$uid
		) );
		$unread = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Db::t( 'notifications' ) . ' WHERE user_id = %d AND read_at IS NULL', $uid ) ); // phpcs:ignore WordPress.DB
		$items  = array_map( static function ( $n ) use ( $lang ) {
			list( $title, $body ) = self::text( $n->type, (array) json_decode( $n->params, true ), $lang );
			return array( 'id' => (int) $n->id, 'category' => $n->category, 'title' => $title, 'body' => $body, 'data' => json_decode( $n->data, true ) ?: new \stdClass(), 'created_at' => gmdate( 'c', strtotime( $n->created_at . ' UTC' ) ), 'read' => null !== $n->read_at );
		}, $rows );
		return rest_ensure_response( array( 'items' => $items, 'unread' => $unread ) );
	}

	public static function mark_read( \WP_REST_Request $r ) {
		global $wpdb;
		$uid = get_current_user_id();
		$ids = array_filter( array_map( 'intval', (array) $r->get_param( 'ids' ) ) );
		$tbl = Db::t( 'notifications' );
		if ( $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( $wpdb->prepare( "UPDATE $tbl SET read_at = %s WHERE user_id = %d AND read_at IS NULL AND id IN ($in)", current_time( 'mysql', true ), $uid ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE $tbl SET read_at = %s WHERE user_id = %d AND read_at IS NULL", current_time( 'mysql', true ), $uid ) ); // phpcs:ignore WordPress.DB
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function get_prefs() {
		$uid = get_current_user_id();
		return rest_ensure_response( array_merge( self::prefs( $uid ), array( 'directory' => 'yes' !== get_user_meta( $uid, 'teach_app_hide_directory', true ) ) ) );
	}

	public static function set_prefs( \WP_REST_Request $r ) {
		$uid   = get_current_user_id();
		$prefs = self::prefs( $uid );
		foreach ( self::CATEGORIES as $c ) {
			if ( null !== $r->get_param( $c ) ) {
				$prefs[ $c ] = (bool) $r->get_param( $c );
			}
		}
		update_user_meta( $uid, 'teach_app_notif_prefs', $prefs );
		if ( null !== $r->get_param( 'directory' ) ) {
			$r->get_param( 'directory' ) ? delete_user_meta( $uid, 'teach_app_hide_directory' ) : update_user_meta( $uid, 'teach_app_hide_directory', 'yes' );
		}
		return self::get_prefs();
	}
}
