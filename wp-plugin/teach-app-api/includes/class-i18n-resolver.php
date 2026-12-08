<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Resolves the `_teach_i18n` course meta for one language.
 *
 * Shape: { fr: {title, html, sections:{orig:translated}}, ar: {...}, hide:{fr:[],ar:[],en:[]} }
 * English is the source language: it falls back to the original course data.
 */
class I18n_Resolver {

	const LANGS = array( 'en', 'fr', 'ar' );

	public static function normalize_lang( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		return in_array( $lang, self::LANGS, true ) ? $lang : 'en';
	}

	/** Accepts the raw meta value: array, JSON string or serialized array. */
	public static function parse_meta( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		if ( function_exists( 'maybe_unserialize' ) ) {
			$maybe = maybe_unserialize( $raw );
			return is_array( $maybe ) ? $maybe : array();
		}
		return array();
	}

	private static function clean( $value ) {
		return is_string( $value ) && '' !== trim( $value ) ? $value : null;
	}

	private static function norm( $s ) {
		return mb_strtolower( trim( (string) $s ) );
	}

	public static function title( array $meta, $lang, $original ) {
		return self::clean( $meta[ $lang ]['title'] ?? null ) ?? $original;
	}

	public static function html( array $meta, $lang, $original ) {
		return self::clean( $meta[ $lang ]['html'] ?? null ) ?? $original;
	}

	/** Translated title of a section, falling back to the original. */
	public static function section_title( array $meta, $lang, $original ) {
		$map = $meta[ $lang ]['sections'] ?? array();
		if ( ! is_array( $map ) ) {
			return $original;
		}
		if ( isset( $map[ $original ] ) && self::clean( $map[ $original ] ) ) {
			return $map[ $original ];
		}
		$wanted = self::norm( $original );
		foreach ( $map as $orig => $translated ) {
			if ( self::norm( $orig ) === $wanted && self::clean( $translated ) ) {
				return $translated;
			}
		}
		return $original;
	}

	/**
	 * Is this section hidden in the given language? `hide[lang]` may list the
	 * original title, the translated title or the numeric section id.
	 */
	public static function is_hidden( array $meta, $lang, $section_id, $original_title ) {
		$list = $meta['hide'][ $lang ] ?? array();
		if ( ! is_array( $list ) || ! $list ) {
			return false;
		}
		$candidates = array(
			self::norm( $original_title ),
			self::norm( self::section_title( $meta, $lang, $original_title ) ),
			self::norm( (string) $section_id ),
		);
		foreach ( $list as $entry ) {
			if ( in_array( self::norm( $entry ), $candidates, true ) ) {
				return true;
			}
		}
		return false;
	}
}
