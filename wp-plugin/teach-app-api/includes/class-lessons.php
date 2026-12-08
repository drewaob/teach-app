<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/**
 * Lesson content and progress. Content is only returned after a server-side access check
 * (enrolled / admin / owner / granted moderator, or a lesson flagged as free preview).
 */
class Lessons {

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns   = TEACH_APP_API_NAMESPACE;
		$lang = array( 'type' => 'string', 'default' => 'en', 'sanitize_callback' => 'sanitize_key' );
		register_rest_route( $ns, '/lessons/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'get_lesson' ),
			'permission_callback' => '__return_true', // Access is decided per lesson (free previews are public).
			'args'                => array( 'lang' => $lang ),
		) );
		register_rest_route( $ns, '/lessons/(?P<id>\d+)/complete', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'complete' ),
			'permission_callback' => static function () {
				return is_user_logged_in();
			},
		) );
	}

	/** Course that contains this lesson (0 when orphaned). */
	public static function course_of( $item_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT s.section_course_id FROM {$wpdb->prefix}learnpress_section_items i
			 JOIN {$wpdb->prefix}learnpress_sections s ON s.section_id = i.section_id
			 WHERE i.item_id = %d LIMIT 1",
			$item_id
		) );
	}

	/** Ordered list of [id, type] for all published items of a course. */
	public static function ordered_items( $course_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT i.item_id, i.item_type FROM {$wpdb->prefix}learnpress_section_items i
			 JOIN {$wpdb->prefix}learnpress_sections s ON s.section_id = i.section_id
			 WHERE s.section_course_id = %d ORDER BY s.section_order ASC, i.item_order ASC",
			$course_id
		) );
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( 'publish' === get_post_status( (int) $r->item_id ) ) {
				$out[] = array( 'id' => (int) $r->item_id, 'type' => preg_replace( '/^lp_/', '', $r->item_type ) );
			}
		}
		return $out;
	}

	/** Completed item ids of a user in a course, keyed by id => true. */
	public static function completed_ids( $course_id, $user_id ) {
		global $wpdb;
		if ( ! $user_id ) {
			return array();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT item_id FROM {$wpdb->prefix}learnpress_user_items
			 WHERE user_id = %d AND ref_id = %d AND ref_type = 'lp_course' AND status IN ('completed','finished','passed')",
			$user_id,
			$course_id
		) );
		return array_fill_keys( array_map( 'intval', (array) $ids ), true );
	}

	private static function can_open( $course_id, $item_id ) {
		if ( Access::for_course( $course_id )['read'] ) {
			return true;
		}
		return 'yes' === get_post_meta( $item_id, '_lp_preview', true );
	}

	public static function get_lesson( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post || 'lp_lesson' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'not_found', 'Lesson not found.', array( 'status' => 404 ) );
		}
		$course_id = self::course_of( $id );
		$course    = $course_id ? get_post( $course_id ) : null;
		if ( ! Courses::is_live( $course ) ) {
			return new \WP_Error( 'not_found', 'Lesson not found.', array( 'status' => 404 ) );
		}
		if ( ! self::can_open( $course_id, $id ) ) {
			return new \WP_Error( 'locked', 'Enroll in this course to open this lesson.', array( 'status' => 403 ) );
		}
		$gate = Availability::gate( $id, $course_id );
		if ( $gate ) {
			return $gate;
		}
		$html   = do_shortcode( wpautop( $post->post_content ) );
		$parsed = Lesson_Parser::parse( $html );
		$parsed['media'] = self::merge_extra_files( $post, $parsed['media'] );
		$items  = self::ordered_items( $course_id );
		$pos    = null;
		foreach ( $items as $i => $it ) {
			if ( $it['id'] === $id ) {
				$pos = $i;
			}
		}
		$uid  = get_current_user_id();
		$done = self::completed_ids( $course_id, $uid );
		return rest_ensure_response( array(
			'id'         => $id,
			'course_id'  => $course_id,
			'title'      => Courses::plain( get_the_title( $post ) ),
			'html'       => wp_kses_post( $parsed['html'] ),
			'media'      => $parsed['media'],
			'completed'  => isset( $done[ $id ] ),
			'can_complete' => $uid && Access::for_course( $course_id )['reason'] === 'enrolled',
			'prev'       => ( null !== $pos && $pos > 0 ) ? $items[ $pos - 1 ] : null,
			'next'       => ( null !== $pos && $pos < count( $items ) - 1 ) ? $items[ $pos + 1 ] : null,
		) );
	}

	/** LearnPress "materials" (own table) of an item: [url, title] pairs. */
	public static function materials( $item_id ) {
		global $wpdb;
		$out = array();
		foreach ( array( 'learnpress_files', 'learnpress_material', 'learnpress_materials' ) as $t ) {
			$table = $wpdb->prefix . $t;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.PreparedSQL
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d", $item_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( (array) $rows as $r ) {
				$path = isset( $r['file_path'] ) ? (string) $r['file_path'] : '';
				if ( '' === $path ) {
					continue;
				}
				if ( ! preg_match( '#^https?://#i', $path ) ) {
					$up   = wp_upload_dir();
					$path = trailingslashit( $up['baseurl'] ) . ltrim( $path, '/' );
				}
				$out[] = array( $path, isset( $r['file_name'] ) ? (string) $r['file_name'] : '' );
			}
		}
		return $out;
	}

	/** Adds files stored outside the lesson text (LearnPress materials, post meta) as extra resource rows. */
	private static function merge_extra_files( \WP_Post $post, array $media ) {
		$seen = array();
		foreach ( $media as $m ) {
			$seen[ $m['url'] ?? ( $m['id'] ?? '' ) ] = true;
		}
		$extra = array_merge( self::materials( $post->ID ), Library::meta_candidates( $post ) );
		$html  = '';
		foreach ( $extra as $c ) {
			if ( ! isset( $seen[ $c[0] ] ) ) {
				$html .= '<p><a href="' . esc_url( $c[0] ) . '">' . esc_html( $c[1] ) . '</a></p>';
			}
		}
		if ( '' === $html ) {
			return $media;
		}
		foreach ( Lesson_Parser::parse( $html )['media'] as $m ) {
			$k = $m['url'] ?? ( $m['id'] ?? '' );
			if ( ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$media[]    = $m;
			}
		}
		return $media;
	}

	public static function complete( \WP_REST_Request $request ) {
		$id        = (int) $request['id'];
		$post      = get_post( $id );
		$course_id = $post ? self::course_of( $id ) : 0;
		if ( ! $post || 'lp_lesson' !== $post->post_type || ! Courses::is_live( get_post( $course_id ) ) ) {
			return new \WP_Error( 'not_found', 'Lesson not found.', array( 'status' => 404 ) );
		}
		// Only enrolled students record progress (staff previewing a course do not).
		if ( 'enrolled' !== Access::for_course( $course_id )['reason'] ) {
			return new \WP_Error( 'forbidden', 'Progress is only recorded for enrolled students.', array( 'status' => 403 ) );
		}
		$user = function_exists( 'learn_press_get_user' ) ? learn_press_get_user( get_current_user_id() ) : null;
		if ( ! $user || ! method_exists( $user, 'complete_lesson' ) ) {
			return new \WP_Error( 'unavailable', 'Progress is unavailable.', array( 'status' => 501 ) );
		}
		$result = $user->complete_lesson( $id, $course_id );
		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'complete_failed', 'Could not complete this lesson.', array( 'status' => 400 ) );
		}
		$done  = self::completed_ids( $course_id, get_current_user_id() );
		$items = self::ordered_items( $course_id );
		return rest_ensure_response( array(
			'completed' => isset( $done[ $id ] ),
			'progress'  => self::progress( $items, $done ),
		) );
	}

	public static function progress( array $items, array $done ) {
		$total = count( $items );
		$n     = 0;
		foreach ( $items as $it ) {
			if ( isset( $done[ $it['id'] ] ) ) {
				$n++;
			}
		}
		return array( 'done' => $n, 'total' => $total, 'percent' => $total ? (int) round( 100 * $n / $total ) : 0 );
	}
}
