<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Events from The Events Calendar (post type tribe_events). Read-only. */
class Events {

	const POST_TYPE = 'tribe_events';

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns = TEACH_APP_API_NAMESPACE;
		register_rest_route( $ns, '/events', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'list_events' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'past'     => array( 'type' => 'boolean', 'default' => false ),
				'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
			),
		) );
		register_rest_route( $ns, '/events/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'get_event' ),
			'permission_callback' => '__return_true',
		) );
	}

	private static function venue( $event_id ) {
		$vid = (int) get_post_meta( $event_id, '_EventVenueID', true );
		if ( ! $vid || 'publish' !== get_post_status( $vid ) ) {
			return null;
		}
		$parts = array_filter( array(
			get_post_meta( $vid, '_VenueAddress', true ),
			get_post_meta( $vid, '_VenueCity', true ),
			get_post_meta( $vid, '_VenueCountry', true ),
		) );
		return array( 'name' => Courses::plain( get_the_title( $vid ) ), 'address' => implode( ', ', array_map( 'sanitize_text_field', $parts ) ) );
	}

	private static function shape( \WP_Post $p, $full = false ) {
		$out = array(
			'id'      => $p->ID,
			'title'   => Courses::plain( get_the_title( $p ) ),
			'image'   => get_the_post_thumbnail_url( $p, 'large' ) ?: null,
			'start'   => (string) get_post_meta( $p->ID, '_EventStartDate', true ),
			'end'     => (string) get_post_meta( $p->ID, '_EventEndDate', true ),
			'all_day' => 'yes' === get_post_meta( $p->ID, '_EventAllDay', true ),
			'timezone' => (string) get_post_meta( $p->ID, '_EventTimezone', true ),
			'venue'   => self::venue( $p->ID ),
		);
		if ( $full ) {
			$out['html'] = wp_kses_post( wpautop( do_shortcode( $p->post_content ) ) );
			$url         = (string) get_post_meta( $p->ID, '_EventURL', true );
			$out['url']  = preg_match( '#^https?://#i', $url ) ? $url : null;
		}
		return $out;
	}

	private static function live( $post ) {
		return $post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status && ! post_password_required( $post );
	}

	public static function list_events( \WP_REST_Request $request ) {
		$now = current_time( 'mysql' );
		$q   = new \WP_Query( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => (int) $request['per_page'],
			'paged'          => (int) $request['page'],
			'meta_key'       => '_EventStartDate', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'meta_value',
			'order'          => $request['past'] ? 'DESC' : 'ASC',
			'meta_query'     => array( array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'key'     => '_EventEndDate',
				'value'   => $now,
				'compare' => $request['past'] ? '<' : '>=',
				'type'    => 'DATETIME',
			) ),
		) );
		return rest_ensure_response( array(
			'items' => array_map( array( self::class, 'shape' ), $q->posts ),
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
		) );
	}

	public static function get_event( \WP_REST_Request $request ) {
		$p = get_post( (int) $request['id'] );
		if ( ! self::live( $p ) ) {
			return new \WP_Error( 'not_found', 'Event not found.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::shape( $p, true ) );
	}
}
