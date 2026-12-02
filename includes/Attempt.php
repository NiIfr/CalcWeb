<?php
/**
 * Server-side amount for one new payment attempt.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Full, deposit, and balance amounts come from the stored order, not the browser.
 */
final class Attempt {

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{ok:bool,toman:int,code:string,message:string}
	 */
	public static function quote( string $mode, array $order, array $payments, int $now, int $fallback_days ): array {
		if ( ! Validity::canStart( $order, $now, $fallback_days ) ) {
			return self::stop( 'ultrafact_expired', 'مهلت این پیش‌فاکتور تمام شده است. از فرم سفارش یک پیش‌فاکتور تازه بگیر.' );
		}

		$pricing   = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$already   = Ledger::paid( $payments, (int) ( $order['id'] ?? 0 ) );
		$remaining = Ledger::remaining( $order, $payments );

		if ( 'balance' === $mode ) {
			if ( $remaining < 1000 ) {
				return self::stop( 'ultrafact_amount', 'مانده‌ای برای تسویه نمانده است.' );
			}
			return self::ok( $remaining );
		}

		if ( $already > 0 && in_array( $mode, array( 'full', 'deposit', 'snapp', 'digipay' ), true ) ) {
			return self::stop( 'ultrafact_balance', 'برای این سفارش فقط تسویهٔ مانده باز است.' );
		}

		$pricing['remaining_toman'] = $remaining;
		$toman                      = Pricer::chargeToman( $mode, $pricing );
		if ( $toman < 1000 ) {
			return self::stop( 'ultrafact_amount', 'مبلغ قابل پرداخت باید حداقل ۱۰۰۰ تومان باشد.' );
		}

		return self::ok( $toman );
	}

	/**
	 * @return array{ok:bool,toman:int,code:string,message:string}
	 */
	private static function ok( int $toman ): array {
		return array(
			'ok'      => true,
			'toman'   => $toman,
			'code'    => '',
			'message' => '',
		);
	}

	/**
	 * @return array{ok:bool,toman:int,code:string,message:string}
	 */
	private static function stop( string $code, string $message ): array {
		return array(
			'ok'      => false,
			'toman'   => 0,
			'code'    => $code,
			'message' => $message,
		);
	}
}
