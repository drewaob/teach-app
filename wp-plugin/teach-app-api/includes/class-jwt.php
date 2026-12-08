<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

class Jwt_Exception extends \Exception {
	/** @var string */
	public $error_code;

	public function __construct( $error_code ) {
		parent::__construct( $error_code );
		$this->error_code = $error_code;
	}
}

/**
 * Minimal HS256 JWT implementation (no dependency).
 */
class Jwt {

	public static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	public static function b64_decode( $data ) {
		$padded = str_pad( strtr( $data, '-_', '+/' ), strlen( $data ) % 4 ? strlen( $data ) + 4 - strlen( $data ) % 4 : strlen( $data ), '=' );
		return base64_decode( $padded, true );
	}

	public static function encode( array $claims, $secret ) {
		$header  = self::b64( wp_json_encode_compat( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) );
		$payload = self::b64( wp_json_encode_compat( $claims ) );
		$sig     = self::b64( hash_hmac( 'sha256', "$header.$payload", $secret, true ) );
		return "$header.$payload.$sig";
	}

	/**
	 * @throws Jwt_Exception With error_code invalid_token | token_expired.
	 * @return array Claims.
	 */
	public static function decode( $token, $secret, $issuer, $now = null ) {
		$now   = null === $now ? time() : $now;
		$parts = explode( '.', (string) $token );
		if ( 3 !== count( $parts ) || '' === $secret ) {
			throw new Jwt_Exception( 'invalid_token' );
		}
		list( $h, $p, $s ) = $parts;
		$header = json_decode( (string) self::b64_decode( $h ), true );
		if ( ! is_array( $header ) || ( $header['alg'] ?? '' ) !== 'HS256' ) {
			throw new Jwt_Exception( 'invalid_token' ); // Rejects "none" and algorithm confusion.
		}
		$expected = self::b64( hash_hmac( 'sha256', "$h.$p", $secret, true ) );
		if ( ! hash_equals( $expected, $s ) ) {
			throw new Jwt_Exception( 'invalid_token' );
		}
		$claims = json_decode( (string) self::b64_decode( $p ), true );
		if ( ! is_array( $claims ) || ( $claims['iss'] ?? '' ) !== $issuer || empty( $claims['sub'] ) ) {
			throw new Jwt_Exception( 'invalid_token' );
		}
		if ( ! isset( $claims['exp'] ) || (int) $claims['exp'] < $now ) {
			throw new Jwt_Exception( 'token_expired' );
		}
		return $claims;
	}
}

if ( ! function_exists( __NAMESPACE__ . '\\wp_json_encode_compat' ) ) {
	function wp_json_encode_compat( $value ) {
		return function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
	}
}
