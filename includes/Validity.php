<?php
/**
 * Proforma validity.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * A new payment attempt stops when the proforma is past its stored deadline.
 * A return for an attempt that started in time is still accepted.
 */
final class Validity {

	/**
	 * Unix time when this proforma stops accepting new attempts.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function until( array $order, int $fallback_days ): int {
		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$stored  = (string) ( $order['valid_until'] ?? '' );
		if ( '' === $stored ) {
			$stored = (string) ( $pricing['valid_until'] ?? '' );
		}
		if ( '' !== $stored ) {
			$time = strtotime( $stored );
			return false === $time ? 0 : $time;
		}

		$created = strtotime( (string) ( $order['created_at'] ?? '' ) );
		if ( false === $created ) {
			return 0;
		}

		return $created + ( max( 1, $fallback_days ) * DAY_IN_SECONDS );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function expired( array $order, int $now, int $fallback_days ): bool {
		$until = self::until( $order, $fallback_days );
		return $until > 0 && $now > $until;
	}

	/**
	 * Whether a brand-new gateway attempt may be created.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function canStart( array $order, int $now, int $fallback_days ): bool {
		return ! self::expired( $order, $now, $fallback_days );
	}
}
