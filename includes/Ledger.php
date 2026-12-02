<?php
/**
 * Agreed amount, verified payments, and the remaining balance.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * The balance is the agreed toman minus verified payments whose amount matched that attempt.
 */
final class Ledger {

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<int,array<string,mixed>>
	 */
	public static function effective( array $payments, int $order_id ): array {
		$rows = array();
		foreach ( $payments as $payment ) {
			if ( (int) ( $payment['order_id'] ?? 0 ) !== $order_id || 'verified' !== (string) ( $payment['status'] ?? '' ) ) {
				continue;
			}
			$verified = (int) ( $payment['verified_toman'] ?? 0 );
			$expected = (int) ( $payment['amount_toman'] ?? 0 );
			if ( $verified < 1 || $verified !== $expected ) {
				continue;
			}
			$rows[] = $payment;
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
	 */
	public static function agreed( array $order ): int {
		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		return max( 0, (int) ( $pricing['total_toman'] ?? 0 ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $payments Payments.
	 */
	public static function paid( array $payments, int $order_id ): int {
		$sum = 0;
		foreach ( self::effective( $payments, $order_id ) as $payment ) {
			$sum += (int) $payment['verified_toman'];
		}
		return $sum;
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 */
	public static function remaining( array $order, array $payments ): int {
		return max( 0, self::agreed( $order ) - self::paid( $payments, (int) ( $order['id'] ?? 0 ) ) );
	}

	/**
	 * Customer-facing status and amounts from the verified attempts.
	 *
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{status:string,pricing:array<string,mixed>,paid:int,remaining:int}
	 */
	public static function project( array $order, array $payments ): array {
		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$rows    = self::effective( $payments, (int) ( $order['id'] ?? 0 ) );
		if ( ! $rows ) {
			return array(
				'status'    => (string) ( $order['status'] ?? '' ),
				'pricing'   => $pricing,
				'paid'      => 0,
				'remaining' => self::agreed( $order ),
			);
		}

		$agreed    = self::agreed( $order );
		$paid      = self::paid( $payments, (int) $order['id'] );
		$remaining = max( 0, $agreed - $paid );
		$latest    = $rows[ count( $rows ) - 1 ];
		$mode      = (string) ( $latest['mode'] ?? '' );

		$pricing['paid_toman']       = $paid;
		$pricing['remaining_toman']  = $remaining;
		$pricing['transaction_id']   = (string) ( $latest['ref_id'] ?? '' );
		$pricing['gateway']          = (string) ( $latest['gateway'] ?? '' );
		$pricing['gateway_label']    = Documents::gateway( (string) ( $latest['gateway'] ?? '' ) );
		$pricing['mode_label']       = Documents::mode( $mode );
		$pricing['payment_id']       = (int) $latest['id'];
		$pricing['installment_note'] = in_array( $mode, array( 'snapp', 'digipay' ), true )
			? 'مبلغ کل به درگاه اقساط ارسال شد و قسط‌بندی را خود درگاه انجام می‌دهد. زمان‌بندی قسط‌ها در همان سرویس انجام می‌شود.'
			: (string) ( $pricing['installment_note'] ?? '' );

		if ( $paid > $agreed ) {
			$pricing['review'] = 'پرداخت بیشتر از مبلغ توافق‌شده است و برای بررسی ثبت شد.';
		}

		return array(
			'status'    => 0 === $remaining ? 'paid' : 'deposit',
			'pricing'   => $pricing,
			'paid'      => $paid,
			'remaining' => $remaining,
		);
	}
}
