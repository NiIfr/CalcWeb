<?php
/**
 * Labels shared by the invoice, contract, and admin.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Status copy that does not need WordPress or mPDF.
 */
final class Documents {

	/**
	 * Diagonal watermark for the current order status.
	 */
	public static function watermark( string $status ): string {
		if ( 'paid' === $status ) {
			return 'تأییدشده';
		}

		if ( 'deposit' === $status ) {
			return 'بیعانه ثبت شد';
		}

		return 'پیش‌فاکتور، تا پرداخت فاقد اعتبار قطعی';
	}

	/**
	 * Persian gateway name.
	 */
	public static function gateway( string $gateway ): string {
		$labels = array(
			'zarinpal' => 'زرین‌پال',
			'snapp'    => 'اسنپ‌پی',
			'digipay'  => 'دیجی‌پی',
		);

		return $labels[ $gateway ] ?? $gateway;
	}

	/**
	 * Persian payment mode name.
	 */
	public static function mode( string $mode ): string {
		$labels = array(
			'full'    => 'پرداخت یکجا',
			'deposit' => 'رزرو / بیعانه',
			'balance' => 'تسویه مانده',
			'snapp'   => 'اقساط اسنپ‌پی',
			'digipay' => 'اقساط دیجی‌پی',
		);

		return $labels[ $mode ] ?? $mode;
	}

	/**
	 * Customer-facing status and amounts, taken from the confirmed payments.
	 *
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{status:string,pricing:array<string,mixed>}
	 */
	public static function presentState( array $order, array $payments ): array {
		$projected = Ledger::project( $order, $payments );

		return array(
			'status'  => $projected['status'],
			'pricing' => $projected['pricing'],
		);
	}

	/**
	 * Persian order status.
	 */
	public static function status( string $status ): string {
		$labels = array(
			'quote'   => 'پیش‌فاکتور',
			'pending' => 'در انتظار پرداخت',
			'deposit' => 'بیعانه',
			'paid'    => 'پرداخت‌شده',
			'failed'  => 'ناموفق',
		);

		return $labels[ $status ] ?? $status;
	}
}
