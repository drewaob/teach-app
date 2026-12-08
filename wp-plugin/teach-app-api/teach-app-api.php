<?php
/**
 * Plugin Name:       TEACH App API
 * Description:       REST API for the TEACH mobile app: JWT authentication, translated courses (from _teach_i18n), enrollment and push notifications. Reads LearnPress data and never returns locked content.
 * Version:           0.7.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TEACH
 * License:           GPL-2.0-or-later
 * Text Domain:       teach-app-api
 */

namespace TeachApp;

defined( 'ABSPATH' ) || exit;

define( 'TEACH_APP_API_VERSION', '0.7.1' );
define( 'TEACH_APP_API_NAMESPACE', 'teach-app/v1' );
define( 'TEACH_APP_API_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-jwt.php';
require_once __DIR__ . '/includes/class-rate-limiter.php';
require_once __DIR__ . '/includes/class-i18n-resolver.php';
require_once __DIR__ . '/includes/class-auth.php';
require_once __DIR__ . '/includes/class-admissions.php';
require_once __DIR__ . '/includes/class-cors.php';
require_once __DIR__ . '/includes/class-access.php';
require_once __DIR__ . '/includes/class-lesson-parser.php';
require_once __DIR__ . '/includes/class-db.php';
require_once __DIR__ . '/includes/class-courses.php';
require_once __DIR__ . '/includes/class-availability.php';
require_once __DIR__ . '/includes/class-lessons.php';
require_once __DIR__ . '/includes/class-quiz-grader.php';
require_once __DIR__ . '/includes/class-quizzes.php';
require_once __DIR__ . '/includes/class-search-aliases.php';
require_once __DIR__ . '/includes/class-library.php';
require_once __DIR__ . '/includes/class-events.php';
require_once __DIR__ . '/includes/class-profile.php';
require_once __DIR__ . '/includes/class-live.php';
require_once __DIR__ . '/includes/class-notifications.php';
require_once __DIR__ . '/includes/class-chat.php';
require_once __DIR__ . '/includes/class-admin-api.php';
require_once __DIR__ . '/includes/class-announcements-admin.php';
require_once __DIR__ . '/includes/class-diagnostics.php';
require_once __DIR__ . '/includes/class-course-access-admin.php';
require_once __DIR__ . '/includes/class-admin.php';

register_activation_hook( __FILE__, array( Auth::class, 'on_activate' ) );
register_activation_hook( __FILE__, array( Db::class, 'install' ) );

add_action(
	'plugins_loaded',
	static function () {
		Auth::init();
		Admissions::init();
		Cors::init();
		Db::maybe_upgrade();
		Courses::init();
		Lessons::init();
		Quizzes::init();
		Library::init();
		Events::init();
		Profile::init();
		Live::init();
		Notifications::init();
		Chat::init();
		Admin_Api::init();
		if ( is_admin() ) {
			Admin::init();
			Admissions::init_admin();
			Announcements_Admin::init();
			Diagnostics::init();
			Availability::init_admin();
			Course_Access_Admin::init();
		}
	}
);
