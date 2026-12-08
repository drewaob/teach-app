<?php
// Dependency-free tests for the pure logic. Run: php wp-plugin/teach-app-api/tests/run.php
define( 'TEACH_APP_TESTING', true );
defined( 'YEAR_IN_SECONDS' ) || define( 'YEAR_IN_SECONDS', 31536000 );

$GLOBALS['__t'] = array();
function get_transient( $k ) { return $GLOBALS['__t'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl ) { $GLOBALS['__t'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__t'][ $k ] ); return true; }

require __DIR__ . '/../includes/class-jwt.php';
require __DIR__ . '/../includes/class-rate-limiter.php';
require __DIR__ . '/../includes/class-i18n-resolver.php';
require __DIR__ . '/../includes/class-access.php';

use TeachApp\I18n_Resolver as R;
use TeachApp\Access;
use TeachApp\Jwt;
use TeachApp\Jwt_Exception;
use TeachApp\Rate_Limiter;

$fails = 0; $n = 0;
function check( $name, $cond ) { global $fails, $n; $n++; if ( ! $cond ) { $fails++; echo "FAIL: $name\n"; } }
function throws( $fn ) { try { $fn(); } catch ( Jwt_Exception $e ) { return $e->error_code; } return null; }

// --- JWT
$secret = str_repeat( 'k', 40 ); $iss = 'https://teach.eu.com';
$tok = Jwt::encode( array( 'iss' => $iss, 'sub' => 5, 'exp' => time() + 100 ), $secret );
check( 'jwt roundtrip', Jwt::decode( $tok, $secret, $iss )['sub'] === 5 );
check( 'jwt wrong secret', throws( fn() => Jwt::decode( $tok, 'x' . $secret, $iss ) ) === 'invalid_token' );
check( 'jwt wrong issuer', throws( fn() => Jwt::decode( $tok, $secret, 'https://evil' ) ) === 'invalid_token' );
$exp = Jwt::encode( array( 'iss' => $iss, 'sub' => 5, 'exp' => time() - 5 ), $secret );
check( 'jwt expired', throws( fn() => Jwt::decode( $exp, $secret, $iss ) ) === 'token_expired' );
$none = Jwt::b64( '{"alg":"none","typ":"JWT"}' ) . '.' . Jwt::b64( '{"iss":"' . $iss . '","sub":1,"exp":' . ( time() + 99 ) . '}' ) . '.';
check( 'jwt alg none rejected', throws( fn() => Jwt::decode( $none, $secret, $iss ) ) === 'invalid_token' );
[ $h, $p, $s ] = explode( '.', $tok );
$forged = $h . '.' . Jwt::b64( '{"iss":"' . $iss . '","sub":1,"exp":' . ( time() + 99 ) . '}' ) . '.' . $s;
check( 'jwt tampered payload', throws( fn() => Jwt::decode( $forged, $secret, $iss ) ) === 'invalid_token' );
check( 'jwt garbage', throws( fn() => Jwt::decode( 'abc', $secret, $iss ) ) === 'invalid_token' );
check( 'jwt empty secret', throws( fn() => Jwt::decode( $tok, '', $iss ) ) === 'invalid_token' );

// --- Rate limiter
for ( $i = 0; $i < 5; $i++ ) { check( "not blocked before $i", ! Rate_Limiter::is_blocked( 'b', 'ip', 5 ) ); Rate_Limiter::hit( 'b', 'ip', 900 ); }
check( 'blocked after 5 hits', Rate_Limiter::is_blocked( 'b', 'ip', 5 ) );
check( 'other id not blocked', ! Rate_Limiter::is_blocked( 'b', 'other', 5 ) );
Rate_Limiter::reset( 'b', 'ip' );
check( 'reset unblocks', ! Rate_Limiter::is_blocked( 'b', 'ip', 5 ) );

// --- Cloudflare IP trust
check( 'cf ipv4 in range', Rate_Limiter::is_cloudflare_ip( '104.16.5.9' ) );
check( 'cf ipv4 /22 edge', Rate_Limiter::is_cloudflare_ip( '103.21.247.255' ) && ! Rate_Limiter::is_cloudflare_ip( '103.21.248.0' ) );
check( 'cf ipv6 in range', Rate_Limiter::is_cloudflare_ip( '2606:4700:10::1' ) );
check( 'random ip not cloudflare', ! Rate_Limiter::is_cloudflare_ip( '8.8.8.8' ) && ! Rate_Limiter::is_cloudflare_ip( '203.0.113.7' ) );
check( 'garbage ip not cloudflare', ! Rate_Limiter::is_cloudflare_ip( 'not-an-ip' ) );

// --- i18n resolver
$meta = array(
	'fr'   => array( 'title' => 'Conseil chrétien', 'html' => '<p>Bonjour</p>', 'sections' => array( 'Introduction' => "Présentation", 'Week 1' => 'Semaine 1' ) ),
	'ar'   => array( 'title' => '', 'html' => '<p>مرحبا</p>', 'sections' => array() ),
	'hide' => array( 'fr' => array( 'Week 1' ), 'ar' => array( '12', 'Introduction' ), 'en' => array() ),
);
check( 'fr title', R::title( $meta, 'fr', 'Christian Counselling' ) === 'Conseil chrétien' );
check( 'empty ar title falls back to EN', R::title( $meta, 'ar', 'Christian Counselling' ) === 'Christian Counselling' );
check( 'en uses original', R::title( $meta, 'en', 'Christian Counselling' ) === 'Christian Counselling' );
check( 'ar html', R::html( $meta, 'ar', 'orig' ) === '<p>مرحبا</p>' );
check( 'missing lang html falls back', R::html( array(), 'fr', 'orig' ) === 'orig' );
check( 'fr section translated', R::section_title( $meta, 'fr', 'Introduction' ) === 'Présentation' );
check( 'section translation is whitespace/case tolerant', R::section_title( $meta, 'fr', ' introduction ' ) === 'Présentation' );
check( 'untranslated section falls back', R::section_title( $meta, 'fr', 'Final exam' ) === 'Final exam' );
check( 'hidden by original title (fr)', R::is_hidden( $meta, 'fr', 3, 'Week 1' ) );
check( 'not hidden in fr: Introduction', ! R::is_hidden( $meta, 'fr', 3, 'Introduction' ) );
check( 'hidden by id (ar)', R::is_hidden( $meta, 'ar', 12, 'Whatever' ) );
check( 'hidden by title (ar)', R::is_hidden( $meta, 'ar', 99, 'Introduction' ) );
check( 'hide list is per language', ! R::is_hidden( $meta, 'en', 12, 'Introduction' ) );
check( 'parse json string', R::parse_meta( '{"fr":{"title":"x"}}' )['fr']['title'] === 'x' );
check( 'parse garbage', R::parse_meta( 'not json' ) === array() );
check( 'normalize_lang', R::normalize_lang( 'FR-fr' ) === 'fr' && R::normalize_lang( 'de' ) === 'en' && R::normalize_lang( null ) === 'en' );

// --- Access model
$none = array();
$adm  = array( 'admin' => true );
$tch  = array( 'teacher' => true );
$mod  = array( 'moderator' => true );
$d = Access::decide( $adm, false, false, false );
check( 'admin reads+edits without enrollment', $d['read'] && $d['edit'] && 'administrator' === $d['reason'] );
$d = Access::decide( $tch, false, true, false );
check( 'instructor edits own course', $d['read'] && $d['edit'] && 'instructor' === $d['reason'] );
$d = Access::decide( $tch, false, false, false );
check( 'instructor cannot read someone else\'s course', ! $d['read'] && ! $d['edit'] );
$d = Access::decide( $tch, true, false, false );
check( 'instructor enrolled elsewhere: read only', $d['read'] && ! $d['edit'] && 'enrolled' === $d['reason'] );
$d = Access::decide( $mod, false, false, true );
check( 'moderator edits a granted course', $d['read'] && $d['edit'] && 'moderator' === $d['reason'] );
$d = Access::decide( $mod, false, false, false );
check( 'moderator without grant has no access', ! $d['read'] && ! $d['edit'] );
$d = Access::decide( $mod, false, true, false );
check( 'moderator is not an owner: ownership alone gives nothing', ! $d['read'] );
$d = Access::decide( $none, true, false, false );
check( 'student reads enrolled course, cannot edit', $d['read'] && ! $d['edit'] && 'enrolled' === $d['reason'] );
$d = Access::decide( $none, false, false, false );
check( 'student not enrolled: no access', ! $d['read'] && ! $d['edit'] && null === $d['reason'] );
$d = Access::decide( $none, false, true, true );
check( 'plain student role ignores owner/grant flags', ! $d['read'] );
check( 'moderator role detection', Access::is_moderator_role( 'course_moderator', '' ) && Access::is_moderator_role( 'x', 'Course Moderator' ) && ! Access::is_moderator_role( 'subscriber', 'Subscriber' ) );

// --- Lesson parser
require __DIR__ . '/../includes/class-lesson-parser.php';
use TeachApp\Lesson_Parser as P;
check( 'yt watch', P::classify( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' )['id'] === 'dQw4w9WgXcQ' );
check( 'yt embed', P::classify( '//www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0' )['type'] === 'youtube' );
check( 'yt short', P::classify( 'https://youtu.be/dQw4w9WgXcQ' )['type'] === 'youtube' );
check( 'vimeo', P::classify( 'https://player.vimeo.com/video/12345' )['id'] === '12345' );
check( 'drive', P::classify( 'https://drive.google.com/file/d/AbC_123/view?usp=sharing' )['type'] === 'drive' );
check( 'pdf', P::classify( 'https://x.com/a/b.PDF' )['type'] === 'pdf' );
check( 'mp4', P::classify( 'https://x.com/a/b.mp4?x=1' )['type'] === 'video' );
check( 'plain page not media', P::classify( 'https://x.com/page' ) === null );
check( 'js scheme rejected', P::classify( 'javascript:alert(1)' ) === null );
$r = P::parse( '<p>Intro</p><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" title="Talk"></iframe><p><a href="https://x.com/doc.pdf">Syllabus</a></p><iframe src="https://example.org/widget"></iframe>' );
check( 'parse media count', count( $r['media'] ) === 3 );
check( 'parse yt first', $r['media'][0]['type'] === 'youtube' && $r['media'][0]['title'] === 'Talk' );
check( 'parse pdf title', $r['media'][2]['type'] === 'pdf' && $r['media'][2]['title'] === 'Syllabus' );
check( 'parse embed', $r['media'][1]['type'] === 'embed' );
check( 'parse strips iframes', false === strpos( $r['html'], 'iframe' ) && false !== strpos( $r['html'], 'Intro' ) );
$d = P::parse( '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe><iframe src="https://youtu.be/dQw4w9WgXcQ"></iframe>' );
check( 'parse dedupes', count( $d['media'] ) === 1 );
check( 'parse empty', P::parse( '' ) === array( 'media' => array(), 'html' => '' ) );

// --- Quiz grader
require __DIR__ . '/../includes/class-quiz-grader.php';
use TeachApp\Quiz_Grader as G;
$qs = array(
	array( 'id' => 1, 'type' => 'single_choice', 'mark' => 1, 'answers' => array( array( 'id' => 10, 'correct' => true ), array( 'id' => 11, 'correct' => false ) ) ),
	array( 'id' => 2, 'type' => 'multi_choice', 'mark' => 2, 'answers' => array( array( 'id' => 20, 'correct' => true ), array( 'id' => 21, 'correct' => true ), array( 'id' => 22, 'correct' => false ) ) ),
);
$g = G::grade( $qs, array( 1 => array( 10 ), 2 => array( 21, 20 ) ), 80 );
check( 'grade all correct', $g['percent'] === 100 && $g['passed'] );
$g = G::grade( $qs, array( 1 => array( 10 ), 2 => array( 20 ) ), 80 );
check( 'grade partial multi is wrong', $g['score'] == 1 && $g['percent'] === 33 && ! $g['passed'] );
$g = G::grade( $qs, array( 1 => array( 10, 11 ), 2 => array( 20, 21, 22 ) ), 50 );
check( 'grade several answers on single rejected', $g['score'] == 0 );
$g = G::grade( $qs, array( 1 => array( 99 ) ), 50 );
check( 'grade unknown answer id ignored', $g['score'] == 0 );
check( 'grade empty', G::grade( array(), array(), 80 )['percent'] === 0 );
check( 'supported types', G::is_supported( 'true_or_false' ) && ! G::is_supported( 'fill_in_blanks' ) );

check( 'pdf with spaces normalised', P::classify( 'https://x.com/wp-content/uploads/My Lecture 1.pdf' )['url'] === 'https://x.com/wp-content/uploads/My%20Lecture%201.pdf' );
check( 'pdf already encoded not double encoded', P::classify( 'https://x.com/a/My%20File.pdf' )['url'] === 'https://x.com/a/My%20File.pdf' );
check( 'pdf in file param', P::classify( 'https://x.com/viewer.html?file=https%3A%2F%2Fx.com%2Fa.pdf' )['type'] === 'pdf' );
check( 'gdocs viewer', P::classify( 'https://docs.google.com/viewer?url=https%3A%2F%2Fx.com%2Fa.pdf&embedded=true' )['type'] === 'pdf' );
check( 'docx is file', P::classify( 'https://x.com/a.docx' )['type'] === 'file' );
check( 'google books is link', P::classify( 'https://books.google.fr/books?id=abc&output=embed' )['type'] === 'link' );
$m = P::parse( '<div><p><a href="https://x.com/l1.pdf">Lecture 1</a></p><p><a href="https://example.org/page">Lecture 2</a></p><p>Read <a href="https://example.org/ref">this reference</a> carefully.</p></div>' );
check( 'anchor rows extracted', count( $m['media'] ) === 2 && $m['media'][1]['type'] === 'link' && $m['media'][1]['title'] === 'Lecture 2' );
check( 'anchor rows removed from html', false === strpos( $m['html'], 'Lecture 1' ) && false !== strpos( $m['html'], 'this reference' ) );

// --- Search aliases
require __DIR__ . '/../includes/class-search-aliases.php';
use TeachApp\Search_Aliases as SA;
check( 'alias en->ar', in_array( 'شنودة', SA::variants( 'Shenouda' ), true ) );
check( 'alias fr->en', in_array( 'shenouda', array_map( 'strtolower', SA::variants( 'Chenouda' ) ), true ) );
check( 'alias ar->fr', in_array( 'chenouda', SA::variants( 'شنودة' ), true ) );
check( 'alias unknown keeps term', SA::variants( 'Zzz' ) === array( 'Zzz' ) );
check( 'alias empty', SA::variants( '  ' ) === array() );
check( 'alias hamza normalised', in_array( 'أثناسيوس', SA::variants( 'اثناسيوس' ), true ) );

// --- Availability window
require __DIR__ . '/../includes/class-availability.php';
use TeachApp\Availability as AV;
check( 'window open', AV::window( 100, 200, 150 ) === null );
check( 'window not yet open', AV::window( 100, 200, 50 ) === 'not_open' );
check( 'window closed', AV::window( 100, 200, 250 ) === 'closed' );
check( 'window no limits', AV::window( 0, 0, 250 ) === null );
check( 'window only closes', AV::window( 0, 200, 150 ) === null && AV::window( 0, 200, 201 ) === 'closed' );

// --- Live occurrences
require __DIR__ . '/../includes/class-live.php';
use TeachApp\Live;
$tz = new DateTimeZone( 'Europe/London' );
$st = new DateTime( '2026-03-02 19:00', $tz ); // a Monday, before the 29 March DST change
$oc = Live::occurrences( $st, 3600, true, 0, $st->getTimestamp(), $st->getTimestamp() + 40 * 86400 );
check( 'live weekly count', count( $oc ) === 6 );
$after = new DateTime( '@' . $oc[5] ); $after->setTimezone( $tz );
check( 'live keeps wall-clock across DST', $after->format( 'H:i' ) === '19:00' );
check( 'live single', count( Live::occurrences( $st, 3600, false, 0, 0, PHP_INT_MAX ) ) === 1 );
check( 'live until stops', count( Live::occurrences( $st, 3600, true, $st->getTimestamp() + 15 * 86400, 0, PHP_INT_MAX ) ) === 3 );
check( 'live past skipped', count( Live::occurrences( $st, 3600, false, 0, $st->getTimestamp() + 7200, PHP_INT_MAX ) ) === 0 );

// --- Chat helpers + notification texts
require __DIR__ . '/../includes/class-notifications.php';
require __DIR__ . '/../includes/class-chat.php';
use TeachApp\Chat;
use TeachApp\Notifications;
check( 'direct key symmetric', Chat::direct_key( 9, 4 ) === '4-9' && Chat::direct_key( 4, 9 ) === '4-9' );
check( 'attachment pdf ok', Chat::attachment_kind( "%PDF-1.4\n...", 'application/pdf' )[0] === 'file' );
check( 'attachment fake pdf rejected', Chat::attachment_kind( '<?php evil', 'application/pdf' ) === null );
check( 'attachment php as image rejected', Chat::attachment_kind( '<?php evil', 'image/png' ) === null );
check( 'attachment unknown mime rejected', Chat::attachment_kind( 'abc', 'application/x-httpd-php' ) === null );
check( 'attachment m4a ok', Chat::attachment_kind( "\0\0\0\x20ftypM4A ", 'audio/mp4' )[0] === 'audio' );
$tx = Notifications::text( 'chat.added', array( 'sender' => 'Mina', 'by' => 'Mina', 'group' => 'Class A' ), 'fr' );
check( 'notif fr text', false !== strpos( $tx[1], 'ajouté' ) && false !== strpos( $tx[1], 'Class A' ) );
$tx = Notifications::text( 'announcement', array( 'title' => array( 'en' => 'Hello' ), 'body' => array( 'en' => 'B', 'fr' => 'Bf' ) ), 'ar' );
check( 'announcement falls back to en', $tx[0] === 'Hello' && $tx[1] === 'B' );
check( 'chat message passthrough', Notifications::text( 'chat.message', array( 'sender' => 'A', 'excerpt' => 'hi' ), 'en' ) === array( 'A', 'hi' ) );

// --- Admissions
defined( 'YEAR_IN_SECONDS' ) || define( 'YEAR_IN_SECONDS', 31536000 );
require __DIR__ . '/../includes/class-admissions.php';
use TeachApp\Admissions;
check( 'sniff pdf/jpg/png', Admissions::sniff( '%PDF-1.7' ) === 'pdf' && Admissions::sniff( "\xFF\xD8\xFF\xE0" ) === 'jpg' && Admissions::sniff( "\x89PNG\r\n\x1a\nxx" ) === 'png' );
check( 'sniff rejects php/html', Admissions::sniff( '<?php x' ) === null && Admissions::sniff( '<html>' ) === null );
check( 'decode file ok', is_array( Admissions::decode_file( array( 'data' => base64_encode( '%PDF-1.4 x' ) ) ) ) );
check( 'decode file bad type', 'bad_type' === Admissions::decode_file( array( 'data' => base64_encode( '<?php evil' ) ) ) );
check( 'decode file missing', 'required' === Admissions::decode_file( null ) );
$good = array( 'username' => 'mina_k', 'email' => 'm@x.org', 'password' => 'longenough1', 'password2' => 'longenough1', 'gender' => 'Male', 'first_name' => 'Mina', 'last_name' => 'K', 'dob' => '1990-05-04', 'address' => '1 St', 'city' => 'Paris', 'country' => 'FR', 'phone' => '+33123', 'employment' => 'Employed', 'terms' => true );
check( 'validate good', Admissions::validate( $good ) === array() );
check( 'validate weak pw', isset( Admissions::validate( array_merge( $good, array( 'password' => 'short', 'password2' => 'short' ) ) )['password'] ) );
check( 'validate mismatch', isset( Admissions::validate( array_merge( $good, array( 'password2' => 'other-other' ) ) )['password2'] ) );
check( 'validate dob future/invalid', isset( Admissions::validate( array_merge( $good, array( 'dob' => '2999-01-01' ) ) )['dob'] ) && isset( Admissions::validate( array_merge( $good, array( 'dob' => '1990-02-31' ) ) )['dob'] ) );
check( 'validate terms+country+gender', count( Admissions::validate( array_merge( $good, array( 'terms' => false, 'country' => 'France', 'gender' => 'x' ) ) ) ) === 3 );
check( 'validate username chars', isset( Admissions::validate( array_merge( $good, array( 'username' => 'a b' ) ) )['username'] ) );

// --- Admin API helpers
require __DIR__ . '/../includes/class-admin-api.php';
use TeachApp\Admin_Api;
check( 'audience all', Admin_Api::parse_audience( 'all' ) === array( 0, 0 ) );
check( 'audience course', Admin_Api::parse_audience( 'course:12' ) === array( 12, 0 ) );
check( 'audience course year', Admin_Api::parse_audience( 'course:12:2025' ) === array( 12, 2025 ) );
check( 'audience junk', Admin_Api::parse_audience( 'course:x' ) === array( 0, 0 ) );
list( $d, $e ) = Admin_Api::clean_live( array( 'title' => 'Class', 'start' => '2026-03-02T19:00', 'zoom' => 'https://zoom.us/j/1', 'duration' => 9999, 'weekly' => true ) );
check( 'live clean ok', ! $e && $d['duration'] === 600 && $d['weekly'] === 'yes' && $d['zoom'] === 'https://zoom.us/j/1' );
list( $d, $e ) = Admin_Api::clean_live( array( 'title' => '', 'start' => 'tomorrow', 'zoom' => 'http://x' ) );
check( 'live clean errors', isset( $e['title'], $e['start'], $e['zoom'] ) );
$tx = Notifications::text( 'live.scheduled', array( 't' => 'Cours', 's' => '2026-03-02 19:00' ), 'fr' );
check( 'live notif fr', false !== strpos( $tx[1], 'prévu' ) );

// --- CORS
require __DIR__ . '/../includes/class-cors.php';
use TeachApp\Cors;
$list = "https://drewaob.github.io\nhttp://localhost:8081\nhttp://evil.com";
check( 'cors allows listed https', Cors::allowed( 'https://drewaob.github.io', $list ) === 'https://drewaob.github.io' );
check( 'cors allows localhost', Cors::allowed( 'http://localhost:8081', $list ) === 'http://localhost:8081' );
check( 'cors rejects unlisted', Cors::allowed( 'https://other.io', $list ) === '' );
check( 'cors rejects non-local http even if listed', Cors::allowed( 'http://evil.com', $list ) === '' );
check( 'cors allows token header', in_array( 'X-Teach-Token', Cors::allow_header( array( 'Authorization' ) ), true ) && count( Cors::allow_header( array( 'X-Teach-Token' ) ) ) === 1 );
check( 'cors empty list', Cors::allowed( 'https://drewaob.github.io', '' ) === '' );

echo $fails ? "\n$fails of $n checks FAILED\n" : "All $n checks passed\n";
exit( $fails ? 1 : 0 );
