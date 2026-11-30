<?php
/**
 * Snapp Pay installment gateway.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Http;
use UltraFact\Options;
use UltraFact\Phone;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the full order amount. Snapp Pay splits it into installments.
 */
final class SnappPay {

	/**
	 * Whether this amount can be offered as installments.
	 *
	 * @return array{ok:bool,eligible:bool,message:string}
	 */
	public static function eligible( int $rial ): array {
		if ( ! Options::gatewayReady( 'snapp' ) ) {
			return array( 'ok' => false, 'eligible' => false, 'message' => '' );
		}

		$token = self::token();
		if ( ! $token['ok'] ) {
			return array( 'ok' => false, 'eligible' => false, 'message' => $token['message'] );
		}

		$response = Http::request(
			'GET',
			self::url( '/api/online/offer/v1/eligible?amount=' . $rial ),
			self::headers( $token['token'] )
		);

		$eligible = ! empty( $response['json']['response']['eligible'] );
		$message  = (string) ( $response['json']['response']['description'] ?? '' );

		return array(
			'ok'       => $response['ok'],
			'eligible' => $response['ok'] && $eligible,
			'message'  => $message,
		);
	}

	/**
	 * Create a payment token for the full rial amount.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	public static function request( array $order, array $payment, int $rial, string $callback ): array {
		$token = self::token();
		if ( ! $token['ok'] ) {
			return self::fail( $token['message'] );
		}

		$phone = Phone::international( (string) ( $order['customer']['phone'] ?? '' ) );
		$body  = array(
			'amount'               => $rial,
			'paymentMethodTypeDto' => 'INSTALLMENT',
			'returnURL'            => $callback,
			'transactionId'        => self::transactionId( (int) $payment['id'] ),
			'mobile'               => $phone,
			'discountAmount'       => 0,
			'cartList'             => array(
				array(
					'cartId'             => (int) $order['id'],
					'totalAmount'        => $rial,
					'taxAmount'          => 0,
					'shippingAmount'     => 0,
					'isShipmentIncluded' => false,
					'isTaxIncluded'      => false,
					'cartItems'          => array(
						array(
							'id'             => 1,
							'name'           => 'سفارش طراحی سایت ' . (string) $order['public_number'],
							'count'          => 1,
							'amount'         => $rial,
							'category'       => 'خدمات',
							'commissionType' => (string) Options::all()['snapp_commission'],
						),
					),
				),
			),
		);

		$response = Http::json( 'POST', self::url( '/api/online/payment/v1/token' ), $body, self::headers( $token['token'] ) );
		$page     = (string) ( $response['json']['response']['paymentPageUrl'] ?? '' );
		$pay      = (string) ( $response['json']['response']['paymentToken'] ?? '' );

		if ( $response['ok'] && '' !== $page && '' !== $pay ) {
			return array(
				'ok'        => true,
				'redirect'  => $page,
				'authority' => $pay,
				'message'   => '',
				'raw'       => $response['json'] ?? array(),
			);
		}

		return self::fail( '' !== $response['error'] ? $response['error'] : 'اسنپ‌پی توکن پرداخت نداد.', $response['json'] ?? array() );
	}

	/**
	 * Verify and then settle. Settle is what finalizes the Snapp Pay order.
	 *
	 * @return array{ok:bool,ref:string,message:string,raw:array<string,mixed>}
	 */
	public static function verify( string $payment_token ): array {
		$token = self::token();
		if ( ! $token['ok'] ) {
			return array( 'ok' => false, 'ref' => '', 'message' => $token['message'], 'raw' => array() );
		}

		$headers  = self::headers( $token['token'] );
		$verified = Http::json( 'POST', self::url( '/api/online/payment/v1/verify' ), array( 'paymentToken' => $payment_token ), $headers );

		if ( ! $verified['ok'] || empty( $verified['json']['successful'] ) ) {
			return array(
				'ok'      => false,
				'ref'     => '',
				'message' => '' !== $verified['error'] ? $verified['error'] : 'تأیید اسنپ‌پی ناموفق بود.',
				'raw'     => $verified['json'] ?? array(),
			);
		}

		$settled = Http::json( 'POST', self::url( '/api/online/payment/v1/settle' ), array( 'paymentToken' => $payment_token ), $headers );
		if ( ! $settled['ok'] || empty( $settled['json']['successful'] ) ) {
			return array(
				'ok'      => false,
				'ref'     => '',
				'message' => '' !== $settled['error'] ? $settled['error'] : 'تسویه اسنپ‌پی ناموفق بود.',
				'raw'     => array( 'verify' => $verified['json'], 'settle' => $settled['json'] ),
			);
		}

		$ref = (string) ( $verified['json']['response']['transactionId'] ?? $payment_token );

		return array(
			'ok'      => true,
			'ref'     => $ref,
			'message' => '',
			'raw'     => array( 'verify' => $verified['json'], 'settle' => $settled['json'] ),
		);
	}

	/**
	 * @return array{ok:bool,message:string}
	 */
	public static function probe(): array {
		$token = self::token();
		return array(
			'ok'      => $token['ok'],
			'message' => $token['ok'] ? 'توکن اسنپ‌پی گرفته شد.' : $token['message'],
		);
	}

	/**
	 * @return array{ok:bool,token:string,message:string}
	 */
	private static function token(): array {
		$settings = Options::all();
		$cache    = 'ultrafact_snapp_token_' . md5( (string) $settings['snapp_client_id'] . (string) $settings['snapp_username'] );
		$stored   = get_transient( $cache );
		if ( is_string( $stored ) && '' !== $stored ) {
			return array( 'ok' => true, 'token' => $stored, 'message' => '' );
		}

		$response = Http::request(
			'POST',
			self::url( '/api/online/v1/oauth/token' ),
			array(
				'Authorization' => 'Basic ' . base64_encode( $settings['snapp_client_id'] . ':' . $settings['snapp_client_secret'] ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
				'User-Agent'    => 'SnappPay, ' . $settings['snapp_client_id'],
			),
			array(
				'grant_type' => 'password',
				'scope'      => 'online-merchant',
				'username'   => $settings['snapp_username'],
				'password'   => $settings['snapp_password'],
			)
		);

		$access = (string) ( $response['json']['access_token'] ?? '' );
		if ( ! $response['ok'] || '' === $access ) {
			return array(
				'ok'      => false,
				'token'   => '',
				'message' => '' !== $response['error'] ? $response['error'] : 'توکن اسنپ‌پی گرفته نشد. IP سرور باید در اسنپ‌پی مجاز باشد.',
			);
		}

		$ttl = max( 60, (int) ( $response['json']['expires_in'] ?? 3600 ) - 30 );
		set_transient( $cache, $access, $ttl );

		return array( 'ok' => true, 'token' => $access, 'message' => '' );
	}

	/**
	 * Snapp Pay wants a 5 to 10 character transaction id, with a letter when needed.
	 */
	private static function transactionId( int $payment_id ): string {
		return 'u' . str_pad( (string) $payment_id, 8, '0', STR_PAD_LEFT );
	}

	/**
	 * @param array<string,mixed> $raw Raw body.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	private static function fail( string $message, array $raw = array() ): array {
		return array(
			'ok'        => false,
			'redirect'  => '',
			'authority' => '',
			'message'   => $message,
			'raw'       => $raw,
		);
	}

	/**
	 * @return array<string,string>
	 */
	private static function headers( string $token ): array {
		return array(
			'Authorization' => 'Bearer ' . $token,
			'User-Agent'    => 'SnappPay, ' . Options::all()['snapp_client_id'],
		);
	}

	private static function url( string $path ): string {
		return rtrim( (string) Options::all()['snapp_base'], '/' ) . '/' . ltrim( $path, '/' );
	}
}
