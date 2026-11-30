<?php
/**
 * Answer cleanup and customer fields.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Turns raw request answers into the values the pricer accepts.
 */
final class Answers {

	/**
	 * Keep only known fields and real option ids.
	 *
	 * @param array<string,mixed> $schema Form schema.
	 * @param array<string,mixed> $input Raw answers.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $schema, array $input ): array {
		$clean = array();

		foreach ( Pricer::fields( $schema ) as $field ) {
			$id = (string) $field['id'];
			if ( ! array_key_exists( $id, $input ) ) {
				continue;
			}

			$type  = (string) ( $field['type'] ?? 'text' );
			$value = $input[ $id ];

			if ( 'checkbox' === $type ) {
				$allowed = self::optionIds( $field );
				$picked  = array();
				foreach ( (array) $value as $item ) {
					$item = (string) $item;
					if ( in_array( $item, $allowed, true ) && ! in_array( $item, $picked, true ) ) {
						$picked[] = $item;
					}
				}
				$clean[ $id ] = $picked;
				continue;
			}

			if ( in_array( $type, array( 'radio', 'select' ), true ) ) {
				$item = (string) $value;
				$clean[ $id ] = in_array( $item, self::optionIds( $field ), true ) ? $item : '';
				continue;
			}

			if ( 'color' === $type ) {
				$text = trim( (string) $value );
				$clean[ $id ] = preg_match( '/^#[0-9a-fA-F]{6}$/', $text ) ? strtolower( $text ) : '';
				continue;
			}

			if ( 'file' === $type ) {
				$text = str_replace( '\\', '/', (string) $value );
				$clean[ $id ] = preg_match( '#^ultrafact/logos/[A-Za-z0-9._-]+$#', $text ) ? $text : '';
				continue;
			}

			$text = trim( wp_strip_all_tags( (string) $value ) );
			if ( function_exists( 'mb_substr' ) ) {
				$text = mb_substr( $text, 0, 5000 );
			} else {
				$text = substr( $text, 0, 5000 );
			}

			if ( 'url' === $type && '' !== $text && function_exists( 'esc_url_raw' ) ) {
				$text = (string) esc_url_raw( $text );
			}

			$clean[ $id ] = $text;
		}

		return $clean;
	}

	/**
	 * Read the named customer roles out of a form.
	 *
	 * @param array<string,mixed> $schema Form schema.
	 * @param array<string,mixed> $answers Clean answers.
	 * @return array<string,string>
	 */
	public static function customer( array $schema, array $answers ): array {
		$customer = array(
			'first_name'  => '',
			'last_name'   => '',
			'phone'       => '',
			'business'    => '',
			'sample_url'  => '',
			'logo'        => '',
			'brand_color' => '',
		);

		foreach ( Pricer::fields( $schema ) as $field ) {
			$role = (string) ( $field['role'] ?? '' );
			if ( '' === $role || ! array_key_exists( $role, $customer ) ) {
				continue;
			}
			$value = $answers[ $field['id'] ] ?? '';
			$customer[ $role ] = is_array( $value ) ? implode( '، ', $value ) : trim( (string) $value );
		}

		$customer['name'] = trim( $customer['first_name'] . ' ' . $customer['last_name'] );

		return $customer;
	}

	/**
	 * Option ids for a choice field.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @return string[]
	 */
	private static function optionIds( array $field ): array {
		$ids = array();
		foreach ( $field['options'] ?? array() as $option ) {
			if ( is_array( $option ) && isset( $option['id'] ) ) {
				$ids[] = (string) $option['id'];
			}
		}
		return $ids;
	}
}
