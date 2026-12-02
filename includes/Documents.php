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
	/**
	 * Customer-facing status and amounts, taken from the confirmed payment when one exists.
	 *
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array{status:string,pricing:array<string,mixed>}
	 */
	public static function presentState( array $order, array $payments ): array {
		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$verified = self::confirmed( $order, $payments );

		if ( ! $verified ) {
			return array(
				'status'  => (string) ( $order['status'] ?? '' ),
				'pricing' => $pricing,
			);
		}

		$total = (int) ( $pricing['total_toman'] ?? 0 );
		$paid  = (int) $verified['verified_toman'];
		$mode  = (string) $verified['mode'];

		$pricing['paid_toman']       = $paid;
		$pricing['remaining_toman']  = max( 0, $total - $paid );
		$pricing['transaction_id']   = (string) $verified['ref_id'];
		$pricing['gateway']          = (string) $verified['gateway'];
		$pricing['gateway_label']    = self::gateway( (string) $verified['gateway'] );
		$pricing['mode_label']       = self::mode( $mode );
		$pricing['payment_id']       = (int) $verified['id'];
		$pricing['installment_note'] = in_array( $mode, array( 'snapp', 'digipay' ), true )
			? 'مبلغ کل به درگاه اقساط ارسال شد و قسط‌بندی را خود درگاه انجام می‌دهد.'
			: (string) ( $pricing['installment_note'] ?? '' );

		$extra = 0;
		foreach ( $payments as $payment ) {
			if ( (int) $payment['order_id'] === (int) ( $order['id'] ?? 0 ) && 'verified' === (string) $payment['status'] && (int) $payment['verified_toman'] > 0 ) {
				++$extra;
			}
		}
		if ( $extra > 1 ) {
			$pricing['review'] = 'بیش از یک پرداخت تأیید شده است و نیاز به بررسی دارد.';
		}

		return array(
			'status'  => ( 'deposit' === $mode && $paid < $total ) ? 'deposit' : 'paid',
			'pricing' => $pricing,
		);
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<string,mixed>|null
	 */
	private static function confirmed( array $order, array $payments ): ?array {
		$rows = array();
		foreach ( $payments as $payment ) {
			if ( (int) ( $payment['order_id'] ?? 0 ) === (int) ( $order['id'] ?? 0 ) && 'verified' === (string) ( $payment['status'] ?? '' ) && (int) ( $payment['verified_toman'] ?? 0 ) > 0 ) {
				$rows[] = $payment;
			}
		}

		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return (int) $left['id'] <=> (int) $right['id'];
			}
		);

		return $rows[0] ?? null;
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
