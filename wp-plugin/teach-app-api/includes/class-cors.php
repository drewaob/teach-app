<?php
/**
 * CORS for the web preview of the app. Off unless origins are listed in the option
 * `teach_app_cors_origins` (one exact origin per line, https only; localhost allowed over http).
 * Only the teach-app/v1 namespace is affected.
 */

namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

class Cors {
	public static function init() {
		add_filter( 'rest_pre_serve_request', array( self::class, 'headers' ), 5, 4 );
		add_action( 'rest_api_init', array( self::class, 'preflight' ), 1 );
	}

	/** Pure: returns the origin when it is allowed, else ''. */
	public static function allowed( $origin, $list ) {
		$origin = rtrim( trim( (string) $origin ), '/' );
		foreach ( preg_split( '/\s+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY ) as $o ) {
			$o = rtrim( $o, '/' );
			if ( $o === $origin && preg_match( '#^(https://[a-z0-9.-]+(:\d+)?|http://(localhost|127\.0\.0\.1)(:\d+)?)$#i', $o ) ) {
				return $origin;
			}
		}
		return '';
	}

	private static function send( $origin ) {
		header( 'Access-Control-Allow-Origin: ' . $origin );
		header( 'Vary: Origin', false );
		header( 'Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, X-Teach-Token' );
		header( 'Access-Control-Max-Age: 600' );
	}

	private static function ours() {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore
		return false !== strpos( $route, '/' . TEACH_APP_API_NAMESPACE ) || false !== strpos( $uri, TEACH_APP_API_NAMESPACE );
	}

	public static function headers( $served, $result, $request, $server ) {
		$o = self::allowed( isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) $_SERVER['HTTP_ORIGIN'] : '', get_option( 'teach_app_cors_origins', '' ) ); // phpcs:ignore
		if ( $o && 0 === strpos( (string) $request->get_route(), '/' . TEACH_APP_API_NAMESPACE ) ) {
			self::send( $o );
		}
		return $served;
	}

	public static function preflight() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'OPTIONS' !== $_SERVER['REQUEST_METHOD'] || ! self::ours() ) { // phpcs:ignore
			return;
		}
		$o = self::allowed( isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) $_SERVER['HTTP_ORIGIN'] : '', get_option( 'teach_app_cors_origins', '' ) ); // phpcs:ignore
		if ( $o ) {
			self::send( $o );
			status_header( 204 );
			exit;
		}
	}
}
