<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/**
 * Exams. Correct answers never leave the server before the attempt is finished, and only
 * when the quiz allows reviewing results. Attempts are graded server-side; the timer is enforced here.
 */
class Quizzes {

	const META_ATTEMPTS = 'teach_app_quiz_attempts';
	const GRACE         = 30; // Seconds of tolerance on the timer (network latency).

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes() {
		$ns = TEACH_APP_API_NAMESPACE;
		register_rest_route( $ns, '/quizzes/(?P<id>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'info' ),
			'permission_callback' => '__return_true',
			'args'                => array( 'lang' => array( 'type' => 'string', 'default' => 'en', 'sanitize_callback' => 'sanitize_key' ) ),
		) );
		register_rest_route( $ns, '/quizzes/(?P<id>\d+)/start', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'start' ),
			'permission_callback' => static function () {
				return is_user_logged_in();
			},
		) );
		register_rest_route( $ns, '/quizzes/(?P<id>\d+)/finish', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'finish' ),
			'permission_callback' => static function () {
				return is_user_logged_in();
			},
		) );
	}

	private static function load( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'lp_quiz' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'not_found', 'Quiz not found.', array( 'status' => 404 ) );
		}
		$course_id = Lessons::course_of( $post->ID );
		if ( ! Courses::is_live( $course_id ? get_post( $course_id ) : null ) ) {
			return new \WP_Error( 'not_found', 'Quiz not found.', array( 'status' => 404 ) );
		}
		$access = Access::for_course( $course_id );
		if ( ! $access['read'] && 'yes' !== get_post_meta( $post->ID, '_lp_preview', true ) ) {
			return new \WP_Error( 'locked', 'Enroll in this course to open this exam.', array( 'status' => 403 ) );
		}
		return array( $post, $course_id, $access );
	}

	private static function settings( $quiz_id ) {
		$duration = (string) get_post_meta( $quiz_id, '_lp_duration', true ); // "30 minute", "2 hour", "0".
		$seconds  = 0;
		if ( preg_match( '/^(\d+)\s*(minute|hour|day|week)?/i', $duration, $m ) && (int) $m[1] > 0 ) {
			$unit    = strtolower( $m[2] ?? 'minute' );
			$mult    = array( 'minute' => 60, 'hour' => 3600, 'day' => 86400, 'week' => 604800 );
			$seconds = (int) $m[1] * $mult[ $unit ];
		}
		$pass   = get_post_meta( $quiz_id, '_lp_passing_grade', true );
		$retake = get_post_meta( $quiz_id, '_lp_retake_count', true );
		return array(
			'duration'    => $seconds,
			'passing'     => '' === $pass ? 80 : (int) $pass,
			'max_attempts' => '' === $retake ? 1 : ( (int) $retake < 0 ? -1 : (int) $retake + 1 ),
			'review'      => 'yes' === get_post_meta( $quiz_id, '_lp_review', true ),
		);
	}

	/** Questions with answers (including the correct flags: internal use only). */
	private static function questions( $quiz_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT question_id FROM {$wpdb->prefix}learnpress_quiz_questions WHERE quiz_id = %d ORDER BY question_order ASC",
			$quiz_id
		) );
		$out = array();
		foreach ( (array) $ids as $qid ) {
			$q = get_post( (int) $qid );
			if ( ! $q || 'publish' !== $q->post_status ) {
				continue;
			}
			$rows    = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT question_answer_id, title, is_true FROM {$wpdb->prefix}learnpress_question_answers WHERE question_id = %d ORDER BY `order` ASC",
				$q->ID
			) );
			$answers = array();
			foreach ( (array) $rows as $r ) {
				$answers[] = array( 'id' => (int) $r->question_answer_id, 'title' => wp_strip_all_tags( $r->title ), 'correct' => 'yes' === $r->is_true );
			}
			$mark  = get_post_meta( $q->ID, '_lp_mark', true );
			$out[] = array(
				'id'          => $q->ID,
				'type'        => (string) get_post_meta( $q->ID, '_lp_type', true ) ?: 'single_choice',
				'title'       => Courses::plain( get_the_title( $q ) ),
				'content'     => wp_kses_post( wpautop( $q->post_content ) ),
				'mark'        => '' === $mark ? 1.0 : (float) $mark,
				'answers'     => $answers,
				'explanation' => wp_kses_post( wpautop( (string) get_post_meta( $q->ID, '_lp_explanation', true ) ) ),
			);
		}
		return $out;
	}

	private static function attempts( $user_id, $quiz_id ) {
		$all = get_user_meta( $user_id, self::META_ATTEMPTS, true );
		return is_array( $all ) && isset( $all[ $quiz_id ] ) ? $all[ $quiz_id ] : array();
	}

	private static function save_attempt( $user_id, $quiz_id, array $attempt ) {
		$all = get_user_meta( $user_id, self::META_ATTEMPTS, true );
		$all = is_array( $all ) ? $all : array();
		$all[ $quiz_id ][] = $attempt;
		$all[ $quiz_id ]   = array_slice( $all[ $quiz_id ], -20 );
		update_user_meta( $user_id, self::META_ATTEMPTS, $all );
	}

	private static function session_key( $user_id, $quiz_id ) {
		return 'teach_quiz_' . (int) $user_id . '_' . (int) $quiz_id;
	}

	public static function info( \WP_REST_Request $request ) {
		$loaded = self::load( $request['id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $post, $course_id, $access ) = $loaded;
		$s        = self::settings( $post->ID );
		$qs       = self::questions( $post->ID );
		$uid      = get_current_user_id();
		$attempts = $uid ? self::attempts( $uid, $post->ID ) : array();
		$best     = 0;
		foreach ( $attempts as $a ) {
			$best = max( $best, (int) $a['percent'] );
		}
		$unsupported = 0;
		foreach ( $qs as $q ) {
			if ( ! Quiz_Grader::is_supported( $q['type'] ) ) {
				$unsupported++;
			}
		}
		$window = Availability::status( $post->ID, $course_id );
		$left = $s['max_attempts'] < 0 ? null : max( 0, $s['max_attempts'] - count( $attempts ) );
		return rest_ensure_response( array(
			'id'              => $post->ID,
			'course_id'       => $course_id,
			'title'           => Courses::plain( get_the_title( $post ) ),
			'html'            => wp_kses_post( wpautop( $post->post_content ) ),
			'questions_count' => count( $qs ),
			'duration'        => $s['duration'],
			'passing'         => $s['passing'],
			'attempts_used'   => count( $attempts ),
			'attempts_left'   => $left,
			'best_percent'    => $attempts ? $best : null,
			'passed'          => $attempts && $best >= $s['passing'],
			// Question types the app cannot render yet (e.g. fill in the blanks): the exam is then taken on the website.
			'supported'       => 0 === $unsupported && count( $qs ) > 0,
			'can_attempt'     => (bool) $uid && ( null === $left || $left > 0 ) && ( 'enrolled' !== $access['reason'] || ! $window['state'] ),
			'availability'    => ( 'enrolled' === $access['reason'] ) ? $window['state'] : null,
			'opens_at'        => $window['opens'] ? gmdate( 'c', $window['opens'] ) : null,
			'closes_at'       => $window['closes'] ? gmdate( 'c', $window['closes'] ) : null,
		) );
	}

	public static function start( \WP_REST_Request $request ) {
		$loaded = self::load( $request['id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $post, $course_id, $access ) = $loaded;
		$gate = Availability::gate( $post->ID, $course_id );
		if ( $gate ) {
			return $gate;
		}
		$uid = get_current_user_id();
		$s   = self::settings( $post->ID );
		$qs  = self::questions( $post->ID );
		foreach ( $qs as $q ) {
			if ( ! Quiz_Grader::is_supported( $q['type'] ) ) {
				return new \WP_Error( 'unsupported', 'This exam must be taken on the website.', array( 'status' => 501 ) );
			}
		}
		if ( ! $qs ) {
			return new \WP_Error( 'empty', 'This exam has no questions.', array( 'status' => 400 ) );
		}
		$used = count( self::attempts( $uid, $post->ID ) );
		if ( 'enrolled' === $access['reason'] && $s['max_attempts'] >= 0 && $used >= $s['max_attempts'] ) {
			return new \WP_Error( 'no_attempts', 'No attempts left.', array( 'status' => 403 ) );
		}
		set_transient( self::session_key( $uid, $post->ID ), array( 'started' => time() ), DAY_IN_SECONDS );
		$public = array();
		foreach ( $qs as $q ) {
			$answers = array();
			foreach ( $q['answers'] as $a ) {
				$answers[] = array( 'id' => $a['id'], 'title' => $a['title'] ); // No `correct` flag.
			}
			$public[] = array(
				'id'       => $q['id'],
				'type'     => $q['type'],
				'title'    => $q['title'],
				'content'  => $q['content'],
				'mark'     => $q['mark'],
				'multiple' => 'multi_choice' === $q['type'],
				'answers'  => $answers,
			);
		}
		return rest_ensure_response( array( 'quiz_id' => $post->ID, 'duration' => $s['duration'], 'questions' => $public ) );
	}

	public static function finish( \WP_REST_Request $request ) {
		$loaded = self::load( $request['id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $post, $course_id, $access ) = $loaded;
		$uid     = get_current_user_id();
		$closed  = Availability::gate( $post->ID, $course_id );
		if ( $closed && 'closed' !== $closed->get_error_code() ) {
			return $closed; // Closing while someone is mid-exam is tolerated: only the timer ends an attempt.
		}
		$key     = self::session_key( $uid, $post->ID );
		$session = get_transient( $key );
		if ( ! $session ) {
			return new \WP_Error( 'not_started', 'Start the exam first.', array( 'status' => 409 ) );
		}
		delete_transient( $key ); // One submission per start.
		$s = self::settings( $post->ID );
		if ( $s['duration'] > 0 && time() - (int) $session['started'] > $s['duration'] + self::GRACE ) {
			return new \WP_Error( 'time_over', 'Time is over.', array( 'status' => 403 ) );
		}
		$given = array();
		foreach ( (array) $request->get_param( 'answers' ) as $qid => $ids ) {
			$given[ (int) $qid ] = is_array( $ids ) ? $ids : array( $ids );
		}
		$questions = self::questions( $post->ID );
		$result    = Quiz_Grader::grade( $questions, $given, $s['passing'] );
		if ( 'enrolled' === $access['reason'] ) {
			self::save_attempt( $uid, $post->ID, array( 'at' => time(), 'percent' => $result['percent'], 'passed' => $result['passed'] ) );
			Notifications::add( $uid, 'courses', 'quiz.result', array( 'percent' => $result['percent'], 'title' => Courses::plain( get_the_title( $post ) ) ), array( 'screen' => 'quiz', 'id' => $post->ID ) );
			if ( $result['passed'] ) {
				self::mark_item_done( $uid, $post->ID, $course_id );
			}
		}
		$out = array(
			'score'   => $result['score'],
			'max'     => $result['max'],
			'percent' => $result['percent'],
			'passed'  => $result['passed'],
			'passing' => $s['passing'],
			'recorded' => 'enrolled' === $access['reason'],
		);
		if ( $s['review'] ) {
			$by = array();
			foreach ( $questions as $q ) {
				$by[ $q['id'] ] = $q;
			}
			$out['review'] = array_map( static function ( $d ) use ( $by ) {
				$d['explanation'] = $by[ $d['question_id'] ]['explanation'];
				return $d;
			}, $result['details'] );
		}
		return rest_ensure_response( $out );
	}

	/** Best effort: let LearnPress see the exam as finished so website progress matches. */
	private static function mark_item_done( $user_id, $quiz_id, $course_id ) {
		try {
			$user = function_exists( 'learn_press_get_user' ) ? learn_press_get_user( $user_id ) : null;
			if ( $user && method_exists( $user, 'finish_quiz' ) ) {
				if ( method_exists( $user, 'start_quiz' ) ) {
					$user->start_quiz( $quiz_id, $course_id );
				}
				$user->finish_quiz( $quiz_id, $course_id );
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // Never fail the exam because of a LearnPress internal.
		}
	}
}
