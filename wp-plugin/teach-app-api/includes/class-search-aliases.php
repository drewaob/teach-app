<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/** Pure helper: expands a search word to its FR / EN / AR spelling variants (Coptic names have many). */
class Search_Aliases {

	const GROUPS = array(
		array( 'shenouda', 'chenouda', 'shenoute', 'shenute', 'chenoute', 'شنودة', 'شنوده', 'شنودا' ),
		array( 'kyrillos', 'cyril', 'cyrille', 'kirollos', 'كيرلس', 'كيرلُّس' ),
		array( 'athanasius', 'athanase', 'athanasios', 'أثناسيوس', 'اثناسيوس' ),
		array( 'antonios', 'anthony', 'antoine', 'anba antonios', 'أنطونيوس', 'انطونيوس', 'أنبا أنطونيوس' ),
		array( 'macarius', 'macaire', 'makarios', 'مكاريوس', 'مقار', 'مقاريوس' ),
		array( 'mina', 'menas', 'mena', 'مينا' ),
		array( 'bishoy', 'pishoy', 'bichoï', 'bichoi', 'بيشوي' ),
		array( 'matta el meskeen', 'matthew the poor', 'matthieu le pauvre', 'متى المسكين' ),
		array( 'tadros', 'theodore', 'théodore', 'تادرس', 'ثيئودور' ),
		array( 'severus', 'sévère', 'severe', 'ساويرس', 'سويريوس' ),
		array( 'gregorios', 'gregory', 'grégoire', 'gregoire', 'غريغوريوس', 'غريغوريوس' ),
		array( 'coptic', 'copte', 'copt', 'قبطي', 'قبطية', 'القبطية' ),
		array( 'hymn', 'hymne', 'hymnes', 'ترنيمة', 'ألحان', 'الحان' ),
		array( 'liturgy', 'liturgie', 'قداس', 'القداس', 'ليتورجيا' ),
		array( 'bible', 'biblique', 'الكتاب المقدس', 'كتاب مقدس' ),
		array( 'patrology', 'patrologie', 'آباء', 'الآباء' ),
	);

	public static function normalize( $s ) {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $s ), 'UTF-8' ) : strtolower( trim( (string) $s ) );
		$s = preg_replace( '/[\x{064B}-\x{065F}\x{0670}]/u', '', $s ); // Arabic diacritics.
		$s = str_replace( array( 'أ', 'إ', 'آ' ), 'ا', $s );
		return $s;
	}

	/** @return string[] The term itself plus the variants of every group it belongs to. */
	public static function variants( $term ) {
		$norm = self::normalize( $term );
		$out  = array( trim( (string) $term ) );
		if ( '' === $norm ) {
			return array();
		}
		foreach ( self::GROUPS as $group ) {
			foreach ( $group as $alias ) {
				$a = self::normalize( $alias );
				if ( $a === $norm || false !== strpos( $norm, $a ) || ( strlen( $norm ) >= 3 && false !== strpos( $a, $norm ) ) ) {
					$out = array_merge( $out, $group );
					break;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}
}
