<?php
/**
 * Starts a payment and records the verified return.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Connects an order to Zarinpal, Snapp Pay, or DigiPay.
 */
final class Checkout {

	/**
	 * Create a pending payment and return the gateway URL.
	 * The charged amount comes from the stored order price.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array{redirect:string}|\WP_Error
	 */
	public static function begin( array $order, string $mode ) {
		$gateway = self::gatewayFor( $mode );
		if ( '' === $gateway ) {
			return new \WP_Error( 'ultrafact_mode', 'روش پرداخت شناخته نیست.', array( 'status' => 400 ) );
		}

		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$payments = Store::paymentsForOrder( (int) $order['id'] );
		$quoted   = \UltraFact\Attempt::quote( $mode, $order, $payments, time(), (int) \UltraFact\Options::all()['validity_days'] );
		if ( ! $quoted['ok'] ) {
			$data = array( 'status' => 409 );
			if ( 'ultrafact_expired' === $quoted['code'] ) {
				$data['form']      = \UltraFact\OrderLink::form();
				$quoted['message'] .= ' ' . $data['form'];
			}
			return new \WP_Error( $quoted['code'], $quoted['message'], $data );
		}
		$pricing['remaining_toman'] = \UltraFact\Ledger::remaining( $order, $payments );
		$amounts = GatewayAmount::fromOrder( $gateway, $mode, $pricing );
		if ( $amounts['toman'] !== $quoted['toman'] ) {
			return new \WP_Error( 'ultrafact_amount', 'مبلغ این تلاش با ماندهٔ سفارش یکی نیست.', array( 'status' => 409 ) );
		}

		$payment_id = Store::insertPayment(
			array(
				'order_id'     => $order['id'],
				'gateway'      => $gateway,
				'mode'         => $mode,
				'amount_toman' => $amounts['toman'],
				'amount_rial'  => $amounts['rial'],
				'status'       => 'pending',
			)
		);

		$payment  = array(
			'id'           => $payment_id,
			'order_id'     => $order['id'],
			'authority'    => '',
			'amount_toman' => $amounts['toman'],
			'amount_rial'  => $amounts['rial'],
		);
		$callback = self::callbackUrl( $gateway, (string) $order['token'], $payment_id );
		$result   = self::request( $gateway, $order, $payment, $amounts['charge'], $callback );

		Store::updatePayment(
			$payment_id,
			array(
				'authority' => $result['authority'],
				'status'    => $result['ok'] ? 'pending' : 'failed',
				'raw'       => $result['raw'],
			)
		);

		if ( ! $result['ok'] ) {
			if ( ! in_array( (string) $order['status'], array( 'paid', 'deposit' ), true ) ) {
				Store::updateOrder( (int) $order['id'], array( 'status' => 'failed', 'payment_mode' => $mode ) );
			}
			return new \WP_Error( 'ultrafact_gateway', $result['message'], array( 'status' => 502 ) );
		}

		if ( ! in_array( (string) $order['status'], array( 'paid', 'deposit' ), true ) ) {
			Store::updateOrder(
				(int) $order['id'],
				array(
					'status'       => 'pending',
					'payment_mode' => $mode,
				)
			);
		}

		return array( 'redirect' => $result['redirect'] );
	}

	/**
	 * Browser or server return from a gateway.
	 * The result is applied to the matching attempt, and a repeated return does not undo a confirmation.
	 */
	public static function returned( string $gateway, string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'سفارش پیدا نشد.', 'ultrafact' ), 404 );
		}

		$callback = self::callbackFromRequest( $gateway );
		$payments = Store::paymentsForOrder( (int) $order['id'] );
		$match    = ReturnMatcher::match( $order, $payments, $callback );

		if ( ! $match['confident'] || ! is_array( $match['payment'] ) ) {
			self::commit( $order, $payments, Settlement::apply( $order, $payments, $callback, self::ambiguous( 'بازگشت درگاه به تراکنش مشخصی وصل نشد.' ) ) );
			self::redirect( $token );
		}

		$payment = $match['payment'];
		if ( 'verified' === (string) $payment['status'] ) {
			self::commit( $order, $payments, Settlement::apply( $order, $payments, $callback, null ) );
			self::redirect( $token );
		}

		if ( ! Store::claimPayment( (int) $payment['id'] ) ) {
			$payment  = Store::findPayment( (int) $payment['id'] ) ?? $payment;
			$payments = Store::paymentsForOrder( (int) $order['id'] );
			$order    = Store::orderByToken( $token ) ?? $order;
			if ( 'verified' === (string) $payment['status'] ) {
				self::commit( $order, $payments, Settlement::apply( $order, $payments, $callback, null ) );
			}
			self::redirect( $token );
		}

		$order    = Store::orderByToken( $token ) ?? $order;
		$payments = Store::paymentsForOrder( (int) $order['id'] );
		$payment  = Store::findPayment( (int) $payment['id'] ) ?? $payment;
		$stored   = Recovery::fromPayment( $payment );
		$verdict  = is_array( $stored ) ? $stored : self::verdict( $gateway, $payment, $callback, (string) $match['reason'] );
		$state    = Settlement::apply( $order, $payments, $callback, $verdict );
		if ( ! self::commit( $order, $payments, $state ) && 'success' === (string) ( $verdict['outcome'] ?? '' ) ) {
			Store::markReconcile( (int) $payment['id'], Recovery::remember( $verdict ) );
		}
		self::redirect( $token );
	}

	/**
	 * Public return URL. The attempt id lets a later return find this payment.
	 */
	public static function callbackUrl( string $gateway, string $token, int $payment_id = 0 ): string {
		$args = array(
			'ultrafact_pay' => $gateway,
			'token'         => $token,
		);
		if ( $payment_id > 0 ) {
			$args['ultrafact_attempt'] = $payment_id;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	private static function request( string $gateway, array $order, array $payment, int $charge, string $callback ): array {
		if ( 'zarinpal' === $gateway ) {
			return Zarinpal::request(
				$charge,
				$callback,
				'سفارش ' . $order['public_number'],
				array(
					'mobile'   => (string) ( $order['customer']['phone'] ?? '' ),
					'order_id' => (string) $order['public_number'],
				)
			);
		}

		if ( 'snapp' === $gateway ) {
			return SnappPay::request( $order, $payment, $charge, $callback );
		}

		return DigiPay::request( $order, $payment, $charge, $callback );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function callbackFromRequest( string $gateway ): array {
		$attempt = isset( $_GET['ultrafact_attempt'] ) ? (int) $_GET['ultrafact_attempt'] : 0;

		if ( 'zarinpal' === $gateway ) {
			return array(
				'gateway'          => 'zarinpal',
				'attempt_id'       => $attempt,
				'authority'        => isset( $_GET['Authority'] ) ? sanitize_text_field( wp_unslash( $_GET['Authority'] ) ) : '',
				'status'           => isset( $_GET['Status'] ) ? sanitize_text_field( wp_unslash( $_GET['Status'] ) ) : '',
				'transaction_id'   => '',
				'provider_id'      => '',
				'reported_amount'  => null,
				'payload'          => array(),
			);
		}

		if ( 'snapp' === $gateway ) {
			$amount = isset( $_REQUEST['amount'] ) ? (int) $_REQUEST['amount'] : null;
			return array(
				'gateway'         => 'snapp',
				'attempt_id'      => $attempt,
				'authority'       => isset( $_REQUEST['paymentToken'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['paymentToken'] ) ) : '',
				'status'          => isset( $_REQUEST['state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['state'] ) ) : '',
				'transaction_id'  => isset( $_REQUEST['transactionId'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['transactionId'] ) ) : '',
				'provider_id'     => '',
				'reported_amount' => $amount,
				'payload'         => array(),
			);
		}

		$payload = self::body();
		foreach ( array( 'providerId', 'trackingCode', 'result', 'type', 'amount', 'rrn' ) as $key ) {
			if ( ! isset( $payload[ $key ] ) && isset( $_REQUEST[ $key ] ) ) {
				$payload[ $key ] = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
			}
		}

		return array(
			'gateway'         => 'digipay',
			'attempt_id'      => $attempt,
			'authority'       => '',
			'status'          => strtoupper( (string) ( $payload['result'] ?? '' ) ),
			'transaction_id'  => '',
			'provider_id'     => (string) ( $payload['providerId'] ?? '' ),
			'reported_amount' => isset( $payload['amount'] ) ? (int) $payload['amount'] : null,
			'payload'         => $payload,
		);
	}

	/**
	 * @param array<string,mixed> $payment Payment.
	 * @param array<string,mixed> $callback Callback.
	 * @return array<string,mixed>
	 */
	private static function verdict( string $gateway, array $payment, array $callback, string $reason ): array {
		if ( ! ReturnMatcher::referenceOk( $payment, $callback, $reason ) ) {
			return self::ambiguous( 'شناسه مرجع با این تراکنش یکی نیست.' );
		}

		if ( 'zarinpal' === $gateway ) {
			if ( 'OK' !== (string) $callback['status'] ) {
				return self::failure( 'پرداخت زرین‌پال انجام نشد.', array( 'status' => $callback['status'] ) );
			}
			$result   = Zarinpal::verify( (int) $payment['amount_toman'], (string) $payment['authority'] );
			$reported = isset( $result['raw']['data']['amount'] ) ? (int) $result['raw']['data']['amount'] : null;
			if ( ! $result['ok'] ) {
				return self::failure( $result['message'], $result['raw'] );
			}
			return self::success( $result['ref'], (int) $payment['amount_toman'], $reported, $result['raw'] );
		}

		if ( 'snapp' === $gateway ) {
			if ( 'OK' !== (string) $callback['status'] ) {
				return self::failure( 'پرداخت اسنپ‌پی انجام نشد.', array( 'state' => $callback['status'] ) );
			}
			$reported = $callback['reported_amount'];
			$reported = null === $reported ? null : (int) $reported;
			if ( ! GatewayAmount::reportedMatches( 'snapp', $payment, $reported ) ) {
				return self::ambiguous( 'مبلغ برگشتی اسنپ‌پی با مبلغ این تراکنش یکی نیست.', array( 'amount' => $reported ) );
			}
			$result = SnappPay::verify( (string) $payment['authority'] );
			if ( ! $result['ok'] ) {
				return self::failure( $result['message'], $result['raw'] );
			}
			return self::success( $result['ref'], (int) $payment['amount_toman'], $reported, $result['raw'] );
		}

		$result = DigiPay::verify( is_array( $callback['payload'] ?? null ) ? $callback['payload'] : array(), $payment );
		if ( ! $result['ok'] ) {
			if ( str_contains( $result['message'], 'مبلغ' ) ) {
				return self::ambiguous( $result['message'], $result['raw'] );
			}
			return self::failure( $result['message'], $result['raw'] );
		}

		$reported = isset( $callback['reported_amount'] ) ? (int) $callback['reported_amount'] : null;
		return self::success( $result['ref'], (int) $result['toman'], $reported, $result['raw'] );
	}

	/**
	 * @param array<string,mixed>                     $before_order Order before the decision.
	 * @param array<int,array<string,mixed>>          $before_payments Payments before the decision.
	 * @param array{action:string,order:array<string,mixed>,payments:array<int,array<string,mixed>>} $state Decision.
	 */
	private static function commit( array $before_order, array $before_payments, array $state ): bool {
		$patches = array();
		foreach ( $state['payments'] as $payment ) {
			$previous = null;
			foreach ( $before_payments as $row ) {
				if ( (int) $row['id'] === (int) $payment['id'] ) {
					$previous = $row;
					break;
				}
			}
			if ( ! is_array( $previous ) || self::paymentChanged( $previous, $payment ) ) {
				$patches[ (int) $payment['id'] ] = array(
					'status'         => (string) $payment['status'],
					'verified_toman' => (int) $payment['verified_toman'],
					'ref_id'         => (string) $payment['ref_id'],
					'raw'            => is_array( $payment['raw'] ?? null ) ? $payment['raw'] : array(),
				);
			}
		}

		$order_patch = null;
		$before_pricing = is_array( $before_order['pricing'] ?? null ) ? $before_order['pricing'] : array();
		$next_pricing   = is_array( $state['order']['pricing'] ?? null ) ? $state['order']['pricing'] : array();
		if ( (string) $before_order['status'] !== (string) $state['order']['status']
			|| (string) ( $before_order['payment_mode'] ?? '' ) !== (string) ( $state['order']['payment_mode'] ?? '' )
			|| $before_pricing != $next_pricing ) {
			if ( in_array( (string) $state['order']['status'], array( 'paid', 'deposit' ), true ) && empty( $next_pricing['paid_at'] ) ) {
				$next_pricing['paid_at'] = current_time( 'mysql' );
			}
			$due_days = (int) \UltraFact\Options::all()['balance_due_days'];
			if ( $due_days > 0 && (int) ( $next_pricing['remaining_toman'] ?? 0 ) >= 1000 && empty( $next_pricing['due_on'] ) ) {
				$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
				$next_pricing['due_on'] = ( new \DateTimeImmutable( 'now', $zone ) )->modify( '+' . $due_days . ' days' )->format( 'Y-m-d' );
			}
			$order_patch = array(
				'status'       => (string) $state['order']['status'],
				'payment_mode' => (string) ( $state['order']['payment_mode'] ?? $before_order['payment_mode'] ?? '' ),
				'pricing'      => $next_pricing,
			);
		}

		if ( array() === $patches && null === $order_patch ) {
			return true;
		}

		$saved = Store::commitSettlement( $patches, (int) $before_order['id'], $order_patch );
		if ( $saved ) {
			foreach ( $state['payments'] as $payment ) {
				$previous = null;
				foreach ( $before_payments as $row ) {
					if ( (int) $row['id'] === (int) $payment['id'] ) {
						$previous = $row;
						break;
					}
				}
				if ( 'verified' === (string) $payment['status'] && ( ! is_array( $previous ) || 'verified' !== (string) $previous['status'] ) ) {
					\UltraFact\Notifier::payment( $state['order'], $payment );
					\UltraFact\Outbox::sync( $state['order'] );
				}
			}
		}
		return $saved;
	}

	/**
	 * @param array<string,mixed> $before Previous payment.
	 * @param array<string,mixed> $after Next payment.
	 */
	private static function paymentChanged( array $before, array $after ): bool {
		return (string) $before['status'] !== (string) $after['status']
			|| (int) $before['verified_toman'] !== (int) $after['verified_toman']
			|| (string) $before['ref_id'] !== (string) $after['ref_id']
			|| $before['raw'] != $after['raw'];
	}

	/**
	 * @param array<string,mixed> $raw Raw payload.
	 * @return array<string,mixed>
	 */
	private static function success( string $ref, int $toman, ?int $reported, array $raw ): array {
		return array(
			'outcome'         => 'success',
			'ref'             => $ref,
			'verified_toman'  => $toman,
			'reported_amount' => $reported,
			'message'         => '',
			'raw'             => $raw,
		);
	}

	/**
	 * @param array<string,mixed> $raw Raw payload.
	 * @return array<string,mixed>
	 */
	private static function failure( string $message, array $raw ): array {
		return array(
			'outcome'         => 'failure',
			'ref'             => '',
			'verified_toman'  => 0,
			'reported_amount' => null,
			'message'         => $message,
			'raw'             => $raw,
		);
	}

	/**
	 * @param array<string,mixed> $raw Raw payload.
	 * @return array<string,mixed>
	 */
	private static function ambiguous( string $message, array $raw = array() ): array {
		return array(
			'outcome'         => 'ambiguous',
			'ref'             => '',
			'verified_toman'  => 0,
			'reported_amount' => null,
			'message'         => $message,
			'raw'             => $raw,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function body(): array {
		$raw  = file_get_contents( 'php://input' );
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
		if ( in_array( $mode, array( 'full', 'deposit', 'balance' ), true ) ) {
			return 'zarinpal';
		}
		if ( in_array( $mode, array( 'snapp', 'digipay' ), true ) ) {
			return $mode;
		}
		return '';
	}
}
