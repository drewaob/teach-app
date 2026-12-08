<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Fixed-window counter stored in transients. Used to throttle login, registration
 * and password-reset requests.
 */
class Rate_Limiter {

	private static function key( $bucket, $id ) {
		return 'teach_app_rl_' . md5( $bucket . '|' . $id );
	}

	/** True when the bucket is already over its limit. */
	public static function is_blocked( $bucket, $id, $max ) {
		return (int) get_transient( self::key( $bucket, $id ) ) >= $max;
	}

	/** Records one hit. */
	public static function hit( $bucket, $id, $window_seconds ) {
		$key   = self::key( $bucket, $id );
		$count = (int) get_transient( $key );
		// Keep the original expiry window: only set the TTL on the first hit.
		set_transient( $key, $count + 1, 0 === $count ? $window_seconds : max( 60, $window_seconds ) );
	}

	public static function reset( $bucket, $id ) {
		delete_transient( self::key( $bucket, $id ) );
	}

	/** Client IP. Proxy headers are NOT trusted unless a filter opts in. */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		return apply_filters( 'teach_app_client_ip', $ip );
	}
}
