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
			'snapp'   => 'اقساط اسنپ‌پی',
			'digipay' => 'اقساط دیجی‌پی',
		);

		return $labels[ $mode ] ?? $mode;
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
