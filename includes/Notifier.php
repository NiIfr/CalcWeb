<?php
/**
 * One SMS for each order event.
 *
 * @package UltraFact
 */

namespace UltraFact;

use UltraFact\Sms\Messenger;

defined( 'ABSPATH' ) || exit;

/**
 * Sending the same event again does not create another message.
 */
final class Notifier {

	/**
	 * @param array<string,mixed> $order Order.
	 * @return array{ok:bool,error:string,duplicate:bool}
	 */
	public static function once( array $order, string $event, string $body ): array {
		$phone = Access::phone( $order );
		$key   = $event;
		if ( ! Gates::claimMessage(
			array(
				'order_id'  => (int) $order['id'],
				'event_key' => $key,
				'phone'     => $phone,
				'body'      => $body,
			)
		) ) {
			$existing = Gates::message( $key );
			if ( is_array( $existing ) && 'sent' === (string) $existing['status'] ) {
				return array( 'ok' => true, 'error' => '', 'duplicate' => true );
			}
			if ( is_array( $existing ) && 'pending' === (string) $existing['status'] ) {
				return array( 'ok' => false, 'error' => 'این پیام در حال ارسال است.', 'duplicate' => true );
			}
		}

		$result = Messenger::send( $body, array( $phone ) );
		Gates::finishMessage( $key, $result['ok'] ? 'sent' : 'failed', (string) $result['error'] );

		return array(
			'ok'        => $result['ok'],
			'error'     => (string) $result['error'],
			'duplicate' => false,
		);
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function proforma( array $order ): void {
		$url = OrderLink::url( $order );
		self::once( $order, 'proforma:' . (int) $order['id'], 'پیش‌فاکتور وبلبز: ' . $url );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	public static function payment( array $order, array $payment ): void {
		if ( 'verified' !== (string) ( $payment['status'] ?? '' ) ) {
			return;
		}
		$text = 'پرداخت سفارش ' . (string) $order['public_number'] . ' ثبت شد. مبلغ ' . number_format( (int) $payment['verified_toman'] ) . ' تومان. پیگیری ' . (string) $payment['ref_id'] . '. ' . OrderLink::url( $order );
		self::once( $order, 'payment:' . (int) $payment['id'], $text );
	}

	/**
	 * Remind only orders that still have a balance and a recorded due date.
	 */
	public static function remind(): void {
		$today = ( new \DateTimeImmutable( 'now', function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d' );
		foreach ( Store::orders( 500 ) as $order ) {
			$due = (string) ( $order['pricing']['due_on'] ?? '' );
			if ( '' === $due || $due > $today ) {
				continue;
			}
			$payments = Store::paymentsForOrder( (int) $order['id'] );
			if ( Ledger::remaining( $order, $payments ) < 1000 ) {
				continue;
			}
			self::once( $order, 'reminder:' . (int) $order['id'] . ':' . $due, 'یادآوری ماندهٔ سفارش ' . (string) $order['public_number'] . ': ' . OrderLink::url( $order ) );
		}
	}
}
