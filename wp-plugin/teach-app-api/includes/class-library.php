<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Coptic Library (post type teach_resource): browse, search (FR/EN/AR aliases), files. */
class Library {

	const POST_TYPE = 'teach_resource';
	const TAXES     = array(
		'shelf'    => 'resource_shelf',
		'language' => 'resource_language',
		'type'     => 'resource_type',
		'author'   => 'resource_author',
		'subject'  => 'resource_subject',
	);

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns = TEACH_APP_API_NAMESPACE;
		register_rest_route( $ns, '/library/filters', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'filters' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/library', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'items' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'search'   => array( 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				'shelf'    => array( 'type' => 'integer', 'default' => 0 ),
				'language' => array( 'type' => 'integer', 'default' => 0 ),
				'type'     => array( 'type' => 'integer', 'default' => 0 ),
				'author'   => array( 'type' => 'integer', 'default' => 0 ),
				'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
			),
		) );
		register_rest_route( $ns, '/library/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'item' ),
			'permission_callback' => '__return_true',
		) );
	}

	private static function terms( $key ) {
		$terms = get_terms( array( 'taxonomy' => self::TAXES[ $key ], 'hide_empty' => true, 'number' => 'author' === $key ? 300 : 0, 'orderby' => 'count', 'order' => 'DESC' ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_values( array_map( static function ( $t ) {
			return array( 'id' => (int) $t->term_id, 'name' => Courses::plain( $t->name ), 'slug' => $t->slug, 'parent' => (int) $t->parent, 'count' => (int) $t->count );
		}, $terms ) );
	}

	public static function filters() {
		$out = array();
		$plural = array( 'shelf' => 'shelves', 'language' => 'languages', 'type' => 'types', 'author' => 'authors', 'subject' => 'subjects' );
		foreach ( $plural as $k => $key ) {
			$out[ $key ] = self::terms( $k );
		}
		return rest_ensure_response( $out );
	}

	/** Title / author-name search over all spelling variants. */
	public static function search_where( $where, $query ) {
		global $wpdb;
		$term = $query->get( 'teach_search' );
		if ( ! $term ) {
			return $where;
		}
		$like = array();
		foreach ( Search_Aliases::variants( $term ) as $v ) {
			$l      = '%' . $wpdb->esc_like( $v ) . '%';
			$like[] = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", $l );
			$like[] = $wpdb->prepare(
				"{$wpdb->posts}.ID IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ('resource_author','resource_subject') AND t.name LIKE %s)",
				$l
			);
		}
		return $where . ' AND (' . implode( ' OR ', $like ) . ')';
	}

	private static function summary( \WP_Post $p ) {
		$names = static function ( $tax ) use ( $p ) {
			$t = get_the_terms( $p->ID, $tax );
			return is_array( $t ) ? array_map( static function ( $x ) {
				return Courses::plain( $x->name );
			}, $t ) : array();
		};
		$type = $names( self::TAXES['type'] );
		return array(
			'id'       => $p->ID,
			'title'    => Courses::plain( get_the_title( $p ) ),
			'image'    => get_the_post_thumbnail_url( $p, 'medium' ) ?: null,
			'type'     => $type[0] ?? null,
			'language' => ( $names( self::TAXES['language'] ) )[0] ?? null,
			'shelf'    => ( $names( self::TAXES['shelf'] ) )[0] ?? null,
			'authors'  => $names( self::TAXES['author'] ),
		);
	}

	public static function items( \WP_REST_Request $request ) {
		$tax_query = array();
		foreach ( array( 'shelf', 'language', 'type', 'author' ) as $k ) {
			if ( (int) $request[ $k ] ) {
				$tax_query[] = array( 'taxonomy' => self::TAXES[ $k ], 'field' => 'term_id', 'terms' => (int) $request[ $k ], 'include_children' => 'shelf' === $k );
			}
		}
		$args = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => (int) $request['per_page'],
			'paged'            => (int) $request['page'],
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => false,
			'tax_query'        => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery
			'teach_search'     => $request['search'],
		);
		add_filter( 'posts_where', array( self::class, 'search_where' ), 10, 2 );
		$q = new \WP_Query( $args );
		remove_filter( 'posts_where', array( self::class, 'search_where' ), 10 );
		return rest_ensure_response( array(
			'items' => array_map( array( self::class, 'summary' ), $q->posts ),
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
		) );
	}

	/** Meta keys that never hold a library file. */
	private static function skip_key( $key ) {
		return (bool) preg_match( '/^(_edit_|_wp_(?!attached)|_yoast|_thumbnail|rank_math|_elementor|_oembed|_menu_|_encloseme|_pingme|_dp_|wpml)/i', $key );
	}

	/** Candidate [url, title] pairs found in a post's meta (key names are not assumed). */
	public static function meta_candidates( \WP_Post $p ) {
		$candidates = array();
		foreach ( (array) get_post_meta( $p->ID ) as $key => $values ) {
			if ( self::skip_key( $key ) ) {
				continue;
			}
			foreach ( (array) $values as $v ) {
				$v = maybe_unserialize( $v );
				$flat = array();
				if ( is_array( $v ) ) {
					array_walk_recursive( $v, static function ( $x ) use ( &$flat ) {
						$flat[] = $x;
					} );
				} else {
					$flat = array( $v );
				}
				foreach ( $flat as $x ) {
					$x = is_string( $x ) ? trim( $x ) : $x;
					if ( is_numeric( $x ) && (int) $x > 0 && 'attachment' === get_post_type( (int) $x ) ) {
						$url = wp_get_attachment_url( (int) $x );
						if ( $url ) {
							$candidates[] = array( $url, get_the_title( (int) $x ) );
						}
					} elseif ( is_string( $x ) && preg_match( '#^https?://#i', $x ) ) {
						$candidates[] = array( $x, '' );
					}
				}
			}
		}
		return $candidates;
	}

	/** Files of a resource: every URL / attachment found in its meta and content. */
	public static function files( \WP_Post $p ) {
		$candidates = self::meta_candidates( $p );
		$html  = $p->post_content;
		$media = array();
		$seen  = array();
		foreach ( $candidates as $c ) {
			$html .= '<p><a href="' . esc_url( $c[0] ) . '">' . esc_html( $c[1] ) . '</a></p>';
		}
		$parsed = Lesson_Parser::parse( $html );
		foreach ( $parsed['media'] as $m ) {
			$k = $m['type'] . '|' . ( $m['id'] ?? $m['url'] );
			if ( isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			if ( '' === $m['title'] ) {
				$m['title'] = Courses::plain( get_the_title( $p ) );
			}
			$media[] = $m;
		}
		return $media;
	}

	public static function item( \WP_REST_Request $request ) {
		$p = get_post( (int) $request['id'] );
		if ( ! $p || self::POST_TYPE !== $p->post_type || 'publish' !== $p->post_status || post_password_required( $p ) ) {
			return new \WP_Error( 'not_found', 'Resource not found.', array( 'status' => 404 ) );
		}
		$data          = self::summary( $p );
		$data['html']  = wp_kses_post( wpautop( $p->post_content ) );
		$data['media'] = self::files( $p );
		return rest_ensure_response( $data );
	}
}
