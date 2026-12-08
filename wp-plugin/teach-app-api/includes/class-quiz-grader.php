<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/** Pure grading logic (no WordPress calls) so it can be unit tested. */
class Quiz_Grader {

	const SUPPORTED = array( 'true_or_false', 'single_choice', 'multi_choice' );

	public static function is_supported( $type ) {
		return in_array( $type, self::SUPPORTED, true );
	}

	/**
	 * @param array $questions [ ['id'=>int,'type'=>string,'mark'=>float,'answers'=>[ ['id'=>int,'correct'=>bool] ]] ]
	 * @param array $given     question id => list of answer ids chosen
	 * @return array{score:float,max:float,percent:int,passed:bool,details:array}
	 */
	public static function grade( array $questions, array $given, $passing_percent ) {
		$score   = 0.0;
		$max     = 0.0;
		$details = array();
		foreach ( $questions as $q ) {
			$mark = (float) $q['mark'];
			$max += $mark;
			$ids  = array_values( array_unique( array_map( 'intval', (array) ( $given[ $q['id'] ] ?? array() ) ) ) );
			sort( $ids );
			$valid   = array_map( static function ( $a ) {
				return (int) $a['id'];
			}, $q['answers'] );
			$correct = array();
			foreach ( $q['answers'] as $a ) {
				if ( $a['correct'] ) {
					$correct[] = (int) $a['id'];
				}
			}
			sort( $correct );
			$ids = array_values( array_intersect( $ids, $valid ) ); // Unknown answer ids are ignored.
			if ( 'multi_choice' !== $q['type'] && count( $ids ) > 1 ) {
				$ids = array(); // A single-answer question cannot have several answers.
			}
			$ok = $ids && $ids === $correct;
			if ( $ok ) {
				$score += $mark;
			}
			$details[] = array( 'question_id' => (int) $q['id'], 'correct' => $ok, 'correct_answers' => $correct, 'given' => $ids );
		}
		$percent = $max > 0 ? (int) floor( 100 * $score / $max ) : 0;
		return array(
			'score'   => $score,
			'max'     => $max,
			'percent' => $percent,
			'passed'  => $percent >= (int) $passing_percent,
			'details' => $details,
		);
	}
}
