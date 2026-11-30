<?php
/**
 * Starts a payment and records the verified return.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Documents;
use UltraFact\Pricer;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Connects an order to Zarinpal, Snapp Pay, or DigiPay.
 */
final class Checkout {

	/**
	 * Create a pending payment and return the gateway URL.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array{redirect:string}|\WP_Error
	 */
	public static function begin( array $order, string $mode ) {
		$gateway = self::gatewayFor( $mode );
		if ( '' === $gateway ) {
			return new \WP_Error( 'ultrafact_mode', 'روش پرداخت شناخته نیست.', array( 'status' => 400 ) );
		}

		$toman = Pricer::chargeToman( $mode, $order['pricing'] );
		if ( $toman < 1000 ) {
			return new \WP_Error( 'ultrafact_amount', 'مبلغ قابل پرداخت باید حداقل ۱۰۰۰ تومان باشد. نرخ دلار یا بیعانه را در تنظیمات بررسی کن.', array( 'status' => 400 ) );
		}

		$payment_id = Store::insertPayment(
			array(
				'order_id'     => $order['id'],
				'gateway'      => $gateway,
				'mode'         => $mode,
				'amount_toman' => $toman,
				'amount_rial'  => $toman * 10,
				'status'       => 'pending',
			)
		);

		$payment  = array(
			'id'           => $payment_id,
			'order_id'     => $order['id'],
			'authority'    => '',
			'amount_toman' => $toman,
			'amount_rial'  => $toman * 10,
		);
		$callback = self::callbackUrl( $gateway, (string) $order['token'] );
		$result   = self::request( $gateway, $order, $payment, $toman, $callback );

		Store::updatePayment(
			$payment_id,
			array(
				'authority' => $result['authority'],
				'status'    => $result['ok'] ? 'pending' : 'failed',
				'raw'       => $result['raw'],
			)
		);

		if ( ! $result['ok'] ) {
			Store::updateOrder( (int) $order['id'], array( 'status' => 'failed', 'payment_mode' => $mode ) );
			return new \WP_Error( 'ultrafact_gateway', $result['message'], array( 'status' => 502 ) );
		}

		Store::updateOrder(
			(int) $order['id'],
			array(
				'status'       => 'pending',
				'payment_mode' => $mode,
			)
		);

		return array( 'redirect' => $result['redirect'] );
	}

	/**
	 * Browser or server return from a gateway.
	 */
	public static function returned( string $gateway, string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'سفارش پیدا نشد.', 'ultrafact' ), 404 );
		}

		$payment = Store::latestPayment( (int) $order['id'] );
		if ( ! $payment || $payment['gateway'] !== $gateway ) {
			self::redirect( $token );
		}

		if ( 'verified' === $payment['status'] ) {
			self::redirect( $token );
		}

		$lock = 'ultrafact_lock_' . (int) $payment['id'];
		if ( get_transient( $lock ) ) {
			self::redirect( $token );
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );

		if ( 'zarinpal' === $gateway ) {
			self::finishZarinpal( $order, $payment );
		} elseif ( 'snapp' === $gateway ) {
			self::finishSnapp( $order, $payment );
		} else {
			self::finishDigipay( $order, $payment );
		}

		self::redirect( $token );
	}

	/**
	 * Public return URL. Snapp Pay must already whitelist this site.
	 */
	public static function callbackUrl( string $gateway, string $token ): string {
		return add_query_arg(
			array(
				'ultrafact_pay' => $gateway,
				'token'         => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	private static function request( string $gateway, array $order, array $payment, int $toman, string $callback ): array {
		if ( 'zarinpal' === $gateway ) {
			return Zarinpal::request(
				$toman,
				$callback,
				'سفارش ' . $order['public_number'],
				array(
					'mobile'   => (string) ( $order['customer']['phone'] ?? '' ),
					'order_id' => (string) $order['public_number'],
				)
			);
		}

		if ( 'snapp' === $gateway ) {
			return SnappPay::request( $order, $payment, $toman * 10, $callback );
		}

		return DigiPay::request( $order, $payment, $toman * 10, $callback );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	private static function finishZarinpal( array $order, array $payment ): void {
		$authority = isset( $_GET['Authority'] ) ? sanitize_text_field( wp_unslash( $_GET['Authority'] ) ) : '';
		$status    = isset( $_GET['Status'] ) ? sanitize_text_field( wp_unslash( $_GET['Status'] ) ) : '';

		if ( 'OK' !== $status || $authority !== (string) $payment['authority'] ) {
			self::fail( $order, $payment, array( 'status' => $status ), 'پرداخت زرین‌پال انجام نشد.' );
			return;
		}

		$result = Zarinpal::verify( (int) $payment['amount_toman'], $authority );
		if ( ! $result['ok'] ) {
			self::fail( $order, $payment, $result['raw'], $result['message'] );
			return;
		}

		self::succeed( $order, $payment, (int) $payment['amount_toman'], $result['ref'], $result['raw'] );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	private static function finishSnapp( array $order, array $payment ): void {
		$state = isset( $_REQUEST['state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['state'] ) ) : '';
		if ( 'OK' !== $state ) {
			self::fail( $order, $payment, array( 'state' => $state ), 'پرداخت اسنپ‌پی انجام نشد.' );
			return;
		}

		$result = SnappPay::verify( (string) $payment['authority'] );
		if ( ! $result['ok'] ) {
			self::fail( $order, $payment, $result['raw'], $result['message'] );
			return;
		}

		self::succeed( $order, $payment, (int) $payment['amount_toman'], $result['ref'], $result['raw'] );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	private static function finishDigipay( array $order, array $payment ): void {
		$payload = self::body();
		$result  = DigiPay::verify( $payload, $payment );
		if ( ! $result['ok'] ) {
			self::fail( $order, $payment, $result['raw'], $result['message'] );
			return;
		}

		self::succeed( $order, $payment, (int) $result['toman'], $result['ref'], $result['raw'] );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 * @param array<string,mixed> $raw Gateway payload.
	 */
	private static function succeed( array $order, array $payment, int $verified, string $ref, array $raw ): void {
		$pricing = $order['pricing'];
		$total   = (int) ( $pricing['total_toman'] ?? 0 );
		$pricing['paid_toman']       = $verified;
		$pricing['remaining_toman']  = max( 0, $total - $verified );
		$pricing['transaction_id']   = $ref;
		$pricing['gateway']          = (string) $payment['gateway'];
		$pricing['gateway_label']    = Documents::gateway( (string) $payment['gateway'] );
		$pricing['mode_label']       = Documents::mode( (string) $payment['mode'] );
		$pricing['paid_at']          = current_time( 'mysql' );
		$pricing['installment_note'] = in_array( $payment['mode'], array( 'snapp', 'digipay' ), true )
			? 'مبلغ کل به درگاه اقساط ارسال شد و قسط‌بندی را خود درگاه انجام می‌دهد.'
			: '';

		$status = ( 'deposit' === $payment['mode'] && $verified < $total ) ? 'deposit' : 'paid';
		if ( 'paid' === $status ) {
			$pricing['remaining_toman'] = max( 0, $total - $verified );
		}

		Store::updatePayment(
			(int) $payment['id'],
			array(
				'status'         => 'verified',
				'verified_toman' => $verified,
				'ref_id'         => $ref,
				'raw'            => $raw,
			)
		);
		Store::updateOrder(
			(int) $order['id'],
			array(
				'status'       => $status,
				'payment_mode' => (string) $payment['mode'],
				'pricing'      => $pricing,
			)
		);
		delete_transient( 'ultrafact_lock_' . (int) $payment['id'] );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 * @param array<string,mixed> $raw Gateway payload.
	 */
	private static function fail( array $order, array $payment, array $raw, string $message ): void {
		$raw['ultrafact_message'] = $message;
		Store::updatePayment(
			(int) $payment['id'],
			array(
				'status' => 'failed',
				'raw'    => $raw,
			)
		);

		if ( ! in_array( $order['status'], array( 'paid', 'deposit' ), true ) ) {
			$pricing = $order['pricing'];
			$pricing['failure'] = $message;
			Store::updateOrder(
				(int) $order['id'],
				array(
					'status'  => 'failed',
					'pricing' => $pricing,
				)
			);
		}
		delete_transient( 'ultrafact_lock_' . (int) $payment['id'] );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function body(): array {
		$raw = file_get_contents( 'php://input' );
		$json = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( is_array( $json ) ) {
			return $json;
		}

		$post = wp_unslash( $_POST );
		return is_array( $post ) ? $post : array();
	}

	private static function redirect( string $token ): void {
		wp_safe_redirect( add_query_arg( 'ultrafact_result', rawurlencode( $token ), home_url( '/' ) ) );
		exit;
	}

	private static function gatewayFor( string $mode ): string {
		if ( in_array( $mode, array( 'full', 'deposit' ), true ) ) {
			return 'zarinpal';
		}
		if ( in_array( $mode, array( 'snapp', 'digipay' ), true ) ) {
			return $mode;
		}
		return '';
	}
}
