<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/**
 * JWT authentication for the app.
 *
 * - Access token: HS256 JWT, 2 hours.
 * - Refresh token: random, stored hashed per device in user meta, 30 days, rotated on use.
 * - The token is read from the `X-Teach-Token` header (Authorization headers are often
 *   stripped by shared hosting); `Authorization: Bearer` is accepted as a fallback.
 * - The token only authenticates requests to this plugin's own namespace.
 */
class Auth {

	const ACCESS_TTL  = 7200;           // 2 hours.
	const REFRESH_TTL = 2592000;        // 30 days.
	const MAX_DEVICES = 10;
	const META_REFRESH = 'teach_app_refresh';
	const META_VERSION = 'teach_app_token_ver';

	/** @var array|null Set when a token was sent but is invalid. */
	private static $auth_error = null;

	public static function init() {
		add_filter( 'determine_current_user', array( self::class, 'authenticate' ), 20 );
		add_filter( 'rest_authentication_errors', array( self::class, 'report_error' ), 20 );
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( self::class, 'no_store' ), 10, 3 );
		// A password change invalidates every app session.
		add_action( 'after_password_reset', array( self::class, 'revoke_all' ) );
		add_action( 'password_reset', array( self::class, 'revoke_all' ) );
		add_action( 'profile_update', array( self::class, 'maybe_revoke_on_password_change' ), 10, 2 );
		add_action( 'delete_user', array( self::class, 'revoke_all' ) );
	}

	/** Responses of this API depend on the user: never let a proxy or CDN cache them. */
	public static function no_store( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . TEACH_APP_API_NAMESPACE ) && $response instanceof \WP_REST_Response ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
		}
		return $response;
	}

	public static function on_activate() {
		self::secret(); // Generates the signing secret when none exists.
	}

	/** Signing secret: wp-config constant, else a generated option. */
	public static function secret() {
		if ( defined( 'TEACH_APP_JWT_SECRET' ) && is_string( TEACH_APP_JWT_SECRET ) && strlen( TEACH_APP_JWT_SECRET ) >= 32 ) {
			return TEACH_APP_JWT_SECRET;
		}
		$secret = get_option( 'teach_app_jwt_secret' );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_option( 'teach_app_jwt_secret', $secret, false );
		}
		return $secret;
	}

	public static function secret_source() {
		return defined( 'TEACH_APP_JWT_SECRET' ) && strlen( (string) TEACH_APP_JWT_SECRET ) >= 32 ? 'wp-config.php' : 'database';
	}

	/* ---------------------------------------------------------------- tokens */

	private static function issuer() {
		return untrailingslashit( home_url() );
	}

	private static function version( $user_id ) {
		return (int) get_user_meta( $user_id, self::META_VERSION, true );
	}

	public static function make_access_token( $user_id ) {
		$now = time();
		return Jwt::encode(
			array(
				'iss' => self::issuer(),
				'iat' => $now,
				'exp' => $now + self::ACCESS_TTL,
				'sub' => (int) $user_id,
				'ver' => self::version( $user_id ),
			),
			self::secret()
		);
	}

	private static function make_refresh_token( $user_id, $device ) {
		$token  = bin2hex( random_bytes( 32 ) );
		$tokens = get_user_meta( $user_id, self::META_REFRESH, true );
		$tokens = is_array( $tokens ) ? $tokens : array();
		$now    = time();
		foreach ( $tokens as $hash => $info ) {
			if ( ! isset( $info['exp'] ) || $info['exp'] < $now ) {
				unset( $tokens[ $hash ] );
			}
		}
		$tokens[ hash( 'sha256', $token ) ] = array(
			'exp'     => $now + self::REFRESH_TTL,
			'created' => $now,
			'device'  => mb_substr( sanitize_text_field( $device ), 0, 80 ),
		);
		if ( count( $tokens ) > self::MAX_DEVICES ) { // Drop the oldest sessions.
			uasort( $tokens, static function ( $a, $b ) {
				return $a['created'] <=> $b['created'];
			} );
			$tokens = array_slice( $tokens, -self::MAX_DEVICES, null, true );
		}
		update_user_meta( $user_id, self::META_REFRESH, $tokens );
		return $token;
	}

	public static function revoke_all( $user_id ) {
		delete_user_meta( $user_id, self::META_REFRESH );
		update_user_meta( $user_id, self::META_VERSION, self::version( $user_id ) + 1 );
	}

	public static function maybe_revoke_on_password_change( $user_id, $old_user_data ) {
		$user = get_userdata( $user_id );
		if ( $user && $old_user_data && $user->user_pass !== $old_user_data->user_pass ) {
			self::revoke_all( $user_id );
		}
	}

	/* ---------------------------------------------------------- authentication */

	private static function is_our_request() {
		// phpcs:ignore WordPress.Security.NonceVerification
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		return 0 === strpos( $route, '/' . TEACH_APP_API_NAMESPACE ) || false !== strpos( $uri, '/wp-json/' . TEACH_APP_API_NAMESPACE );
	}

	private static function extract_token() {
		if ( ! empty( $_SERVER['HTTP_X_TEACH_TOKEN'] ) ) {
			return trim( wp_unslash( $_SERVER['HTTP_X_TEACH_TOKEN'] ) );
		}
		$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		if ( is_string( $header ) && 0 === stripos( $header, 'Bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}
		return '';
	}

	public static function authenticate( $user_id ) {
		if ( $user_id || ! self::is_our_request() ) {
			return $user_id;
		}
		$token = self::extract_token();
		if ( '' === $token ) {
			return $user_id;
		}
		try {
			$claims = Jwt::decode( $token, self::secret(), self::issuer() );
		} catch ( Jwt_Exception $e ) {
			self::$auth_error = $e->error_code;
			return $user_id;
		}
		$uid = (int) $claims['sub'];
		if ( ! get_userdata( $uid ) || (int) ( $claims['ver'] ?? 0 ) !== self::version( $uid ) ) {
			self::$auth_error = 'invalid_token';
			return $user_id;
		}
		return $uid;
	}

	public static function report_error( $result ) {
		if ( null !== self::$auth_error && self::is_our_request() ) {
			$code = self::$auth_error;
			return new \WP_Error( $code, 'expired' === $code || 'token_expired' === $code ? 'Token expired.' : 'Invalid token.', array( 'status' => 401 ) );
		}
		return $result;
	}

	/* -------------------------------------------------------------------- user */

	public static function simple_role( \WP_User $user ) {
		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) ) {
			return 'administrator';
		}
		if ( in_array( 'lp_teacher', $roles, true ) ) {
			return 'lp_teacher';
		}
		if ( Access::role_flags( $user )['moderator'] ) {
			return 'moderator';
		}
		return 'student';
	}

	public static function user_payload( \WP_User $user ) {
		return array(
			'id'     => (int) $user->ID,
			'name'   => $user->display_name,
			'email'  => $user->user_email,
			'avatar' => get_avatar_url( $user->ID, array( 'size' => 160 ) ) ?: null,
			'roles'  => array_values( (array) $user->roles ),
			'role'   => self::simple_role( $user ),
		);
	}

	public static function session_response( \WP_User $user, $device ) {
		return array(
			'access_token'  => self::make_access_token( $user->ID ),
			'refresh_token' => self::make_refresh_token( $user->ID, $device ),
			'expires_in'    => self::ACCESS_TTL,
			'user'          => self::user_payload( $user ),
		);
	}

	/* ------------------------------------------------------------------ routes */

	public static function register_routes() {
		$ns = TEACH_APP_API_NAMESPACE;
		// Same handler under two names: some WAF rules challenge any URL containing "login".
		foreach ( array( '/auth/login', '/auth/signin' ) as $login_route ) {
			register_rest_route( $ns, $login_route, array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'login' ),
				'permission_callback' => '__return_true',
			) );
		}
		register_rest_route( $ns, '/auth/register', array(
			'methods'             => 'POST',
			'callback'            => array( Admissions::class, 'apply' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/refresh', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'refresh' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/forgot', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'forgot' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/logout', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'logout' ),
			'permission_callback' => 'is_user_logged_in',
		) );
		register_rest_route( $ns, '/me', array(
			'methods'             => 'GET',
			'callback'            => array( self::class, 'me' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	private static function too_many() {
		return new \WP_Error( 'rate_limited', 'Too many attempts.', array( 'status' => 429 ) );
	}

	public static function login( \WP_REST_Request $request ) {
		$username = sanitize_text_field( (string) $request->get_param( 'username' ) );
		$password = (string) $request->get_param( 'password' );
		$ip       = Rate_Limiter::client_ip();
		$window   = 15 * MINUTE_IN_SECONDS;
		$id_user  = strtolower( $username );

		if ( Rate_Limiter::is_blocked( 'login_ip', $ip, 30 ) || Rate_Limiter::is_blocked( 'login_user', $ip . '|' . $id_user, 5 ) ) {
			return self::too_many();
		}
		if ( '' === $username || '' === $password ) {
			return new \WP_Error( 'invalid_credentials', 'Invalid credentials.', array( 'status' => 401 ) );
		}
		$user = wp_authenticate( $username, $password );
		if ( is_wp_error( $user ) || ! ( $user instanceof \WP_User ) ) {
			if ( is_wp_error( $user ) && in_array( $user->get_error_code(), array( 'teach_pending', 'teach_rejected' ), true ) ) {
				return new \WP_Error( 'teach_pending' === $user->get_error_code() ? 'pending_approval' : 'rejected', $user->get_error_message(), array( 'status' => 403 ) );
			}
			Rate_Limiter::hit( 'login_ip', $ip, $window );
			Rate_Limiter::hit( 'login_user', $ip . '|' . $id_user, $window );
			return new \WP_Error( 'invalid_credentials', 'Invalid credentials.', array( 'status' => 401 ) ); // Same answer for unknown user / wrong password.
		}
		Rate_Limiter::reset( 'login_user', $ip . '|' . $id_user );
		return rest_ensure_response( self::session_response( $user, (string) $request->get_param( 'device' ) ) );
	}

	public static function register( \WP_REST_Request $request ) {
		if ( 'yes' !== get_option( 'teach_app_allow_registration', 'yes' ) ) {
			return new \WP_Error( 'registration_disabled', 'Registration is disabled.', array( 'status' => 403 ) );
		}
		$ip = Rate_Limiter::client_ip();
		if ( Rate_Limiter::is_blocked( 'register_ip', $ip, 5 ) ) {
			return self::too_many();
		}
		Rate_Limiter::hit( 'register_ip', $ip, HOUR_IN_SECONDS );

		$name     = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$email    = sanitize_email( (string) $request->get_param( 'email' ) );
		$password = (string) $request->get_param( 'password' );

		if ( '' === $name || ! is_email( $email ) ) {
			return new \WP_Error( 'invalid_data', 'Invalid data.', array( 'status' => 400 ) );
		}
		if ( strlen( $password ) < 8 ) {
			return new \WP_Error( 'weak_password', 'Password too short.', array( 'status' => 400 ) );
		}
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'email_exists', 'Email already registered.', array( 'status' => 409 ) );
		}
		$base  = sanitize_user( strstr( $email, '@', true ), true ) ?: 'student';
		$login = $base;
		for ( $i = 1; username_exists( $login ); $i++ ) {
			$login = $base . $i;
		}
		$user_id = wp_insert_user( array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => $password,
			'display_name' => $name,
			'first_name'   => $name,
			'role'         => get_option( 'default_role', 'subscriber' ),
		) );
		if ( is_wp_error( $user_id ) ) {
			return new \WP_Error( 'registration_failed', 'Could not create the account.', array( 'status' => 400 ) );
		}
		wp_new_user_notification( $user_id, null, 'admin' );
		return rest_ensure_response( self::session_response( get_userdata( $user_id ), (string) $request->get_param( 'device' ) ) );
	}

	public static function refresh( \WP_REST_Request $request ) {
		$ip = Rate_Limiter::client_ip();
		if ( Rate_Limiter::is_blocked( 'refresh_ip', $ip, 120 ) ) {
			return self::too_many();
		}
		Rate_Limiter::hit( 'refresh_ip', $ip, 15 * MINUTE_IN_SECONDS );

		$token   = (string) $request->get_param( 'refresh_token' );
		$hash    = hash( 'sha256', $token );
		$user_id = (int) $request->get_param( 'user_id' ); // Not a secret: the 256-bit refresh token is the credential.
		$invalid = new \WP_Error( 'invalid_refresh_token', 'Invalid refresh token.', array( 'status' => 401 ) );
		if ( $user_id < 1 || '' === $token || ! get_userdata( $user_id ) ) {
			return $invalid;
		}
		$tokens = get_user_meta( $user_id, self::META_REFRESH, true );
		if ( ! is_array( $tokens ) || ! isset( $tokens[ $hash ] ) || $tokens[ $hash ]['exp'] < time() ) {
			return $invalid;
		}
		$device = $tokens[ $hash ]['device'] ?? '';
		unset( $tokens[ $hash ] ); // Rotation: a refresh token is single-use.
		update_user_meta( $user_id, self::META_REFRESH, $tokens );
		return rest_ensure_response( array(
			'access_token'  => self::make_access_token( $user_id ),
			'refresh_token' => self::make_refresh_token( $user_id, $device ),
			'expires_in'    => self::ACCESS_TTL,
		) );
	}

	public static function forgot( \WP_REST_Request $request ) {
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$ip    = Rate_Limiter::client_ip();
		$ok    = rest_ensure_response( array( 'sent' => true ) ); // Always the same answer: no account enumeration.
		if ( Rate_Limiter::is_blocked( 'forgot_ip', $ip, 5 ) ) {
			return self::too_many();
		}
		Rate_Limiter::hit( 'forgot_ip', $ip, 15 * MINUTE_IN_SECONDS );
		if ( is_email( $email ) && email_exists( $email ) && ! Rate_Limiter::is_blocked( 'forgot_email', strtolower( $email ), 2 ) ) {
			Rate_Limiter::hit( 'forgot_email', strtolower( $email ), HOUR_IN_SECONDS );
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				$key = get_password_reset_key( $user );
				if ( ! is_wp_error( $key ) ) {
					$url     = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
					$subject = sprintf( '[%s] Password reset', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
					wp_mail( $user->user_email, $subject, "A password reset was requested for your account.\n\nReset it here: $url\n\nIf this was not you, ignore this email." );
				}
			}
		}
		return $ok;
	}

	public static function logout( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$token   = (string) $request->get_param( 'refresh_token' );
		$tokens  = get_user_meta( $user_id, self::META_REFRESH, true );
		if ( is_array( $tokens ) && '' !== $token ) {
			unset( $tokens[ hash( 'sha256', $token ) ] );
			update_user_meta( $user_id, self::META_REFRESH, $tokens );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function me() {
		return rest_ensure_response( self::user_payload( wp_get_current_user() ) );
	}
}
