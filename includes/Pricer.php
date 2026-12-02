<?php
/**
 * Server-side quote calculation.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Prices a form from USD options and a locked toman rate.
 */
final class Pricer {

	/**
	 * Flatten fields in display order.
	 *
	 * @param array<string,mixed> $schema Form schema.
	 * @return array<int,array<string,mixed>>
	 */
	public static function fields( array $schema ): array {
		$fields = array();

		foreach ( $schema['sections'] ?? array() as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}

			foreach ( $section['fields'] ?? array() as $field ) {
				if ( is_array( $field ) && ! empty( $field['id'] ) ) {
					$fields[] = $field;
				}
			}
		}

		return $fields;
	}

	/**
	 * Calculate lines and totals. Hidden fields are excluded.
	 *
	 * @param array<string,mixed> $schema Form schema.
	 * @param array<string,mixed> $answers Answers.
	 * @param array<string,mixed> $settings Form settings.
	 * @return array<string,mixed>
	 */
	public static function calculate( array $schema, array $answers, float $rate, array $settings ): array {
		$lines = array();
		$usd   = 0.0;
		$base  = max( 0, (float) ( $settings['base_price_usd'] ?? 0 ) );

		if ( $base > 0 ) {
			$lines[] = self::line( 'مبلغ پایه', $base, $rate );
			$usd    += $base;
		}

		foreach ( self::fields( $schema ) as $field ) {
			if ( 'note' === ( $field['type'] ?? '' ) ) {
				continue;
			}

			if ( ! Conditions::isVisible( $field, $answers ) ) {
				continue;
			}

			$value = $answers[ $field['id'] ] ?? null;
			$added = self::fieldUsd( $field, $value );

			if ( $added <= 0 ) {
				continue;
			}

			$lines[] = self::line( self::lineLabel( $field, $value ), $added, $rate );
			$usd    += $added;
		}

		$usd            = round( $usd, 2 );
		$total_toman    = Money::toman( $usd, $rate );
		$deposit_usd    = self::depositUsd( $usd, $settings );
		$deposit_toman  = Money::toman( $deposit_usd, $rate );
		$deposit_toman  = min( $deposit_toman, $total_toman );

		return array(
			'lines'                 => $lines,
			'total_usd'             => $usd,
			'total_toman'           => $total_toman,
			'deposit_usd'           => round( $deposit_usd, 2 ),
			'deposit_toman'         => $deposit_toman,
			'balance_after_deposit' => max( 0, $total_toman - $deposit_toman ),
			'rate'                  => $rate,
		);
	}

	/**
	 * Required-field errors for the current answers.
	 *
	 * @param array<string,mixed> $schema Form schema.
	 * @param array<string,mixed> $answers Answers.
	 * @return string[]
	 */
	public static function validate( array $schema, array $answers ): array {
		$errors = array();

		foreach ( self::fields( $schema ) as $field ) {
			if ( 'note' === ( $field['type'] ?? '' ) || ! Conditions::isRequired( $field, $answers ) ) {
				continue;
			}

			$value = $answers[ $field['id'] ] ?? null;
			$label = (string) ( $field['label'] ?? 'فیلد' );

			if ( ! self::filled( $value ) ) {
				$errors[] = sprintf( '«%s» را پر کن.', $label );
				continue;
			}

			if ( 'tel' === ( $field['type'] ?? '' ) ) {
				$digits = preg_replace( '/\D+/', '', (string) $value );
				if ( strlen( (string) $digits ) < 10 ) {
					$errors[] = sprintf( 'شماره «%s» درست نیست.', $label );
				}
			}

			if ( 'url' === ( $field['type'] ?? '' ) && ! preg_match( '#^https?://#i', (string) $value ) ) {
				$errors[] = sprintf( 'لینک «%s» باید با http شروع شود.', $label );
			}
		}

		return $errors;
	}

	/**
	 * Toman amount sent to a gateway for a payment mode.
	 *
	 * @param array<string,mixed> $pricing Pricing payload.
	 */
	public static function chargeToman( string $mode, array $pricing ): int {
		if ( 'deposit' === $mode ) {
			return (int) ( $pricing['deposit_toman'] ?? 0 );
		}

		if ( 'balance' === $mode ) {
			return (int) ( $pricing['remaining_toman'] ?? 0 );
		}

		return (int) ( $pricing['total_toman'] ?? 0 );
	}

	/**
	 * USD contributed by one visible field.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @param mixed               $value Submitted value.
	 */
	private static function fieldUsd( array $field, $value ): float {
		$type = (string) ( $field['type'] ?? 'text' );

		if ( in_array( $type, array( 'radio', 'select' ), true ) ) {
			$option = self::option( $field, (string) $value );
			return $option ? max( 0, (float) ( $option['price_usd'] ?? 0 ) ) : 0.0;
		}

		if ( 'checkbox' === $type ) {
			$sum = 0.0;
			foreach ( (array) $value as $id ) {
				$option = self::option( $field, (string) $id );
				if ( $option ) {
					$sum += max( 0, (float) ( $option['price_usd'] ?? 0 ) );
				}
			}
			return $sum;
		}

		$flat = max( 0, (float) ( $field['price_usd'] ?? 0 ) );

		if ( $flat > 0 && self::filled( $value ) ) {
			return $flat;
		}

		return 0.0;
	}

	/**
	 * Invoice line label, including the chosen option names.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @param mixed               $value Submitted value.
	 */
	private static function lineLabel( array $field, $value ): string {
		$label = (string) ( $field['label'] ?? '' );
		$type  = (string) ( $field['type'] ?? '' );

		if ( in_array( $type, array( 'radio', 'select' ), true ) ) {
			$option = self::option( $field, (string) $value );
			return $option ? trim( $label . ' — ' . (string) $option['label'], ' —' ) : $label;
		}

		if ( 'checkbox' === $type ) {
			$names = array();
			foreach ( (array) $value as $id ) {
				$option = self::option( $field, (string) $id );
				if ( $option ) {
					$names[] = (string) $option['label'];
				}
			}
			return $names ? $label . ' — ' . implode( '، ', $names ) : $label;
		}

		return $label;
	}

	/**
	 * Find an option by id.
	 *
	 * @param array<string,mixed> $field Field schema.
	 * @return array<string,mixed>|null
	 */
	private static function option( array $field, string $id ): ?array {
		foreach ( $field['options'] ?? array() as $option ) {
			if ( is_array( $option ) && (string) ( $option['id'] ?? '' ) === $id ) {
				return $option;
			}
		}

		return null;
	}

	/**
	 * Deposit portion of the USD total.
	 *
	 * @param array<string,mixed> $settings Form settings.
	 */
	private static function depositUsd( float $usd, array $settings ): float {
		$type  = (string) ( $settings['deposit_type'] ?? 'percent' );
		$value = max( 0, (float) ( $settings['deposit_value'] ?? 0 ) );

		if ( 'fixed_usd' === $type ) {
			return min( $usd, $value );
		}

		return round( $usd * min( $value, 100 ) / 100, 2 );
	}

	/**
	 * One invoice line.
	 *
	 * @return array{label:string,usd:float,toman:int}
	 */
	private static function line( string $label, float $usd, float $rate ): array {
		return array(
			'label' => $label,
			'usd'   => round( $usd, 2 ),
			'toman' => Money::toman( $usd, $rate ),
		);
	}

	/**
	 * Whether a value counts as filled.
	 *
	 * @param mixed $value Submitted value.
	 */
	private static function filled( $value ): bool {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( '' !== trim( (string) $item ) ) {
					return true;
				}
			}
			return false;
		}

		return '' !== trim( (string) $value );
	}
}
