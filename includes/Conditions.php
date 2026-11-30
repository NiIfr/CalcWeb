<?php
/**
 * Conditional visibility and required state.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates form conditions against submitted answers.
 */
final class Conditions {

	/**
	 * Whether the field should be shown.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @param array<string,mixed> $answers Answers keyed by field id.
	 */
	public static function isVisible( array $field, array $answers ): bool {
		$block = $field['conditions'] ?? null;

		if ( ! is_array( $block ) || empty( $block['groups'] ) ) {
			return true;
		}

		$matched = self::matches( $block, $answers );
		$action  = (string) ( $block['action'] ?? 'show' );

		if ( 'hide' === $action ) {
			return ! $matched;
		}

		if ( 'require' === $action ) {
			return true;
		}

		return $matched;
	}

	/**
	 * Whether a visible field must be filled.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @param array<string,mixed> $answers Answers keyed by field id.
	 */
	public static function isRequired( array $field, array $answers ): bool {
		if ( ! self::isVisible( $field, $answers ) ) {
			return false;
		}

		$required = ! empty( $field['required'] );
		$block    = $field['conditions'] ?? null;

		if ( is_array( $block ) && 'require' === ( $block['action'] ?? '' ) && self::matches( $block, $answers ) ) {
			return true;
		}

		return $required;
	}

	/**
	 * Whether a condition block matches.
	 *
	 * @param array<string,mixed> $block Condition block.
	 * @param array<string,mixed> $answers Answers keyed by field id.
	 */
	public static function matches( array $block, array $answers ): bool {
		$groups = $block['groups'] ?? array();

		if ( ! is_array( $groups ) || array() === $groups ) {
			return false;
		}

		$results = array();

		foreach ( $groups as $group ) {
			if ( is_array( $group ) ) {
				$results[] = self::groupMatches( $group, $answers );
			}
		}

		if ( array() === $results ) {
			return false;
		}

		if ( 'any' === ( $block['match'] ?? 'all' ) ) {
			return in_array( true, $results, true );
		}

		return ! in_array( false, $results, true );
	}

	/**
	 * Whether one group of rules matches.
	 *
	 * @param array<string,mixed> $group Rule group.
	 * @param array<string,mixed> $answers Answers.
	 */
	private static function groupMatches( array $group, array $answers ): bool {
		$rules = $group['rules'] ?? array();

		if ( ! is_array( $rules ) || array() === $rules ) {
			return true;
		}

		$results = array();

		foreach ( $rules as $rule ) {
			if ( is_array( $rule ) ) {
				$results[] = self::ruleMatches( $rule, $answers );
			}
		}

		if ( array() === $results ) {
			return true;
		}

		if ( 'any' === ( $group['match'] ?? 'all' ) ) {
			return in_array( true, $results, true );
		}

		return ! in_array( false, $results, true );
	}

	/**
	 * Whether one rule matches.
	 *
	 * @param array<string,mixed> $rule Rule.
	 * @param array<string,mixed> $answers Answers.
	 */
	private static function ruleMatches( array $rule, array $answers ): bool {
		$field    = (string) ( $rule['field'] ?? '' );
		$operator = (string) ( $rule['operator'] ?? 'eq' );
		$expected = $rule['value'] ?? '';
		$actual   = $answers[ $field ] ?? '';

		return self::compare( $actual, $operator, $expected );
	}

	/**
	 * Compare an answer with the expected value.
	 *
	 * @param mixed $actual Submitted value.
	 * @param mixed $expected Expected value.
	 */
	private static function compare( $actual, string $operator, $expected ): bool {
		$list           = is_array( $actual ) ? array_map( 'strval', $actual ) : null;
		$actual_string  = is_array( $actual ) ? implode( ',', $actual ) : trim( (string) $actual );
		$expected_string = trim( (string) $expected );

		switch ( $operator ) {
			case 'empty':
				return null !== $list ? array() === $list : '' === $actual_string;
			case 'not_empty':
				return null !== $list ? array() !== $list : '' !== $actual_string;
			case 'neq':
				if ( null !== $list ) {
					return ! in_array( $expected_string, $list, true );
				}
				return $actual_string !== $expected_string;
			case 'in':
				$options = array_values(
					array_filter(
						array_map( 'trim', explode( ',', $expected_string ) ),
						static function ( $item ) {
							return '' !== $item;
						}
					)
				);
				if ( null !== $list ) {
					return count( array_intersect( $list, $options ) ) > 0;
				}
				return in_array( $actual_string, $options, true );
			case 'gt':
				return is_numeric( $actual_string ) && is_numeric( $expected_string ) && (float) $actual_string > (float) $expected_string;
			case 'lt':
				return is_numeric( $actual_string ) && is_numeric( $expected_string ) && (float) $actual_string < (float) $expected_string;
			case 'eq':
			default:
				if ( null !== $list ) {
					return in_array( $expected_string, $list, true );
				}
				return $actual_string === $expected_string;
		}
	}
}
