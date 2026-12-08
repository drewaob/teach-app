<?php
/**
 * Administrator tools for the app: live classes, events, announcements and course/year chat groups.
 * Every route requires an administrator (re-checked on every request).
 */

namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

class Admin_Api {
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function is_admin_user() {
		$u = wp_get_current_user();
		return $u && $u->ID && Access::role_flags( $u )['admin'];
	}

	public static function permission() {
		return self::is_admin_user() ? true : new \WP_Error( 'forbidden', 'Administrators only.', array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	public static function routes() {
		$ns = TEACH_APP_API_NAMESPACE;
		$r  = static function ( $route, $methods, $cb ) use ( $ns ) {
			register_rest_route( $ns, '/admin' . $route, array( 'methods' => $methods, 'callback' => array( self::class, $cb ), 'permission_callback' => array( self::class, 'permission' ) ) );
		};
		$r( '/courses', 'GET', 'courses' );
		$r( '/staff', 'GET', 'staff' );
		$r( '/live', 'GET', 'live_list' );
		$r( '/live', 'POST', 'live_save' );
		$r( '/live/(?P<id>\d+)', 'DELETE', 'live_delete' );
		$r( '/events', 'POST', 'event_save' );
		$r( '/events/(?P<id>\d+)', 'DELETE', 'event_delete' );
		$r( '/announce', 'POST', 'announce' );
		$r( '/groups', 'POST', 'group' );
	}

	/* ---------- pure helpers (unit tested) ---------- */

	/** 'all' | 'course:12' | 'course:12:2025' => array( course_id, year ) (course 0 = everyone). */
	public static function parse_audience( $aud ) {
		if ( preg_match( '/^course:(\d+)(?::(\d{4}))?$/', (string) $aud, $m ) ) {
			return array( (int) $m[1], isset( $m[2] ) ? (int) $m[2] : 0 );
		}
		return array( 0, 0 );
	}

	/** Cleans live-class input; returns array( data, errors ). */
	public static function clean_live( array $in ) {
		$e    = array();
		$s    = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? trim( $in[ $k ] ) : '';
		};
		$d    = array();
		$d['title'] = mb_substr( $s( 'title' ), 0, 120 );
		if ( '' === $d['title'] ) {
			$e['title'] = 'required';
		}
		$d['course']   = isset( $in['course_id'] ) ? max( 0, (int) $in['course_id'] ) : 0;
		$d['start']    = $s( 'start' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $d['start'] ) ) {
			$e['start'] = 'invalid';
		}
		$d['duration'] = max( 5, min( 600, isset( $in['duration'] ) ? (int) $in['duration'] : 60 ) );
		$d['weekly']   = ! empty( $in['weekly'] ) ? 'yes' : 'no';
		$d['until']    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'until' ) ) ? $s( 'until' ) : '';
		$d['zoom']     = '';
		if ( '' !== $s( 'zoom' ) ) {
			if ( ! preg_match( '#^https://[^\s]+$#i', $s( 'zoom' ) ) ) {
				$e['zoom'] = 'invalid';
			} else {
				$d['zoom'] = $s( 'zoom' );
			}
		}
		$d['pass'] = mb_substr( $s( 'passcode' ), 0, 40 );
		$d['note'] = mb_substr( $s( 'note' ), 0, 200 );
		return array( $d, $e );
	}

	/* ---------- data ---------- */

	/** Enrolled user ids of a course, optionally only those who enrolled in a given year. */
	public static function course_users( $course_id, $year = 0 ) {
		global $wpdb;
		$sql = "SELECT DISTINCT user_id FROM {$wpdb->prefix}learnpress_user_items WHERE item_type = 'lp_course' AND item_id = %d";
		$arg = array( (int) $course_id );
		if ( $year ) {
			$sql .= ' AND YEAR(start_time) = %d';
			$arg[] = (int) $year;
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $arg ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function courses() {
		global $wpdb;
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'lp_course', 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ) as $c ) {
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT YEAR(start_time) y, COUNT(DISTINCT user_id) n FROM {$wpdb->prefix}learnpress_user_items WHERE item_type = 'lp_course' AND item_id = %d AND start_time IS NOT NULL GROUP BY y ORDER BY y DESC", $c->ID ) ); // phpcs:ignore WordPress.DB
			$years = array();
			$total = 0;
			foreach ( $rows as $r ) {
				if ( (int) $r->y > 1990 ) {
					$years[] = array( 'year' => (int) $r->y, 'count' => (int) $r->n );
				}
				$total += (int) $r->n;
			}
			$out[] = array( 'id' => $c->ID, 'title' => Courses::plain( get_the_title( $c ) ), 'students' => $total, 'years' => $years );
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	public static function staff() {
		$roles = array_merge( array( 'administrator', 'lp_teacher' ), Access::moderator_role_slugs() );
		$out   = array();
		foreach ( get_users( array( 'role__in' => $roles, 'number' => 200, 'orderby' => 'display_name' ) ) as $u ) {
			$out[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name, 'role' => Access::role_flags( $u )['admin'] ? 'admin' : 'staff' );
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	/* ---------- live classes ---------- */

	public static function live_list() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => Live::CPT, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			$g     = static function ( $k ) use ( $p ) {
				return (string) get_post_meta( $p->ID, '_teach_live_' . $k, true );
			};
			$cid   = (int) $g( 'course' );
			$out[] = array(
				'id' => $p->ID, 'title' => Courses::plain( get_the_title( $p ) ), 'course_id' => $cid,
				'course' => $cid ? Courses::plain( get_the_title( $cid ) ) : null,
				'start' => $g( 'start' ), 'duration' => (int) $g( 'duration' ) ?: 60, 'weekly' => 'yes' === $g( 'weekly' ),
				'until' => $g( 'until' ), 'zoom' => $g( 'zoom' ), 'passcode' => $g( 'pass' ), 'note' => $g( 'note' ),
			);
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	public static function live_save( \WP_REST_Request $r ) {
		list( $d, $e ) = self::clean_live( (array) $r->get_json_params() );
		if ( $e ) {
			return new \WP_Error( 'invalid_data', 'Invalid data.', array( 'status' => 400, 'fields' => $e ) );
		}
		$id = (int) $r->get_param( 'id' );
		if ( $id && Live::CPT !== get_post_type( $id ) ) {
			return new \WP_Error( 'not_found', 'Not found.', array( 'status' => 404 ) );
		}
		$arr = array( 'post_type' => Live::CPT, 'post_status' => 'publish', 'post_title' => $d['title'] );
		if ( $id ) {
			$arr['ID'] = $id;
		}
		$id = $id ? wp_update_post( $arr, true ) : wp_insert_post( $arr, true );
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'save_failed', 'Could not save.', array( 'status' => 500 ) );
		}
		foreach ( array( 'course', 'start', 'duration', 'weekly', 'until', 'zoom', 'pass', 'note' ) as $k ) {
			update_post_meta( $id, '_teach_live_' . $k, $d[ $k ] );
		}
		if ( $d['course'] && $r->get_param( 'notify' ) ) {
			Notifications::broadcast( self::course_users( $d['course'] ), 'announcements', 'live.scheduled', array( 'title' => $d['title'], 'start' => str_replace( 'T', ' ', $d['start'] ) ), array( 'screen' => 'events' ) );
		}
		return rest_ensure_response( array( 'id' => (int) $id ) );
	}

	public static function live_delete( \WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( Live::CPT !== get_post_type( $id ) ) {
			return new \WP_Error( 'not_found', 'Not found.', array( 'status' => 404 ) );
		}
		wp_trash_post( $id );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------- site events (The Events Calendar) ---------- */

	public static function event_save( \WP_REST_Request $r ) {
		$in    = (array) $r->get_json_params();
		$title = isset( $in['title'] ) ? sanitize_text_field( $in['title'] ) : '';
		$start = isset( $in['start'] ) ? (string) $in['start'] : '';
		$end   = isset( $in['end'] ) && $in['end'] ? (string) $in['end'] : $start;
		$ok    = static function ( $v ) {
			return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v );
		};
		if ( '' === $title || ! $ok( $start ) || ! $ok( $end ) || $end < $start ) {
			return new \WP_Error( 'invalid_data', 'Invalid data.', array( 'status' => 400 ) );
		}
		$id = wp_insert_post( array(
			'post_type'    => Events::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => isset( $in['description'] ) ? wp_kses_post( (string) $in['description'] ) : '',
		), true );
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'save_failed', 'Could not save.', array( 'status' => 500 ) );
		}
		$tz  = wp_timezone();
		$s   = date_create( $start, $tz );
		$e   = date_create( $end, $tz );
		$utc = new \DateTimeZone( 'UTC' );
		update_post_meta( $id, '_EventStartDate', $s->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $id, '_EventEndDate', $e->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $id, '_EventStartDateUTC', ( clone $s )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $id, '_EventEndDateUTC', ( clone $e )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
		update_post_meta( $id, '_EventDuration', max( 0, $e->getTimestamp() - $s->getTimestamp() ) );
		update_post_meta( $id, '_EventTimezone', $tz->getName() );
		update_post_meta( $id, '_EventAllDay', ! empty( $in['all_day'] ) ? 'yes' : '' );
		if ( ! empty( $in['url'] ) && preg_match( '#^https://#i', (string) $in['url'] ) ) {
			update_post_meta( $id, '_EventURL', esc_url_raw( (string) $in['url'] ) );
		}
		if ( ! empty( $in['notify'] ) ) {
			Notifications::broadcast( array_map( 'intval', get_users( array( 'fields' => 'ID', 'number' => 20000 ) ) ), 'announcements', 'event.created', array( 'title' => $title ), array( 'screen' => 'events' ) );
		}
		return rest_ensure_response( array( 'id' => (int) $id ) );
	}

	public static function event_delete( \WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( Events::POST_TYPE !== get_post_type( $id ) ) {
			return new \WP_Error( 'not_found', 'Not found.', array( 'status' => 404 ) );
		}
		wp_trash_post( $id );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------- announcements ---------- */

	public static function announce( \WP_REST_Request $r ) {
		$in    = (array) $r->get_json_params();
		$clean = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : '';
		};
		$title = array( 'en' => $clean( 'title' ), 'fr' => $clean( 'title_fr' ), 'ar' => $clean( 'title_ar' ) );
		$body  = array( 'en' => $clean( 'body' ), 'fr' => $clean( 'body_fr' ), 'ar' => $clean( 'body_ar' ) );
		if ( '' === $title['en'] || '' === $body['en'] ) {
			return new \WP_Error( 'invalid_data', 'Title and message are required.', array( 'status' => 400 ) );
		}
		$aud = isset( $in['audience'] ) ? (string) $in['audience'] : 'all';
		list( $cid, $year ) = self::parse_audience( $aud );
		$uids = $cid ? self::course_users( $cid, $year ) : array_map( 'intval', get_users( array( 'fields' => 'ID', 'number' => 20000 ) ) );
		global $wpdb;
		$wpdb->insert( Db::t( 'announcements' ), array( 'title' => wp_json_encode( $title ), 'body' => wp_json_encode( $body ), 'audience' => $aud, 'created_by' => get_current_user_id(), 'created_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
		$n = Notifications::broadcast( $uids, 'announcements', 'announcement', array( 'title' => $title, 'body' => $body ), array( 'screen' => 'notifications' ) );
		return rest_ensure_response( array( 'recipients' => (int) $n ) );
	}

	/* ---------- chat group from a course (and year) ---------- */

	public static function group( \WP_REST_Request $r ) {
		global $wpdb;
		$in    = (array) $r->get_json_params();
		$title = isset( $in['title'] ) ? sanitize_text_field( mb_substr( (string) $in['title'], 0, 80 ) ) : '';
		$cid   = isset( $in['course_id'] ) ? (int) $in['course_id'] : 0;
		$year  = isset( $in['year'] ) ? (int) $in['year'] : 0;
		$extra = isset( $in['user_ids'] ) ? array_map( 'intval', (array) $in['user_ids'] ) : array();
		if ( '' === $title ) {
			return new \WP_Error( 'invalid_data', 'A group name is required.', array( 'status' => 400 ) );
		}
		$members = array_merge( $cid ? self::course_users( $cid, $year ) : array(), $extra );
		$me      = get_current_user_id();
		$members = array_values( array_unique( array_filter( $members, static function ( $u ) use ( $me ) {
			return $u > 0 && $u !== $me && get_userdata( $u );
		} ) ) );
		if ( count( $members ) > 1000 ) {
			return new \WP_Error( 'invalid_data', 'Too many members.', array( 'status' => 400 ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( Db::t( 'chat_threads' ), array( 'type' => 'group', 'title' => $title, 'created_by' => $me, 'created_at' => $now, 'updated_at' => $now ) ); // phpcs:ignore WordPress.DB
		$tid = (int) $wpdb->insert_id;
		$wpdb->insert( Db::t( 'chat_participants' ), array( 'thread_id' => $tid, 'user_id' => $me, 'role' => 'admin', 'joined_at' => $now ) ); // phpcs:ignore WordPress.DB
		foreach ( $members as $u ) {
			$is_staff = Access::role_flags( get_userdata( $u ) )['admin'];
			$wpdb->insert( Db::t( 'chat_participants' ), array( 'thread_id' => $tid, 'user_id' => $u, 'role' => $is_staff ? 'admin' : 'member', 'joined_at' => $now ) ); // phpcs:ignore WordPress.DB
			Chat::notify_added( $u, $me, $title, $tid );
		}
		return rest_ensure_response( array( 'thread_id' => $tid, 'members' => count( $members ) + 1 ) );
	}
}
