<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Who may read / edit a course. This is the single source of truth: every endpoint that
 * returns course content must go through it.
 *
 *  - administrator : reads and edits everything, no enrollment needed.
 *  - moderator     : reads and edits only the courses an administrator granted to them.
 *  - instructor    : reads and edits only their own courses (author or co-instructor).
 *  - student       : reads only the courses they are enrolled in.
 * Roles add up: an instructor who is enrolled in someone else's course can read it (not edit it).
 */
class Access {

	const META_MODERATORS = '_teach_app_moderators'; // One meta row per granted user id.
	const META_CO_TEACHER = '_lp_co_teacher';        // LearnPress co-instructor add-on (one row per user).

	/**
	 * Pure decision, no WordPress calls.
	 *
	 * @param array $flags    admin|teacher|moderator booleans from the user's roles.
	 * @param bool  $enrolled Enrolled (or finished) in the course.
	 * @param bool  $owner    Author or co-instructor of the course.
	 * @param bool  $granted  Moderator access granted to this user for this course.
	 * @return array{read:bool,edit:bool,reason:?string}
	 */
	public static function decide( array $flags, $enrolled, $owner, $granted ) {
		if ( ! empty( $flags['admin'] ) ) {
			return array( 'read' => true, 'edit' => true, 'reason' => 'administrator' );
		}
		if ( ! empty( $flags['teacher'] ) && $owner ) {
			return array( 'read' => true, 'edit' => true, 'reason' => 'instructor' );
		}
		if ( ! empty( $flags['moderator'] ) && $granted ) {
			return array( 'read' => true, 'edit' => true, 'reason' => 'moderator' );
		}
		if ( $enrolled ) {
			return array( 'read' => true, 'edit' => false, 'reason' => 'enrolled' );
		}
		return array( 'read' => false, 'edit' => false, 'reason' => null );
	}

	/** Normalised role name test ("Course Moderator", course_moderator, coursemoderator...). */
	public static function is_moderator_role( $slug, $label ) {
		$norm = static function ( $s ) {
			return strtolower( preg_replace( '/[\s_-]+/', '', (string) $s ) );
		};
		return 'coursemoderator' === $norm( $slug ) || 'coursemoderator' === $norm( $label );
	}

	/** Slugs of the roles that count as "Course Moderator" on this site. */
	public static function moderator_role_slugs() {
		$slugs = array();
		foreach ( wp_roles()->get_names() as $slug => $label ) {
			if ( self::is_moderator_role( $slug, $label ) ) {
				$slugs[] = $slug;
			}
		}
		return $slugs;
	}

	public static function role_flags( \WP_User $user ) {
		$roles = (array) $user->roles;
		return array(
			'admin'     => in_array( 'administrator', $roles, true ),
			'teacher'   => in_array( 'lp_teacher', $roles, true ),
			'moderator' => (bool) array_intersect( $roles, self::moderator_role_slugs() ),
		);
	}

	/** Author or co-instructor. */
	public static function is_owner( $course_id, $user_id ) {
		$course_id = (int) $course_id;
		$user_id   = (int) $user_id;
		if ( $user_id < 1 ) {
			return false;
		}
		if ( (int) get_post_field( 'post_author', $course_id ) === $user_id ) {
			return true;
		}
		return in_array( (string) $user_id, array_map( 'strval', (array) get_post_meta( $course_id, self::META_CO_TEACHER ) ), true );
	}

	public static function is_granted( $course_id, $user_id ) {
		return in_array( (string) (int) $user_id, array_map( 'strval', (array) get_post_meta( (int) $course_id, self::META_MODERATORS ) ), true );
	}

	/** Access of the current user (guests get nothing). */
	public static function for_course( $course_id ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return self::decide( array(), false, false, false );
		}
		$user  = wp_get_current_user();
		$flags = self::role_flags( $user );
		if ( $flags['admin'] ) {
			return self::decide( $flags, false, false, false ); // Short-circuit: no further lookups.
		}
		return self::decide(
			$flags,
			Courses::is_enrolled( $course_id ),
			$flags['teacher'] && self::is_owner( $course_id, $uid ),
			$flags['moderator'] && self::is_granted( $course_id, $uid )
		);
	}

	/** Replaces the moderators granted on a course. Only administrators may call this. */
	public static function set_granted( $course_id, array $user_ids ) {
		delete_post_meta( $course_id, self::META_MODERATORS );
		foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $id ) {
			if ( $id > 0 ) {
				add_post_meta( $course_id, self::META_MODERATORS, $id );
			}
		}
	}
}
