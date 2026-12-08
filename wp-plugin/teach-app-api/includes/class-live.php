<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Live classes (Zoom): managed in wp-admin ("Live classes" menu, English), shown in the app calendar only to
 * people who can read the linked course. Sessions can repeat weekly.
 */
class Live {

	const CPT = 'teach_live';

	public static function init() {
		add_action( 'init', array( self::class, 'register_cpt' ) );
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
			add_action( 'save_post_' . self::CPT, array( self::class, 'save' ), 10, 2 );
		}
	}

	public static function register_cpt() {
		register_post_type( self::CPT, array(
			'labels'          => array( 'name' => 'Live classes', 'singular_name' => 'Live class', 'add_new_item' => 'Add live class', 'edit_item' => 'Edit live class', 'menu_name' => 'Live classes' ),
			'public'          => false,
			'show_ui'         => true,
			'show_in_rest'    => false,
			'menu_icon'       => 'dashicons-video-alt2',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
		) );
	}

	/* ------------------------------------------------------------ admin form */

	public static function add_box() {
		add_meta_box( 'teach_live', 'Session details', array( self::class, 'render' ), self::CPT, 'normal', 'high' );
	}

	public static function render( $post ) {
		wp_nonce_field( 'teach_live', 'teach_live_nonce' );
		$g       = static function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, '_teach_live_' . $k, true );
		};
		$courses = get_posts( array( 'post_type' => 'lp_course', 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC' ) );
		echo '<p><label><strong>Course</strong><br><select name="tl_course" style="min-width:320px"><option value="0">(none: visible to every signed-in user)</option>';
		foreach ( $courses as $c ) {
			printf( '<option value="%d"%s>%s</option>', $c->ID, selected( (int) $g( 'course' ), $c->ID, false ), esc_html( Courses::plain( get_the_title( $c ) ) ) );
		}
		echo '</select></label></p>';
		printf( '<p><label><strong>Starts</strong> (site time zone)<br><input type="datetime-local" name="tl_start" value="%s"></label></p>', esc_attr( $g( 'start' ) ) );
		printf( '<p><label><strong>Duration (minutes)</strong><br><input type="number" min="5" max="600" name="tl_duration" value="%s"></label></p>', esc_attr( $g( 'duration' ) ?: '60' ) );
		printf( '<p><label><input type="checkbox" name="tl_weekly" value="yes"%s> <strong>Repeats every week</strong></label> until <input type="date" name="tl_until" value="%s"></p>', checked( 'yes', $g( 'weekly' ), false ), esc_attr( $g( 'until' ) ) );
		printf( '<p><label><strong>Zoom link</strong> (https)<br><input type="url" name="tl_zoom" style="width:100%%" value="%s"></label></p>', esc_attr( $g( 'zoom' ) ) );
		printf( '<p><label><strong>Passcode</strong> (optional)<br><input type="text" name="tl_pass" value="%s"></label></p>', esc_attr( $g( 'pass' ) ) );
		printf( '<p><label><strong>Note for students</strong> (optional)<br><input type="text" name="tl_note" style="width:100%%" value="%s"></label></p>', esc_attr( $g( 'note' ) ) );
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['teach_live_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['teach_live_nonce'] ) ), 'teach_live' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$p = static function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$start = $p( 'tl_start' );
		update_post_meta( $post_id, '_teach_live_course', (int) $p( 'tl_course' ) );
		update_post_meta( $post_id, '_teach_live_start', preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $start ) ? $start : '' );
		update_post_meta( $post_id, '_teach_live_duration', max( 5, min( 600, (int) $p( 'tl_duration' ) ) ) );
		update_post_meta( $post_id, '_teach_live_weekly', 'yes' === $p( 'tl_weekly' ) ? 'yes' : 'no' );
		$until = $p( 'tl_until' );
		update_post_meta( $post_id, '_teach_live_until', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ? $until : '' );
		$zoom = esc_url_raw( $p( 'tl_zoom' ), array( 'https' ) );
		update_post_meta( $post_id, '_teach_live_zoom', $zoom );
		update_post_meta( $post_id, '_teach_live_pass', mb_substr( $p( 'tl_pass' ), 0, 40 ) );
		update_post_meta( $post_id, '_teach_live_note', mb_substr( $p( 'tl_note' ), 0, 200 ) );
	}

	/* ------------------------------------------------------------ expansion */

	/**
	 * Pure: start timestamps (UTC) of the occurrences overlapping [from, to]. Weekly repeats keep the local wall-clock time.
	 *
	 * @param \DateTimeInterface $start Local start.
	 */
	public static function occurrences( \DateTimeInterface $start, $duration_s, $weekly, $until_ts, $from, $to ) {
		$out = array();
		$cur = \DateTime::createFromInterface( $start );
		for ( $i = 0; $i < 400; $i++ ) {
			$ts = $cur->getTimestamp();
			if ( $ts > $to || ( $until_ts && $ts > $until_ts ) ) {
				break;
			}
			if ( $ts + $duration_s >= $from ) {
				$out[] = $ts;
			}
			if ( ! $weekly ) {
				break;
			}
			$cur->modify( '+1 week' );
		}
		return $out;
	}

	public static function register_routes() {
		register_rest_route( TEACH_APP_API_NAMESPACE, '/live', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'list_sessions' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => array(
				'days' => array( 'type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 120 ),
			),
		) );
	}

	public static function list_sessions( \WP_REST_Request $request ) {
		$tz   = wp_timezone();
		$from = time() - 2 * HOUR_IN_SECONDS;
		$to   = time() + (int) $request['days'] * DAY_IN_SECONDS;
		$out  = array();
		$ids  = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			$course_id = (int) get_post_meta( $id, '_teach_live_course', true );
			if ( $course_id ) {
				$course = get_post( $course_id );
				// Only people who can read the course see its live classes (and only live courses).
				if ( ! Courses::is_live( $course ) || ! Access::for_course( $course_id )['read'] ) {
					continue;
				}
			}
			$raw = (string) get_post_meta( $id, '_teach_live_start', true );
			$d   = $raw ? date_create( $raw, $tz ) : false;
			if ( ! $d ) {
				continue;
			}
			$dur   = (int) get_post_meta( $id, '_teach_live_duration', true ) ?: 60;
			$until = (string) get_post_meta( $id, '_teach_live_until', true );
			$u_ts  = $until ? ( date_create( $until . ' 23:59:59', $tz ) ?: null ) : null;
			$zoom  = (string) get_post_meta( $id, '_teach_live_zoom', true );
			foreach ( self::occurrences( $d, $dur * 60, 'yes' === get_post_meta( $id, '_teach_live_weekly', true ), $u_ts ? $u_ts->getTimestamp() : 0, $from, $to ) as $ts ) {
				$out[] = array(
					'id'       => $id . '-' . $ts,
					'title'    => Courses::plain( get_the_title( $id ) ),
					'course'   => $course_id ? array( 'id' => $course_id, 'title' => Courses::plain( get_the_title( $course_id ) ) ) : null,
					'start'    => gmdate( 'c', $ts ),
					'end'      => gmdate( 'c', $ts + $dur * 60 ),
					'zoom_url' => 0 === strpos( $zoom, 'https://' ) ? $zoom : null,
					'passcode' => (string) get_post_meta( $id, '_teach_live_pass', true ) ?: null,
					'note'     => (string) get_post_meta( $id, '_teach_live_note', true ) ?: null,
				);
			}
		}
		usort( $out, static function ( $a, $b ) {
			return strcmp( $a['start'], $b['start'] );
		} );
		return rest_ensure_response( array( 'items' => $out ) );
	}
}
