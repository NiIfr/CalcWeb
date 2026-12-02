<?php
/**
 * One idempotent decision for a gateway return.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Ledger;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a callback and the stored attempts into the next order and payment rows.
 * A second call with the same confirmed payment does not move a successful order backwards.
 */
final class Settlement {

	/**
	 * @param array<string,mixed>                     $order Order.
	 * @param array<int,array<string,mixed>>          $payments Payments.
	 * @param array<string,mixed>                     $callback Callback identity.
	 * @param array<string,mixed>|null                $verdict Gateway verdict, or null to recover a stored confirmation.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	public static function apply( array $order, array $payments, array $callback, ?array $verdict ): array {
		$match   = ReturnMatcher::match( $order, $payments, $callback );
		$payment = $match['payment'];

		if ( ! $match['confident'] || ! is_array( $payment ) ) {
			return self::reviewOrder( $order, $payments, 'بازگشت درگاه به تراکنش مشخصی وصل نشد و برای بررسی ثبت شد.' );
		}

		if ( null === $verdict ) {
			if ( 'verified' !== (string) $payment['status'] ) {
				return array(
					'action'   => 'pending',
					'order'    => $order,
					'payments' => $payments,
				);
			}
			$verdict = self::storedVerdict( $payment );
		}

		$outcome = (string) ( $verdict['outcome'] ?? 'ambiguous' );

		if ( 'failure' === $outcome && 'verified' === (string) $payment['status'] ) {
			return array(
				'action'   => 'ignore',
				'order'    => $order,
				'payments' => $payments,
			);
		}

		if ( 'success' === $outcome ) {
			return self::succeed( $order, $payments, $callback, $payment, $verdict, (string) $match['reason'] );
		}

		if ( 'failure' === $outcome ) {
			return self::fail( $order, $payments, $payment, (string) ( $verdict['message'] ?? 'پرداخت انجام نشد.' ), $verdict['raw'] ?? array() );
		}

		return self::reviewPayment( $order, $payments, $payment, (string) ( $verdict['message'] ?? 'وضعیت بازگشت برای بررسی ثبت شد.' ), $verdict['raw'] ?? array() );
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @param array<string,mixed>            $callback Callback.
	 * @param array<string,mixed>            $payment Payment.
	 * @param array<string,mixed>            $verdict Verdict.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	private static function succeed( array $order, array $payments, array $callback, array $payment, array $verdict, string $reason ): array {
		if ( (int) $payment['order_id'] !== (int) $order['id'] || (string) $payment['gateway'] !== (string) ( $callback['gateway'] ?? '' ) ) {
			return self::reviewOrder( $order, $payments, 'تراکنش به این سفارش تعلق ندارد و برای بررسی ثبت شد.' );
		}

		if ( ! ReturnMatcher::referenceOk( $payment, $callback, $reason ) && empty( $verdict['stored'] ) ) {
			return self::reviewPayment( $order, $payments, $payment, 'شناسه مرجع با این تراکنش یکی نیست.', $verdict['raw'] ?? array() );
		}

		$reported = array_key_exists( 'reported_amount', $verdict ) ? $verdict['reported_amount'] : null;
		$reported = null === $reported ? null : (int) $reported;
		if ( ! GatewayAmount::reportedMatches( (string) $payment['gateway'], $payment, $reported ) ) {
			return self::reviewPayment( $order, $payments, $payment, 'مبلغ برگشتی با مبلغ این تراکنش یکی نیست.', $verdict['raw'] ?? array() );
		}

		$verified = (int) ( $verdict['verified_toman'] ?? 0 );
		$ref      = trim( (string) ( $verdict['ref'] ?? '' ) );

		if ( empty( $verdict['stored'] ) && ( $verified !== (int) $payment['amount_toman'] || $verified < 1 || '' === $ref ) ) {
			return self::reviewPayment( $order, $payments, $payment, 'مبلغ تأییدشده یا شماره پیگیری با تراکنش ذخیره‌شده یکی نیست.', $verdict['raw'] ?? array() );
		}

		if ( 'verified' === (string) $payment['status'] ) {
			$stored_ref = (string) $payment['ref_id'];
			if ( '' !== $stored_ref && '' !== $ref && $stored_ref !== $ref ) {
				return self::reviewOrder( $order, $payments, 'شماره پیگیری جدید با پرداخت تأییدشده فرق دارد و جایگزین نشد.' );
			}
			return self::recover( $order, $payments );
		}

		$payment['status']         = 'verified';
		$payment['verified_toman'] = $verified;
		$payment['ref_id']         = $ref;
		$payment['raw']            = is_array( $verdict['raw'] ?? null ) ? $verdict['raw'] : array();
		$payments                  = self::replace( $payments, $payment );
		$state                     = self::recover( $order, $payments );
		if ( 'ignore' === $state['action'] ) {
			return $state;
		}
		$state['action'] = Ledger::paid( $payments, (int) $order['id'] ) > Ledger::agreed( $order ) ? 'discrepancy' : 'applied';
		return $state;
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	private static function recover( array $order, array $payments ): array {
		if ( self::reflects( $order, $payments ) ) {
			return array(
				'action'   => 'ignore',
				'order'    => $order,
				'payments' => $payments,
			);
		}

		$projected = Ledger::project( $order, $payments );
		$latest    = Ledger::effective( $payments, (int) $order['id'] );
		$mode      = $latest ? (string) $latest[ count( $latest ) - 1 ]['mode'] : (string) ( $order['payment_mode'] ?? '' );
		$order['status']       = $projected['status'];
		$order['payment_mode'] = $mode;
		$order['pricing']      = $projected['pricing'];

		return array(
			'action'   => 'recovered',
			'order'    => $order,
			'payments' => $payments,
		);
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @param array<string,mixed>            $payment Payment.
	 * @param array<string,mixed>|mixed      $raw Raw payload.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	private static function fail( array $order, array $payments, array $payment, string $message, $raw ): array {
		if ( 'verified' !== (string) $payment['status'] ) {
			$payment['status'] = 'failed';
			$payment['raw']    = self::raw( $raw, $message );
			$payments          = self::replace( $payments, $payment );
		}

		$confirmed = self::verifiedFor( $payments, (int) $order['id'] );
		if ( $confirmed ) {
			$state           = self::recover( $order, $payments );
			$state['action'] = 'ignore_late';
			return $state;
		}

		$pricing            = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$pricing['failure'] = $message;
		$order['status']    = 'failed';
		$order['pricing']   = $pricing;

		return array(
			'action'   => 'failed',
			'order'    => $order,
			'payments' => $payments,
		);
	}

	/**
	 * @param array<string,mixed> $payment Stored confirmation.
	 * @return array<string,mixed>
	 */
	private static function storedVerdict( array $payment ): array {
		return array(
			'outcome'         => 'success',
			'ref'             => (string) $payment['ref_id'],
			'verified_toman'  => (int) $payment['verified_toman'],
			'reported_amount' => null,
			'stored'          => true,
			'message'         => '',
			'raw'             => is_array( $payment['raw'] ?? null ) ? $payment['raw'] : array(),
		);
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Settling payment.
	 * @return array<string,mixed>
	 */
	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 */
	private static function reflects( array $order, array $payments ): bool {
		$projected = Ledger::project( $order, $payments );
		if ( ! in_array( (string) $order['status'], array( 'paid', 'deposit' ), true ) ) {
			return false;
		}
		if ( (string) $order['status'] !== $projected['status'] ) {
			return false;
		}

		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();

		return (int) ( $pricing['paid_toman'] ?? -1 ) === $projected['paid']
			&& (int) ( $pricing['remaining_toman'] ?? -1 ) === $projected['remaining']
			&& (string) ( $pricing['transaction_id'] ?? '' ) === (string) ( $projected['pricing']['transaction_id'] ?? '' );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	private static function settled( array $order ): bool {
		return in_array( (string) ( $order['status'] ?? '' ), array( 'paid', 'deposit' ), true );
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<int,array<string,mixed>>
	 */
	private static function verifiedFor( array $payments, int $order_id ): array {
		$rows = array();
		foreach ( $payments as $payment ) {
			if ( (int) $payment['order_id'] === $order_id && 'verified' === (string) $payment['status'] && (int) $payment['verified_toman'] > 0 ) {
				$rows[] = $payment;
			}
		}

		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return (int) $left['id'] <=> (int) $right['id'];
			}
		);

		return $rows;
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	private static function reviewOrder( array $order, array $payments, string $message ): array {
		if ( self::settled( $order ) && self::hasReview( $order, $message ) ) {
			return array(
				'action'   => 'ignore',
				'order'    => $order,
				'payments' => $payments,
			);
		}

		return array(
			'action'   => 'review',
			'order'    => self::withReview( $order, $message ),
			'payments' => $payments,
		);
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @param array<string,mixed>            $payment Payment.
	 * @param mixed                          $raw Raw payload.
	 * @return array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>}
	 */
	private static function reviewPayment( array $order, array $payments, array $payment, string $message, $raw ): array {
		if ( 'verified' !== (string) $payment['status'] ) {
			$payment['status'] = 'review';
			$payment['raw']    = self::raw( $raw, $message );
			$payments          = self::replace( $payments, $payment );
		}

		return array(
			'action'   => 'review',
			'order'    => self::withReview( $order, $message ),
			'payments' => $payments,
		);
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @return array<string,mixed>
	 */
	private static function withReview( array $order, string $message ): array {
		$pricing           = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$pricing['review'] = $message;
		$order['pricing']  = $pricing;
		return $order;
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	private static function hasReview( array $order, string $message ): bool {
		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		return (string) ( $pricing['review'] ?? '' ) === $message;
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @param array<string,mixed>            $payment Payment.
	 * @return array<int,array<string,mixed>>
	 */
	private static function replace( array $payments, array $payment ): array {
		$next = array();
		$seen = false;
		foreach ( $payments as $row ) {
			if ( (int) $row['id'] === (int) $payment['id'] ) {
				$next[] = $payment;
				$seen   = true;
				continue;
			}
			$next[] = $row;
		}
		if ( ! $seen ) {
			$next[] = $payment;
		}
		return $next;
	}

	/**
	 * @param mixed $raw Raw payload.
	 * @return array<string,mixed>
	 */
	private static function raw( $raw, string $message ): array {
		$body = is_array( $raw ) ? $raw : array();
		$body['ultrafact_message'] = $message;
		return $body;
	}
}
