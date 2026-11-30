<?php
/**
 * Form schema cleanup.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes builder JSON before it is stored.
 */
final class Schema {

	public const TYPES = array( 'text', 'textarea', 'tel', 'url', 'file', 'color', 'checkbox', 'radio', 'select', 'note' );

	public const ROLES = array( '', 'first_name', 'last_name', 'phone', 'business', 'sample_url', 'logo', 'brand_color' );

	public const OPERATORS = array( 'eq', 'neq', 'in', 'empty', 'not_empty', 'gt', 'lt' );

	/**
	 * Clean a schema coming from the builder.
	 *
	 * @param array<string,mixed> $schema Raw schema.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $schema ): array {
		$sections = array();
		$seen     = array();

		foreach ( array_slice( (array) ( $schema['sections'] ?? array() ), 0, 30 ) as $index => $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}

			$section_id = self::id( (string) ( $section['id'] ?? '' ), 'sec_' . ( $index + 1 ), $seen );
			$fields     = array();

			foreach ( array_slice( (array) ( $section['fields'] ?? array() ), 0, 40 ) as $field_index => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}

				$type = (string) ( $field['type'] ?? 'text' );
				if ( ! in_array( $type, self::TYPES, true ) ) {
					$type = 'text';
				}

				$field_id = self::id( (string) ( $field['id'] ?? '' ), 'f_' . ( $field_index + 1 ), $seen );
				$role     = (string) ( $field['role'] ?? '' );
				if ( ! in_array( $role, self::ROLES, true ) ) {
					$role = '';
				}

				$clean = array(
					'id'          => $field_id,
					'type'        => $type,
					'label'       => self::text( $field['label'] ?? '', 180 ),
					'placeholder' => self::text( $field['placeholder'] ?? '', 180 ),
					'help'        => self::text( $field['help'] ?? '', 400 ),
					'required'    => ! empty( $field['required'] ),
					'role'        => $role,
					'price_usd'   => self::usd( $field['price_usd'] ?? 0 ),
					'options'     => self::options( $field['options'] ?? array() ),
					'conditions'  => self::conditions( $field['conditions'] ?? array() ),
				);

				if ( '' === $clean['label'] ) {
					$clean['label'] = 'فیلد';
				}

				$fields[] = $clean;
			}

			$sections[] = array(
				'id'     => $section_id,
				'title'  => self::text( $section['title'] ?? 'بخش', 180 ) ?: 'بخش',
				'fields' => $fields,
			);
		}

		if ( array() === $sections ) {
			$sections[] = array(
				'id'     => 'sec_main',
				'title'  => 'فرم',
				'fields' => array(),
			);
		}

		return array( 'sections' => $sections );
	}

	/**
	 * Clean per-form pricing settings.
	 *
	 * @param array<string,mixed> $settings Raw settings.
	 * @return array<string,mixed>
	 */
	public static function settings( array $settings ): array {
		$type = (string) ( $settings['deposit_type'] ?? 'percent' );

		return array(
			'base_price_usd' => self::usd( $settings['base_price_usd'] ?? 0 ),
			'deposit_type'   => 'fixed_usd' === $type ? 'fixed_usd' : 'percent',
			'deposit_value'  => self::usd( $settings['deposit_value'] ?? 0 ),
			'consultation'   => ! empty( $settings['consultation'] ),
		);
	}

	/**
	 * Keep a safe field id unique inside the form.
	 *
	 * @param array<string,bool> $seen Seen ids, passed by reference.
	 */
	private static function id( string $value, string $fallback, array &$seen ): string {
		$id = strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) );
		if ( '' === $id ) {
			$id = $fallback;
		}
		$base = $id;
		$n    = 2;
		while ( isset( $seen[ $id ] ) ) {
			$id = $base . '_' . $n;
			++$n;
		}
		$seen[ $id ] = true;
		return substr( $id, 0, 40 );
	}

	/**
	 * Plain one-line text.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function text( $value, int $limit ): string {
		$text = trim( wp_strip_all_tags( (string) $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $limit );
		}
		return substr( $text, 0, $limit );
	}

	/**
	 * Non-negative USD amount.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function usd( $value ): float {
		$number = (float) $value;
		if ( $number < 0 ) {
			return 0.0;
		}
		return round( min( $number, 1000000 ), 2 );
	}

	/**
	 * Clean choice options.
	 *
	 * @param mixed $options Raw options.
	 * @return array<int,array<string,mixed>>
	 */
	private static function options( $options ): array {
		$clean = array();
		$seen  = array();

		foreach ( array_slice( (array) $options, 0, 50 ) as $index => $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}
			$id      = self::id( (string) ( $option['id'] ?? '' ), 'opt_' . ( $index + 1 ), $seen );
			$clean[] = array(
				'id'        => $id,
				'label'     => self::text( $option['label'] ?? '', 180 ) ?: 'گزینه',
				'price_usd' => self::usd( $option['price_usd'] ?? 0 ),
			);
		}

		return $clean;
	}

	/**
	 * Clean a condition block.
	 *
	 * @param mixed $block Raw conditions.
	 * @return array<string,mixed>
	 */
	private static function conditions( $block ): array {
		if ( ! is_array( $block ) ) {
			return array(
				'action' => 'show',
				'match'  => 'all',
				'groups' => array(),
			);
		}

		$action = (string) ( $block['action'] ?? 'show' );
		if ( ! in_array( $action, array( 'show', 'hide', 'require' ), true ) ) {
			$action = 'show';
		}

		$groups = array();
		foreach ( array_slice( (array) ( $block['groups'] ?? array() ), 0, 8 ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$rules = array();
			foreach ( array_slice( (array) ( $group['rules'] ?? array() ), 0, 12 ) as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$operator = (string) ( $rule['operator'] ?? 'eq' );
				if ( ! in_array( $operator, self::OPERATORS, true ) ) {
					$operator = 'eq';
				}
				$rules[] = array(
					'field'    => substr( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) ( $rule['field'] ?? '' ) ), 0, 40 ),
					'operator' => $operator,
					'value'    => self::text( $rule['value'] ?? '', 180 ),
				);
			}
			$groups[] = array(
				'match' => 'any' === ( $group['match'] ?? 'all' ) ? 'any' : 'all',
				'rules' => $rules,
			);
		}

		return array(
			'action' => $action,
			'match'  => 'any' === ( $block['match'] ?? 'all' ) ? 'any' : 'all',
			'groups' => $groups,
		);
	}
}
