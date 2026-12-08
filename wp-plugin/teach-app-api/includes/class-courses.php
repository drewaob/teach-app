<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/**
 * Course catalog and course sheet, with `_teach_i18n` already resolved for ?lang=.
 *
 * Only public information is returned here (titles, presentation, curriculum titles, price).
 * Lesson/quiz content is never part of these responses.
 */
class Courses {

	const POST_TYPE = 'lp_course';
	const TAXONOMY  = 'course_category';
	const META_I18N = '_teach_i18n';

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		// Courses are not duplicated per language: do not let WPML filter our queries by ?lang=.
		add_filter( 'rest_pre_dispatch', array( self::class, 'neutralize_wpml' ), 5, 3 );
	}

	public static function neutralize_wpml( $result, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . TEACH_APP_API_NAMESPACE ) ) {
			do_action( 'wpml_switch_language', 'all' );
		}
		return $result;
	}

	public static function register_routes() {
		$ns   = TEACH_APP_API_NAMESPACE;
		$lang = array(
			'type'              => 'string',
			'default'           => 'en',
			'sanitize_callback' => array( I18n_Resolver::class, 'normalize_lang' ),
		);
		register_rest_route( $ns, '/categories', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'categories' ),
			'permission_callback' => '__return_true',
			'args'                => array( 'lang' => $lang ),
		) );
		register_rest_route( $ns, '/courses', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'list_courses' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'lang'     => $lang,
				'category' => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
				'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				'page'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
			),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'get_course' ),
			'permission_callback' => '__return_true',
			'args'                => array( 'lang' => $lang ),
		) );
		register_rest_route( $ns, '/me/courses', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'my_courses' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => array(
				'lang'     => $lang,
				'page'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
			),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/enroll', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'enroll' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	/** "Live" = published and not password protected. Drafts, scheduled, private and trashed courses never appear. */
	/** Plain text for titles/names: WordPress stores &amp; &#8211; etc. entity-encoded. */
	public static function plain( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		return trim( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public static function is_live( $post ) {
		return $post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/* ----------------------------------------------------------------- helpers */

	private static function i18n_meta( $course_id ) {
		return I18n_Resolver::parse_meta( get_post_meta( $course_id, self::META_I18N, true ) );
	}

	/** Term id translated through WPML when a translation exists, else the original. */
	private static function term_name( $term, $lang ) {
		if ( 'en' !== $lang && has_filter( 'wpml_object_id' ) ) {
			$translated = apply_filters( 'wpml_object_id', $term->term_id, self::TAXONOMY, false, $lang );
			if ( $translated ) {
				$t = get_term( (int) $translated, self::TAXONOMY );
				if ( $t && ! is_wp_error( $t ) ) {
					return self::plain( $t->name );
				}
			}
		}
		return self::plain( $term->name );
	}

	private static function parse_duration( $raw ) {
		if ( is_string( $raw ) && preg_match( '/^\s*(\d+)\s*(minute|hour|day|week|month|year)s?\s*$/i', $raw, $m ) ) {
			return array( 'value' => (int) $m[1], 'unit' => strtolower( $m[2] ) );
		}
		return null;
	}

	private static function price_info( $course_id ) {
		$price = 0.0;
		if ( function_exists( 'learn_press_get_course' ) ) {
			$course = learn_press_get_course( $course_id );
			if ( $course && method_exists( $course, 'get_price' ) ) {
				$price = (float) $course->get_price();
			}
		} else {
			$price = (float) get_post_meta( $course_id, '_lp_price', true );
		}
		$label = '';
		if ( $price > 0 ) {
			$label = function_exists( 'learn_press_format_price' )
				? learn_press_format_price( $price, true )
				: number_format_i18n( $price, 2 );
			$label = trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) );
		}
		return array( $price, $label );
	}

	public static function is_enrolled( $course_id ) {
		$uid = get_current_user_id();
		if ( ! $uid || ! function_exists( 'learn_press_get_user' ) ) {
			return false;
		}
		$user = learn_press_get_user( $uid );
		if ( ! $user ) {
			return false;
		}
		foreach ( array( 'has_enrolled_or_finished', 'has_enrolled_course' ) as $method ) {
			if ( method_exists( $user, $method ) ) {
				return (bool) $user->$method( $course_id );
			}
		}
		return false;
	}

	private static function summary( \WP_Post $post, $lang, array $i18n ) {
		list( $price, $label ) = self::price_info( $post->ID );
		$terms                 = get_the_terms( $post->ID, self::TAXONOMY );
		$author                = get_userdata( (int) $post->post_author );
		$access                = Access::for_course( $post->ID );
		return array(
			'id'          => (int) $post->ID,
			'title'       => I18n_Resolver::title( $i18n, $lang, self::plain( get_the_title( $post ) ) ),
			'image'       => get_the_post_thumbnail_url( $post, 'large' ) ?: null,
			'price'       => $price,
			'price_label' => $label,
			'is_free'     => $price <= 0,
			'duration'    => self::parse_duration( get_post_meta( $post->ID, '_lp_duration', true ) ),
			'instructor'  => $author ? array(
				'id'     => (int) $author->ID,
				'name'   => $author->display_name,
				'avatar' => get_avatar_url( $author->ID, array( 'size' => 96 ) ) ?: null,
			) : null,
			'categories'  => is_array( $terms ) ? array_map( static function ( $t ) use ( $lang ) {
				return array( 'id' => (int) $t->term_id, 'name' => self::term_name( $t, $lang ), 'slug' => $t->slug );
			}, $terms ) : array(),
			'enrolled'    => 'enrolled' === $access['reason'],
			'can_read'    => $access['read'],
			'can_edit'    => $access['edit'],
			'access'      => $access['reason'],
		);
	}

	/* ------------------------------------------------------------------ routes */

	public static function categories( \WP_REST_Request $request ) {
		global $wpdb;
		$lang  = $request['lang'];
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'orderby' => 'term_order' ) );
		if ( is_wp_error( $terms ) ) {
			return rest_ensure_response( array() );
		}
		// Live courses per category (published, no password), then rolled up to parent categories.
		$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT tt.term_id AS term_id, COUNT(DISTINCT p.ID) AS c
			 FROM {$wpdb->term_taxonomy} tt
			 JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			 JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
			 WHERE tt.taxonomy = %s GROUP BY tt.term_id",
			self::POST_TYPE,
			self::TAXONOMY
		) );
		$parents = array();
		foreach ( $terms as $t ) {
			$parents[ (int) $t->term_id ] = (int) $t->parent;
		}
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$id = (int) $row->term_id;
			for ( $guard = 0; $id && $guard < 10; $guard++ ) {
				$counts[ $id ] = ( $counts[ $id ] ?? 0 ) + (int) $row->c;
				$id            = $parents[ $id ] ?? 0;
			}
		}
		$out = array();
		foreach ( $terms as $t ) {
			if ( 'archives-courses' === $t->slug || empty( $counts[ (int) $t->term_id ] ) ) {
				continue; // Legacy archive category, or a category with no live course.
			}
			$out[] = array(
				'id'     => (int) $t->term_id,
				'name'   => self::term_name( $t, $lang ),
				'slug'   => $t->slug,
				'parent' => (int) $t->parent,
				'count'  => (int) $counts[ (int) $t->term_id ],
			);
		}
		return rest_ensure_response( $out );
	}

	private static function search_ids( $term, $lang ) {
		global $wpdb;
		$ids = get_posts( array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			's'                => $term,
			'fields'           => 'ids',
			'posts_per_page'   => 200,
			'suppress_filters' => true,
			'has_password'     => false,
		) );
		// Also match translated titles stored in _teach_i18n.
		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$more = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
			 JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s AND p.post_status = 'publish' AND p.post_password = ''
			 WHERE pm.meta_key = %s AND pm.meta_value LIKE %s LIMIT 200",
			self::POST_TYPE,
			self::META_I18N,
			$like
		) );
		return array_values( array_unique( array_map( 'intval', array_merge( $ids, $more ) ) ) );
	}

	public static function list_courses( \WP_REST_Request $request ) {
		$lang     = $request['lang'];
		$per_page = min( 50, max( 1, (int) $request['per_page'] ) );
		$args     = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			'posts_per_page'   => $per_page,
			'paged'            => max( 1, (int) $request['page'] ),
			'orderby'          => 'menu_order date',
			'order'            => 'ASC',
			'suppress_filters' => true,
			'has_password'     => false,
		);
		if ( $request['category'] ) {
			$args['tax_query'] = array( array(
				'taxonomy'         => self::TAXONOMY,
				'terms'            => (int) $request['category'],
				'include_children' => true,
			) );
		}
		if ( '' !== (string) $request['search'] ) {
			$ids                = self::search_ids( (string) $request['search'], $lang );
			$args['post__in']   = $ids ? $ids : array( 0 );
		}
		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::summary( $post, $lang, self::i18n_meta( $post->ID ) );
		}
		return rest_ensure_response( array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		) );
	}

	private static function curriculum( $course_id, $lang, array $i18n ) {
		global $wpdb;
		$sections = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT section_id, section_name FROM {$wpdb->prefix}learnpress_sections WHERE section_course_id = %d ORDER BY section_order ASC",
			$course_id
		) );
		$out   = array();
		$count = 0;
		foreach ( (array) $sections as $s ) {
			if ( I18n_Resolver::is_hidden( $i18n, $lang, (int) $s->section_id, $s->section_name ) ) {
				continue; // Hidden sections are removed from the response, not just flagged.
			}
			$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT item_id, item_type FROM {$wpdb->prefix}learnpress_section_items WHERE section_id = %d ORDER BY item_order ASC",
				$s->section_id
			) );
			$items = array();
			foreach ( (array) $rows as $row ) {
				$item = get_post( (int) $row->item_id );
				if ( ! $item || 'publish' !== $item->post_status ) {
					continue;
				}
				$items[] = array(
					'id'       => (int) $item->ID,
					'type'     => preg_replace( '/^lp_/', '', $row->item_type ),
					'title'    => self::plain( get_the_title( $item ) ),
					'preview'  => 'yes' === get_post_meta( $item->ID, '_lp_preview', true ),
					'duration' => get_post_meta( $item->ID, '_lp_duration', true ) ?: null,
				);
			}
			$count += count( $items );
			$out[]  = array(
				'id'    => (int) $s->section_id,
				'title' => self::plain( I18n_Resolver::section_title( $i18n, $lang, $s->section_name ) ),
				'items' => $items,
			);
		}
		return array( $out, $count );
	}

	public static function get_course( \WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! self::is_live( $post ) ) {
			return new \WP_Error( 'not_found', 'Course not found.', array( 'status' => 404 ) );
		}
		$lang                    = $request['lang'];
		$i18n                    = self::i18n_meta( $post->ID );
		$data                    = self::summary( $post, $lang, $i18n );
		list( $sections, $count ) = self::curriculum( $post->ID, $lang, $i18n );
		$original_html           = wp_kses_post( wpautop( $post->post_content ) );
		// Files / links of the presentation (programme PDFs...) become native rows instead of dead text.
		$parsed                  = Lesson_Parser::parse( I18n_Resolver::html( $i18n, $lang, $original_html ) );
		$data['html']            = wp_kses_post( $parsed['html'] );
		$data['resources']       = array_values( array_filter( $parsed['media'], static function ( $m ) {
			return in_array( $m['type'], array( 'pdf', 'drive', 'file', 'link', 'audio' ), true );
		} ) );
		$data['intro_media']     = array_values( array_filter( $parsed['media'], static function ( $m ) {
			return in_array( $m['type'], array( 'youtube', 'vimeo', 'video' ), true );
		} ) );
		$access = Access::for_course( $post->ID );
		if ( $access['read'] ) {
			$done = Lessons::completed_ids( $post->ID, get_current_user_id() );
			foreach ( $sections as &$sec ) {
				foreach ( $sec['items'] as &$it ) {
					$it['completed'] = isset( $done[ $it['id'] ] );
				}
			}
			unset( $sec, $it );
			$data['progress'] = Lessons::progress( Lessons::ordered_items( $post->ID ), $done );
		}
		$data['sections']        = $sections;
		$data['lessons_count']   = $count;
		$data['can_enroll_in_app'] = ( $data['is_free'] && ! $data['can_read'] );
		return rest_ensure_response( $data );
	}

	public static function enroll( \WP_REST_Request $request ) {
		$course_id = (int) $request['id'];
		$post      = get_post( $course_id );
		if ( ! self::is_live( $post ) ) {
			return new \WP_Error( 'not_found', 'Course not found.', array( 'status' => 404 ) );
		}
		list( $price ) = self::price_info( $course_id );
		if ( $price > 0 ) {
			// Paid courses are bought on the website (store rules): never enrolled from the app.
			return new \WP_Error( 'payment_required', 'This course is available on the website.', array( 'status' => 403 ) );
		}
		if ( Access::for_course( $course_id )['read'] ) {
			return rest_ensure_response( array( 'enrolled' => true ) ); // Already has access (enrolled, or admin / instructor / moderator).
		}
		$register_as = 'visitor' === $request->get_param( 'register_as' ) ? 'visitor' : 'student';
		$user        = function_exists( 'learn_press_get_user' ) ? learn_press_get_user( get_current_user_id() ) : null;
		if ( ! $user || ! method_exists( $user, 'enroll' ) ) {
			return new \WP_Error( 'enroll_unavailable', 'Enrollment is unavailable.', array( 'status' => 501 ) );
		}
		$result = $user->enroll( $course_id );
		if ( is_wp_error( $result ) || false === $result ) {
			return new \WP_Error( 'enroll_failed', 'Enrollment failed.', array( 'status' => 400 ) );
		}
		// Record the Student / Visitor choice on the enrollment (same meta the website form writes: verify on staging).
		if ( function_exists( 'learn_press_update_user_item_meta' ) && method_exists( $user, 'get_course_data' ) ) {
			$data = $user->get_course_data( $course_id );
			if ( $data && method_exists( $data, 'get_user_item_id' ) ) {
				learn_press_update_user_item_meta( $data->get_user_item_id(), 'register_as', $register_as );
			}
		}
		return rest_ensure_response( array( 'enrolled' => true ) );
	}

	/** Course ids the current user can read: enrolled, owned (instructor), granted (moderator); everything for admins. */
	private static function my_course_ids( \WP_User $user ) {
		global $wpdb;
		$flags = Access::role_flags( $user );
		if ( $flags['admin'] ) {
			return null; // null = all live courses.
		}
		$ids = array();
		// Enrollments: candidates from LearnPress, then confirmed through Access (never trust the raw table alone).
		$rows = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT DISTINCT item_id FROM {$wpdb->prefix}learnpress_user_items WHERE user_id = %d AND item_type = %s",
			$user->ID,
			self::POST_TYPE
		) );
		$ids = array_map( 'intval', (array) $rows );
		if ( $flags['teacher'] ) {
			$ids = array_merge( $ids, get_posts( array(
				'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'author' => $user->ID,
				'fields' => 'ids', 'posts_per_page' => 500, 'suppress_filters' => true,
			) ), get_posts( array(
				'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 500,
				'suppress_filters' => true, 'meta_key' => Access::META_CO_TEACHER, 'meta_value' => $user->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
			) ) );
		}
		if ( $flags['moderator'] ) {
			$ids = array_merge( $ids, get_posts( array(
				'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 500,
				'suppress_filters' => true, 'meta_key' => Access::META_MODERATORS, 'meta_value' => $user->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
			) ) );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	public static function my_courses( \WP_REST_Request $request ) {
		$lang = $request['lang'];
		$user = wp_get_current_user();
		$ids  = self::my_course_ids( $user );
		$args = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => 500,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);
		if ( null !== $ids ) {
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		$items = array();
		foreach ( ( new \WP_Query( $args ) )->posts as $post ) {
			$summary = self::summary( $post, $lang, self::i18n_meta( $post->ID ) );
			if ( $summary['can_read'] ) { // Final check: only what the user may really read.
				$items[] = $summary;
			}
		}
		$per_page = min( 50, max( 1, (int) $request['per_page'] ) );
		$total    = count( $items );
		$page     = max( 1, (int) $request['page'] );
		return rest_ensure_response( array(
			'items' => array_slice( $items, ( $page - 1 ) * $per_page, $per_page ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		) );
	}
}
