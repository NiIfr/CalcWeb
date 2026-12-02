<?php
/**
 * Binds a gateway return to one stored payment attempt.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Prefers the attempt id, then the gateway reference, then a single legacy attempt.
 */
final class ReturnMatcher {

	/**
	 * @param array<string,mixed>              $order Order.
	 * @param array<int,array<string,mixed>>   $payments Payments.
	 * @param array<string,mixed>              $callback Callback identity.
	 * @return array{payment:array<string,mixed>|null,confident:bool,reason:string}
	 */
	public static function match( array $order, array $payments, array $callback ): array {
		$order_id = (int) ( $order['id'] ?? 0 );
		$gateway  = (string) ( $callback['gateway'] ?? '' );
		$mine     = self::forGateway( $payments, $order_id, $gateway );
		$attempt  = (int) ( $callback['attempt_id'] ?? 0 );

		if ( $attempt > 0 ) {
			$found = self::byId( $payments, $attempt );
			if ( ! $found || (int) $found['order_id'] !== $order_id || (string) $found['gateway'] !== $gateway ) {
				return array(
					'payment'   => null,
					'confident' => false,
					'reason'    => 'attempt',
				);
			}

			return array(
				'payment'   => $found,
				'confident' => true,
				'reason'    => 'attempt',
			);
		}

		$by_reference = self::byReference( $mine, $callback );
		if ( 1 === count( $by_reference ) ) {
			return array(
				'payment'   => $by_reference[0],
				'confident' => true,
				'reason'    => 'reference',
			);
		}

		if ( count( $by_reference ) > 1 ) {
			return array(
				'payment'   => null,
				'confident' => false,
				'reason'    => 'reference',
			);
		}

		if ( self::hasReference( $callback ) ) {
			return array(
				'payment'   => null,
				'confident' => false,
				'reason'    => 'reference',
			);
		}

		if ( 1 === count( $mine ) ) {
			return array(
				'payment'   => $mine[0],
				'confident' => true,
				'reason'    => 'legacy',
			);
		}

		return array(
			'payment'   => null,
			'confident' => false,
			'reason'    => 'ambiguous',
		);
	}

	/**
	 * The callback reference belongs to this payment.
	 *
	 * @param array<string,mixed> $payment Payment.
	 * @param array<string,mixed> $callback Callback.
	 */
	public static function referenceOk( array $payment, array $callback, string $reason ): bool {
		if ( (string) $payment['gateway'] !== (string) ( $callback['gateway'] ?? '' ) ) {
			return false;
		}

		if ( 'legacy' === $reason ) {
			return true;
		}

		$gateway = (string) $payment['gateway'];

		if ( 'zarinpal' === $gateway ) {
			$authority = (string) ( $callback['authority'] ?? '' );
			return '' !== $authority && hash_equals( (string) $payment['authority'], $authority );
		}

		if ( 'digipay' === $gateway ) {
			$provider = (string) ( $callback['provider_id'] ?? '' );
			return '' !== $provider && hash_equals( (string) $payment['authority'], $provider );
		}

		$token = (string) ( $callback['authority'] ?? '' );
		$tx    = (string) ( $callback['transaction_id'] ?? '' );
		$ok    = false;

		if ( '' !== $token ) {
			if ( ! hash_equals( (string) $payment['authority'], $token ) ) {
				return false;
			}
			$ok = true;
		}

		if ( '' !== $tx ) {
			if ( self::snappPaymentId( $tx ) !== (int) $payment['id'] ) {
				return false;
			}
			$ok = true;
		}

		return $ok || 'attempt' === $reason;
	}

	/**
	 * Snapp Pay transaction ids are `u` plus the payment id.
	 */
	public static function snappPaymentId( string $transaction_id ): int {
		if ( 1 !== preg_match( '/^u(\d{1,10})$/', $transaction_id, $matches ) ) {
			return 0;
		}

		return (int) $matches[1];
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<int,array<string,mixed>>
	 */
	private static function forGateway( array $payments, int $order_id, string $gateway ): array {
		$rows = array();
		foreach ( $payments as $payment ) {
			if ( (int) $payment['order_id'] === $order_id && (string) $payment['gateway'] === $gateway ) {
				$rows[] = $payment;
			}
		}
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<string,mixed>|null
	 */
	private static function byId( array $payments, int $id ): ?array {
		foreach ( $payments as $payment ) {
			if ( (int) $payment['id'] === $id ) {
				return $payment;
			}
		}
		return null;
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments for one gateway.
	 * @param array<string,mixed>            $callback Callback.
	 * @return array<int,array<string,mixed>>
	 */
	private static function byReference( array $payments, array $callback ): array {
		$rows = array();
		foreach ( $payments as $payment ) {
			if ( self::referenceOk( $payment, $callback, 'reference' ) ) {
				$rows[] = $payment;
			}
		}
		return $rows;
	}

	/**
	 * @param array<string,mixed> $callback Callback.
	 */
	private static function hasReference( array $callback ): bool {
		return '' !== (string) ( $callback['authority'] ?? '' )
			|| '' !== (string) ( $callback['provider_id'] ?? '' )
			|| '' !== (string) ( $callback['transaction_id'] ?? '' );
	}
}
