<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Chat: direct messages and groups, plus the people directory. Every route checks participation or the
 * messaging policy on the server. Messages are plain text; files live outside public URLs.
 */
class Chat {

	const MAX_BODY  = 2000;
	const MAX_FILE  = 6291456; // 6 MB.
	const OPT_POLICY = 'teach_app_chat_policy'; // classmates (default) | everyone.
	const OPT_GROUPS = 'teach_app_students_create_groups'; // yes (default) | no.

	/** Pure: key that makes a direct thread unique for a pair of users. */
	public static function direct_key( $a, $b ) {
		return min( (int) $a, (int) $b ) . '-' . max( (int) $a, (int) $b );
	}

	/** Pure: allowed attachment kind from bytes + declared mime, or null. */
	public static function attachment_kind( $bytes, $mime ) {
		$mime = strtolower( (string) $mime );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$map  = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' );
			return ( $info && isset( $map[ $info[2] ] ) ) ? array( 'image', $map[ $info[2] ], $info['mime'] ) : null;
		}
		if ( 'application/pdf' === $mime ) {
			return 0 === strpos( $bytes, '%PDF' ) ? array( 'file', 'pdf', 'application/pdf' ) : null;
		}
		if ( in_array( $mime, array( 'audio/mp4', 'audio/m4a', 'audio/x-m4a', 'audio/aac', 'audio/mpeg' ), true ) ) {
			$head = substr( $bytes, 0, 12 );
			$ok   = ( false !== strpos( $head, 'ftyp' ) ) || 0 === strpos( $head, 'ID3' ) || "\xFF" === ( $head[0] ?? '' );
			return $ok ? array( 'audio', 'mpeg' === substr( $mime, 6 ) ? 'mp3' : 'm4a', 'audio/mp4' ) : null;
		}
		return null;
	}

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns   = TEACH_APP_API_NAMESPACE;
		$auth = 'is_user_logged_in';
		$r    = static function ( $route, $methods, $cb ) use ( $ns, $auth ) {
			register_rest_route( $ns, $route, array( 'methods' => $methods, 'callback' => array( self::class, $cb ), 'permission_callback' => $auth ) );
		};
		$r( '/users', 'GET', 'directory' );
		$r( '/chat/threads', 'GET', 'threads' );
		$r( '/chat/threads', 'POST', 'create_thread' );
		$r( '/chat/threads/(?P<id>\d+)', 'GET', 'thread' );
		$r( '/chat/threads/(?P<id>\d+)', 'POST', 'rename_thread' );
		$r( '/chat/threads/(?P<id>\d+)/messages', 'GET', 'messages' );
		$r( '/chat/threads/(?P<id>\d+)/messages', 'POST', 'send' );
		$r( '/chat/threads/(?P<id>\d+)/read', 'POST', 'mark_read' );
		$r( '/chat/threads/(?P<id>\d+)/members', 'POST', 'add_members' );
		$r( '/chat/threads/(?P<id>\d+)/members/(?P<uid>\d+)', 'DELETE', 'remove_member' );
		$r( '/chat/threads/(?P<id>\d+)/leave', 'POST', 'leave' );
		$r( '/chat/messages/(?P<id>\d+)', 'DELETE', 'delete_message' );
		$r( '/chat/messages/(?P<id>\d+)/file', 'GET', 'file' );
		$r( '/chat/settings', 'GET', 'settings' );
	}

	/* ------------------------------------------------------------ policy */

	private static function is_staff( $uid ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return false;
		}
		$f = Access::role_flags( $u );
		return $f['admin'] || $f['teacher'] || $f['moderator'];
	}

	private static function classmate_ids( $uid ) {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB
			"SELECT DISTINCT b.user_id FROM {$wpdb->prefix}learnpress_user_items a
			 JOIN {$wpdb->prefix}learnpress_user_items b ON b.item_id = a.item_id AND b.item_type = 'lp_course' AND b.user_id <> a.user_id
			 WHERE a.user_id = %d AND a.item_type = 'lp_course'",
			$uid
		) ) );
	}

	private static function staff_ids() {
		$roles = array_merge( array( 'administrator', 'lp_teacher' ), Access::moderator_role_slugs() );
		return array_map( 'intval', get_users( array( 'role__in' => $roles, 'fields' => 'ID', 'number' => 500 ) ) );
	}

	public static function can_message( $a, $b ) {
		if ( $a === $b || ! get_userdata( $b ) ) {
			return false;
		}
		if ( 'yes' === get_user_meta( $b, 'teach_app_hide_directory', true ) && ! self::is_staff( $a ) ) {
			return false;
		}
		if ( self::is_staff( $a ) || self::is_staff( $b ) || 'everyone' === get_option( self::OPT_POLICY, 'classmates' ) ) {
			return true;
		}
		return in_array( $b, self::classmate_ids( $a ), true );
	}

	private static function brief( $uid ) {
		$u = get_userdata( $uid );
		return $u ? array( 'id' => (int) $u->ID, 'name' => Courses::plain( $u->display_name ), 'avatar' => get_avatar_url( $u->ID, array( 'size' => 96 ) ) ?: null, 'role' => Auth::simple_role( $u ) ) : array( 'id' => (int) $uid, 'name' => '—', 'avatar' => null, 'role' => 'student' );
	}

	public static function settings() {
		$uid = get_current_user_id();
		return rest_ensure_response( array(
			'policy'      => get_option( self::OPT_POLICY, 'classmates' ),
			'can_group'   => self::is_staff( $uid ) || 'no' !== get_option( self::OPT_GROUPS, 'yes' ),
		) );
	}

	public static function directory( \WP_REST_Request $r ) {
		$uid    = get_current_user_id();
		$search = sanitize_text_field( (string) $r->get_param( 'search' ) );
		$args   = array( 'exclude' => array( $uid ), 'number' => 30, 'paged' => max( 1, (int) $r->get_param( 'page' ) ), 'orderby' => 'display_name', 'order' => 'ASC', 'fields' => 'ID', 'role__not_in' => array( 'pending' ) );
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'display_name', 'user_nicename' ); // Never login or e-mail.
		}
		if ( ! self::is_staff( $uid ) && 'everyone' !== get_option( self::OPT_POLICY, 'classmates' ) ) {
			$args['include'] = array_values( array_unique( array_merge( self::staff_ids(), self::classmate_ids( $uid ) ) ) ) ?: array( 0 );
		}
		if ( ! self::is_staff( $uid ) ) {
			$args['meta_query'] = array( array( 'key' => 'teach_app_hide_directory', 'compare' => 'NOT EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$q = new \WP_User_Query( array_merge( $args, array( 'count_total' => true ) ) );
		return rest_ensure_response( array(
			'items' => array_map( array( self::class, 'brief' ), $q->get_results() ),
			'total' => (int) $q->get_total(),
		) );
	}

	/* ------------------------------------------------------------ threads */

	private static function member( $thread_id, $uid ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_participants' ) . ' WHERE thread_id = %d AND user_id = %d AND left_at IS NULL', $thread_id, $uid ) ); // phpcs:ignore WordPress.DB
	}

	private static function guard( $thread_id ) {
		$m = self::member( (int) $thread_id, get_current_user_id() );
		return $m ?: new \WP_Error( 'not_found', 'Conversation not found.', array( 'status' => 404 ) );
	}

	private static function members( $thread_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, role, last_read_id FROM ' . Db::t( 'chat_participants' ) . ' WHERE thread_id = %d AND left_at IS NULL', $thread_id ) ); // phpcs:ignore WordPress.DB
		return array_map( static function ( $m ) {
			return array_merge( self::brief( (int) $m->user_id ), array( 'member_role' => $m->role, 'last_read_id' => (int) $m->last_read_id ) );
		}, $rows );
	}

	private static function shape_message( $m ) {
		$deleted = null !== $m->deleted_at;
		return array(
			'id'         => (int) $m->id,
			'thread_id'  => (int) $m->thread_id,
			'user_id'    => (int) $m->user_id,
			'type'       => $deleted ? 'text' : $m->type,
			'body'       => $deleted ? '' : $m->body,
			'deleted'    => $deleted,
			'file'       => ( ! $deleted && $m->file_name ) ? array( 'name' => $m->file_name, 'mime' => $m->file_mime, 'size' => (int) $m->file_size ) : null,
			'created_at' => gmdate( 'c', strtotime( $m->created_at . ' UTC' ) ),
		);
	}

	private static function shape_thread( $t, $uid ) {
		global $wpdb;
		$mt   = Db::t( 'chat_messages' );
		$last = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $mt WHERE thread_id = %d ORDER BY id DESC LIMIT 1", $t->id ) ); // phpcs:ignore WordPress.DB
		$me   = self::member( (int) $t->id, $uid );
		$unread = $me ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $mt WHERE thread_id = %d AND id > %d AND user_id <> %d AND deleted_at IS NULL", $t->id, $me->last_read_id, $uid ) ) : 0; // phpcs:ignore WordPress.DB
		$members = self::members( (int) $t->id );
		$title   = $t->title;
		if ( 'direct' === $t->type ) {
			foreach ( $members as $m ) {
				if ( $m['id'] !== $uid ) {
					$title = $m['name'];
				}
			}
		}
		return array(
			'id'      => (int) $t->id,
			'type'    => $t->type,
			'title'   => $title,
			'members' => $members,
			'is_admin' => $me && 'admin' === $me->role,
			'unread'  => $unread,
			'last'    => $last ? self::shape_message( $last ) : null,
			'updated_at' => gmdate( 'c', strtotime( $t->updated_at . ' UTC' ) ),
		);
	}

	public static function threads() {
		global $wpdb;
		$uid  = get_current_user_id();
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'SELECT t.* FROM ' . Db::t( 'chat_threads' ) . ' t JOIN ' . Db::t( 'chat_participants' ) . ' p ON p.thread_id = t.id WHERE p.user_id = %d AND p.left_at IS NULL ORDER BY t.updated_at DESC LIMIT 100',
			$uid
		) );
		$items = array_map( static function ( $t ) use ( $uid ) {
			return self::shape_thread( $t, $uid );
		}, $rows );
		return rest_ensure_response( array( 'items' => $items, 'unread' => array_sum( array_column( $items, 'unread' ) ) ) );
	}

	public static function thread( \WP_REST_Request $r ) {
		global $wpdb;
		$g = self::guard( $r['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_threads' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		return rest_ensure_response( self::shape_thread( $t, get_current_user_id() ) );
	}

	public static function create_thread( \WP_REST_Request $r ) {
		global $wpdb;
		$uid  = get_current_user_id();
		$now  = current_time( 'mysql', true );
		$type = 'group' === $r->get_param( 'type' ) ? 'group' : 'direct';
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $r->get_param( 'user_ids' ) ) ) ) );
		if ( 'direct' === $type ) {
			$other = (int) ( $r->get_param( 'user_id' ) ?: ( $ids[0] ?? 0 ) );
			if ( ! self::can_message( $uid, $other ) ) {
				return new \WP_Error( 'forbidden', 'You cannot message this person.', array( 'status' => 403 ) );
			}
			$key = self::direct_key( $uid, $other );
			$tid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Db::t( 'chat_threads' ) . ' WHERE direct_key = %s', $key ) ); // phpcs:ignore WordPress.DB
			if ( ! $tid ) {
				$wpdb->insert( Db::t( 'chat_threads' ), array( 'type' => 'direct', 'created_by' => $uid, 'direct_key' => $key, 'created_at' => $now, 'updated_at' => $now ) ); // phpcs:ignore WordPress.DB
				$tid = (int) $wpdb->insert_id;
			}
			foreach ( array( $uid, $other ) as $u ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Db::t( 'chat_participants' ) . ' (thread_id, user_id, role, joined_at) VALUES (%d, %d, %s, %s) ON DUPLICATE KEY UPDATE left_at = NULL', $tid, $u, 'member', $now ) ); // phpcs:ignore WordPress.DB
			}
		} else {
			if ( ! self::is_staff( $uid ) && 'no' === get_option( self::OPT_GROUPS, 'yes' ) ) {
				return new \WP_Error( 'forbidden', 'Creating groups is reserved to staff.', array( 'status' => 403 ) );
			}
			$title = sanitize_text_field( mb_substr( (string) $r->get_param( 'title' ), 0, 80 ) );
			if ( '' === $title ) {
				return new \WP_Error( 'invalid', 'A group name is required.', array( 'status' => 400 ) );
			}
			$ids = array_values( array_filter( $ids, static function ( $o ) use ( $uid ) {
				return self::can_message( $uid, $o );
			} ) );
			if ( count( $ids ) > 100 ) {
				return new \WP_Error( 'invalid', 'Too many members.', array( 'status' => 400 ) );
			}
			$wpdb->insert( Db::t( 'chat_threads' ), array( 'type' => 'group', 'title' => $title, 'created_by' => $uid, 'created_at' => $now, 'updated_at' => $now ) ); // phpcs:ignore WordPress.DB
			$tid = (int) $wpdb->insert_id;
			$wpdb->insert( Db::t( 'chat_participants' ), array( 'thread_id' => $tid, 'user_id' => $uid, 'role' => 'admin', 'joined_at' => $now ) ); // phpcs:ignore WordPress.DB
			foreach ( $ids as $o ) {
				$wpdb->insert( Db::t( 'chat_participants' ), array( 'thread_id' => $tid, 'user_id' => $o, 'role' => 'member', 'joined_at' => $now ) ); // phpcs:ignore WordPress.DB
				self::notify_added( $o, $uid, $title, $tid );
			}
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_threads' ) . ' WHERE id = %d', $tid ) ); // phpcs:ignore WordPress.DB
		return rest_ensure_response( self::shape_thread( $t, $uid ) );
	}

	private static function notify_added( $uid, $by, $title, $tid ) {
		Notifications::add( $uid, 'messages', 'chat.added', array( 'sender' => self::brief( $by )['name'], 'by' => self::brief( $by )['name'], 'group' => $title ), array( 'screen' => 'chat', 'thread_id' => $tid ) );
	}

	public static function rename_thread( \WP_REST_Request $r ) {
		global $wpdb;
		$m = self::guard( $r['id'] );
		if ( is_wp_error( $m ) || 'admin' !== $m->role ) {
			return is_wp_error( $m ) ? $m : new \WP_Error( 'forbidden', 'Only a group admin can rename it.', array( 'status' => 403 ) );
		}
		$title = sanitize_text_field( mb_substr( (string) $r->get_param( 'title' ), 0, 80 ) );
		if ( '' === $title ) {
			return new \WP_Error( 'invalid', 'A group name is required.', array( 'status' => 400 ) );
		}
		$wpdb->update( Db::t( 'chat_threads' ), array( 'title' => $title ), array( 'id' => (int) $r['id'], 'type' => 'group' ) ); // phpcs:ignore WordPress.DB
		return self::thread( $r );
	}

	public static function add_members( \WP_REST_Request $r ) {
		global $wpdb;
		$uid = get_current_user_id();
		$m   = self::guard( $r['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_threads' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		if ( 'group' !== $t->type || 'admin' !== $m->role ) {
			return new \WP_Error( 'forbidden', 'Only a group admin can add members.', array( 'status' => 403 ) );
		}
		$now = current_time( 'mysql', true );
		foreach ( array_unique( array_map( 'intval', (array) $r->get_param( 'user_ids' ) ) ) as $o ) {
			if ( ! self::can_message( $uid, $o ) || self::member( $t->id, $o ) ) {
				continue;
			}
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Db::t( 'chat_participants' ) . ' (thread_id, user_id, role, joined_at, last_read_id) VALUES (%d, %d, %s, %s, 0) ON DUPLICATE KEY UPDATE left_at = NULL, joined_at = VALUES(joined_at)', $t->id, $o, 'member', $now ) ); // phpcs:ignore WordPress.DB
			self::notify_added( $o, $uid, $t->title, (int) $t->id );
		}
		return self::thread( $r );
	}

	public static function remove_member( \WP_REST_Request $r ) {
		global $wpdb;
		$m = self::guard( $r['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$target = (int) $r['uid'];
		$t      = $wpdb->get_row( $wpdb->prepare( 'SELECT type FROM ' . Db::t( 'chat_threads' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		if ( 'group' !== $t->type || 'admin' !== $m->role || $target === get_current_user_id() ) {
			return new \WP_Error( 'forbidden', 'Not allowed.', array( 'status' => 403 ) );
		}
		$wpdb->update( Db::t( 'chat_participants' ), array( 'left_at' => current_time( 'mysql', true ) ), array( 'thread_id' => (int) $r['id'], 'user_id' => $target ) ); // phpcs:ignore WordPress.DB
		return self::thread( $r );
	}

	public static function leave( \WP_REST_Request $r ) {
		global $wpdb;
		$m = self::guard( $r['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$wpdb->update( Db::t( 'chat_participants' ), array( 'left_at' => current_time( 'mysql', true ) ), array( 'thread_id' => (int) $r['id'], 'user_id' => get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		// Never leave a group without an admin.
		$admins = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Db::t( 'chat_participants' ) . " WHERE thread_id = %d AND left_at IS NULL AND role = 'admin'", (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		if ( ! $admins ) {
			$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . Db::t( 'chat_participants' ) . ' WHERE thread_id = %d AND left_at IS NULL ORDER BY joined_at ASC LIMIT 1', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
			if ( $next ) {
				$wpdb->update( Db::t( 'chat_participants' ), array( 'role' => 'admin' ), array( 'thread_id' => (int) $r['id'], 'user_id' => $next ) ); // phpcs:ignore WordPress.DB
			}
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ------------------------------------------------------------ messages */

	public static function messages( \WP_REST_Request $r ) {
		global $wpdb;
		$g = self::guard( $r['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$tbl   = Db::t( 'chat_messages' );
		$after = (int) $r->get_param( 'after_id' );
		$before = (int) $r->get_param( 'before_id' );
		if ( $after ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tbl WHERE thread_id = %d AND id > %d AND created_at >= %s ORDER BY id ASC LIMIT 100", (int) $r['id'], $after, $g->joined_at ) ); // phpcs:ignore WordPress.DB
		} else {
			$cond = $before ? $wpdb->prepare( 'AND id < %d', $before ) : '';
			$rows = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tbl WHERE thread_id = %d AND created_at >= %s $cond ORDER BY id DESC LIMIT 40", (int) $r['id'], $g->joined_at ) ) ); // phpcs:ignore WordPress.DB
		}
		$others = array();
		foreach ( self::members( (int) $r['id'] ) as $m ) {
			if ( $m['id'] !== get_current_user_id() ) {
				$others[] = $m['last_read_id'];
			}
		}
		return rest_ensure_response( array( 'items' => array_map( array( self::class, 'shape_message' ), $rows ), 'others_last_read' => $others ? min( $others ) : 0 ) );
	}

	private static function store_file( $b64, $name, $mime ) {
		$bytes = base64_decode( (string) $b64, true );
		if ( false === $bytes || '' === $bytes || strlen( $bytes ) > self::MAX_FILE ) {
			return new \WP_Error( 'invalid_file', 'Invalid or too large file (max 6 MB).', array( 'status' => 400 ) );
		}
		$kind = self::attachment_kind( $bytes, $mime );
		if ( ! $kind ) {
			return new \WP_Error( 'invalid_file', 'Unsupported file type.', array( 'status' => 400 ) );
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'teach-chat';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$path = wp_generate_password( 32, false ) . '.' . $kind[1];
		if ( false === file_put_contents( $dir . '/' . $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new \WP_Error( 'upload_failed', 'Upload failed.', array( 'status' => 500 ) );
		}
		$clean = sanitize_file_name( mb_substr( (string) $name, 0, 120 ) ) ?: ( 'file.' . $kind[1] );
		return array( 'kind' => $kind[0], 'path' => $path, 'name' => $clean, 'mime' => $kind[2], 'size' => strlen( $bytes ) );
	}

	public static function send( \WP_REST_Request $r ) {
		global $wpdb;
		$uid = get_current_user_id();
		$g   = self::guard( $r['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		if ( Rate_Limiter::is_blocked( 'chat', (string) $uid, 60 ) ) {
			return new \WP_Error( 'rate_limited', 'Slow down a little.', array( 'status' => 429 ) );
		}
		Rate_Limiter::hit( 'chat', (string) $uid, MINUTE_IN_SECONDS );
		$body = trim( sanitize_textarea_field( mb_substr( (string) $r->get_param( 'body' ), 0, self::MAX_BODY ) ) );
		$file = null;
		$type = 'text';
		if ( $r->get_param( 'file' ) ) {
			$file = self::store_file( $r->get_param( 'file' ), $r->get_param( 'file_name' ), $r->get_param( 'file_mime' ) );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$type = $file['kind'];
		}
		if ( '' === $body && ! $file ) {
			return new \WP_Error( 'invalid', 'Empty message.', array( 'status' => 400 ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( Db::t( 'chat_messages' ), array( // phpcs:ignore WordPress.DB
			'thread_id'  => (int) $r['id'],
			'user_id'    => $uid,
			'type'       => $type,
			'body'       => $body,
			'file_path'  => $file['path'] ?? '',
			'file_name'  => $file['name'] ?? '',
			'file_mime'  => $file['mime'] ?? '',
			'file_size'  => $file['size'] ?? 0,
			'created_at' => $now,
		) );
		$mid = (int) $wpdb->insert_id;
		$wpdb->update( Db::t( 'chat_threads' ), array( 'updated_at' => $now ), array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		$wpdb->update( Db::t( 'chat_participants' ), array( 'last_read_id' => $mid ), array( 'thread_id' => (int) $r['id'], 'user_id' => $uid ) ); // phpcs:ignore WordPress.DB
		$t      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_threads' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		$sender = self::brief( $uid )['name'];
		$label  = 'group' === $t->type ? $t->title . ' · ' . $sender : $sender;
		$text   = '' !== $body ? $body : ( 'image' === $type ? '📷' : ( 'audio' === $type ? '🎤' : '📎 ' . ( $file['name'] ?? '' ) ) );
		foreach ( self::members( (int) $r['id'] ) as $m ) {
			if ( $m['id'] !== $uid ) {
				Notifications::push( $m['id'], 'messages', 'chat.message', array( 'sender' => $label, 'excerpt' => mb_substr( $text, 0, 140 ) ), array( 'screen' => 'chat', 'thread_id' => (int) $r['id'] ) );
			}
		}
		$msg = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_messages' ) . ' WHERE id = %d', $mid ) ); // phpcs:ignore WordPress.DB
		return rest_ensure_response( self::shape_message( $msg ) );
	}

	public static function mark_read( \WP_REST_Request $r ) {
		global $wpdb;
		$g = self::guard( $r['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$last = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . Db::t( 'chat_messages' ) . ' WHERE thread_id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Db::t( 'chat_participants' ) . ' SET last_read_id = GREATEST(last_read_id, %d) WHERE thread_id = %d AND user_id = %d', $last, (int) $r['id'], get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function delete_message( \WP_REST_Request $r ) {
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_messages' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		$g = $m ? self::guard( $m->thread_id ) : null;
		if ( ! $m || is_wp_error( $g ) ) {
			return new \WP_Error( 'not_found', 'Message not found.', array( 'status' => 404 ) );
		}
		if ( (int) $m->user_id !== get_current_user_id() && 'admin' !== $g->role ) {
			return new \WP_Error( 'forbidden', 'You can only delete your own messages.', array( 'status' => 403 ) );
		}
		$wpdb->update( Db::t( 'chat_messages' ), array( 'deleted_at' => current_time( 'mysql', true ) ), array( 'id' => $m->id ) ); // phpcs:ignore WordPress.DB
		if ( $m->file_path ) {
			$up = wp_upload_dir();
			@unlink( trailingslashit( $up['basedir'] ) . 'teach-chat/' . basename( $m->file_path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/** Streams an attachment to a participant only. */
	public static function file( \WP_REST_Request $r ) {
		global $wpdb;
		$m = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Db::t( 'chat_messages' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore WordPress.DB
		if ( ! $m || null !== $m->deleted_at || ! $m->file_path || is_wp_error( self::guard( $m->thread_id ) ) ) {
			return new \WP_Error( 'not_found', 'File not found.', array( 'status' => 404 ) );
		}
		$up   = wp_upload_dir();
		$path = trailingslashit( $up['basedir'] ) . 'teach-chat/' . basename( $m->file_path );
		if ( ! is_file( $path ) ) {
			return new \WP_Error( 'not_found', 'File not found.', array( 'status' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . $m->file_mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="' . str_replace( '"', '', $m->file_name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
