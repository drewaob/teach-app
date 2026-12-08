<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Opening / closing rules for lessons and exams. Students are bound by them, staff (admin, owner, granted moderator) are not.
 * Sources: this plugin's own "Opens / Closes" fields on the item, LearnPress' own view decision when it says no,
 * and the `teach_app_item_availability` filter for site-specific rules.
 */
class Availability {

	const META_OPENS  = '_teach_app_opens';
	const META_CLOSES = '_teach_app_closes';

	/** Pure: 'not_open' | 'closed' | null. Timestamps in UTC, 0 = no limit. */
	public static function window( $opens, $closes, $now ) {
		if ( $opens && $now < $opens ) {
			return 'not_open';
		}
		if ( $closes && $now > $closes ) {
			return 'closed';
		}
		return null;
	}

	private static function ts( $item_id, $key ) {
		$raw = (string) get_post_meta( $item_id, $key, true );
		if ( '' === $raw ) {
			return 0;
		}
		$d = date_create( $raw, wp_timezone() );
		return $d ? $d->getTimestamp() : 0;
	}

	/** @return array{state:?string,opens:?int,closes:?int} state null = available. */
	public static function status( $item_id, $course_id ) {
		if ( ! function_exists( 'wp_timezone' ) ) {
			return array( 'state' => null, 'opens' => null, 'closes' => null );
		}
		$opens  = self::ts( $item_id, self::META_OPENS );
		$closes = self::ts( $item_id, self::META_CLOSES );
		$state  = self::window( $opens, $closes, time() );
		if ( ! $state && function_exists( 'learn_press_get_user' ) ) {
			// LearnPress' own decision (content drip, prerequisites...). Only an explicit "no" blocks.
			try {
				$user = learn_press_get_user( get_current_user_id() );
				if ( $user && method_exists( $user, 'can_view_item' ) ) {
					$r = $user->can_view_item( $item_id, $course_id );
					if ( is_object( $r ) && isset( $r->flag ) && false === $r->flag && ! empty( $r->message ) ) {
						$state = 'restricted';
					}
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$state = apply_filters( 'teach_app_item_availability', $state, $item_id, $course_id, get_current_user_id() );
		return array( 'state' => $state, 'opens' => $opens ?: null, 'closes' => $closes ?: null );
	}

	/** WP_Error for students when the item is not available, else null. Staff are never blocked. */
	public static function gate( $item_id, $course_id ) {
		$access = Access::for_course( $course_id );
		if ( 'enrolled' !== $access['reason'] ) {
			return null;
		}
		$s = self::status( $item_id, $course_id );
		if ( ! $s['state'] ) {
			return null;
		}
		$code = 'not_open' === $s['state'] ? 'not_open' : ( 'closed' === $s['state'] ? 'closed' : 'restricted' );
		return new \WP_Error( $code, 'This item is not available right now.', array( 'status' => 403, 'opens' => $s['opens'], 'closes' => $s['closes'] ) );
	}

	/* ------------------------------------------------------------ admin fields */

	public static function init_admin() {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
	}

	public static function add_box() {
		foreach ( array( 'lp_quiz', 'lp_lesson' ) as $type ) {
			add_meta_box( 'teach_app_window', 'TEACH app: opening and closing', array( self::class, 'render' ), $type, 'side' );
		}
	}

	public static function render( $post ) {
		wp_nonce_field( 'teach_app_window', 'teach_app_window_nonce' );
		foreach ( array( self::META_OPENS => 'Opens at', self::META_CLOSES => 'Closes at' ) as $key => $label ) {
			$v = (string) get_post_meta( $post->ID, $key, true );
			printf(
				'<p><label>%s<br><input type="datetime-local" name="%s" value="%s" style="width:100%%"></label></p>',
				esc_html( $label ),
				esc_attr( $key ),
				esc_attr( $v )
			);
		}
		echo '<p class="description">Site time zone. Students cannot open this item outside the window; staff always can. Leave empty for no limit.</p>';
	}

	public static function save( $post_id, $post ) {
		if ( ! in_array( $post->post_type, array( 'lp_quiz', 'lp_lesson' ), true ) || ! isset( $_POST['teach_app_window_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['teach_app_window_nonce'] ) ), 'teach_app_window' )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array( self::META_OPENS, self::META_CLOSES ) as $key ) {
			$v = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( '' === $v || preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v ) ) {
				'' === $v ? delete_post_meta( $post_id, $key ) : update_post_meta( $post_id, $key, $v );
			}
		}
	}
}
