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

	/** Cloudflare's published ranges (https://www.cloudflare.com/ips/). Update if Cloudflare changes them. */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** True when $ip belongs to the CIDR block (IPv4 or IPv6). */
	public static function ip_in_cidr( $ip, $cidr ) {
		list( $subnet, $bits ) = explode( '/', $cidr );
		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $subnet_bin[ $bytes ] ) & $mask );
	}

	public static function is_cloudflare_ip( $ip ) {
		foreach ( self::CLOUDFLARE_RANGES as $range ) {
			if ( self::ip_in_cidr( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Real client IP. Behind Cloudflare, REMOTE_ADDR is Cloudflare's edge, so every visitor would
	 * share one rate-limit bucket. CF-Connecting-IP is trusted ONLY when the request really comes
	 * from a Cloudflare address (otherwise an attacker could forge it to dodge the limiter).
	 */
	public static function client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		$ip     = $remote;
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare_ip( $remote ) ) {
			$cf = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( false !== filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				$ip = $cf;
			}
		}
		return apply_filters( 'teach_app_client_ip', $ip );
	}
}
