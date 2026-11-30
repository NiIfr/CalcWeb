<?php
/**
 * DigiPay UPG gateway.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Http;
use UltraFact\Options;
use UltraFact\Phone;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the full order amount to DigiPay. DigiPay handles the installments.
 */
final class DigiPay {

	/**
	 * Open a type 11 ticket for a service basket.
	 *
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	public static function request( array $order, array $payment, int $rial, string $callback ): array {
		$token = self::token();
		if ( ! $token['ok'] ) {
			return self::fail( $token['message'] );
		}

		$provider = 'uf' . (int) $order['id'] . 'p' . (int) $payment['id'];
		$body     = array(
			'amount'           => $rial,
			'cellNumber'       => Phone::local( (string) ( $order['customer']['phone'] ?? '' ) ),
			'providerId'       => $provider,
			'callbackUrl'      => $callback,
			'basketDetailsDto' => array(
				'basketId' => substr( $provider, 0, 30 ),
				'items'    => array(
					array(
						'productCode' => 'web-design',
						'brand'       => 'weblabs',
						'productType' => 3,
						'count'       => 1,
					),
				),
			),
		);

		$response = Http::json( 'POST', self::url( '/tickets/business?type=11' ), $body, self::headers( $token['token'] ) );
		$status   = (int) ( $response['json']['result']['status'] ?? -1 );
		$redirect = (string) ( $response['json']['redirectUrl'] ?? '' );

		if ( $response['ok'] && 0 === $status && '' !== $redirect ) {
			return array(
				'ok'        => true,
				'redirect'  => $redirect,
				'authority' => $provider,
				'message'   => '',
				'raw'       => $response['json'] ?? array(),
			);
		}

		return self::fail( self::message( $response, 'دیجی‌پی تیکت خرید نداد.' ), $response['json'] ?? array() );
	}

	/**
	 * Verify a callback and deliver credit or BNPL purchases.
	 *
	 * @param array<string,mixed> $callback Callback body.
	 * @param array<string,mixed> $payment Stored payment.
	 * @return array{ok:bool,ref:string,toman:int,message:string,raw:array<string,mixed>}
	 */
	public static function verify( array $callback, array $payment ): array {
		$result   = strtoupper( (string) ( $callback['result'] ?? '' ) );
		$provider = (string) ( $callback['providerId'] ?? '' );
		$tracking = (string) ( $callback['trackingCode'] ?? '' );
		$type     = (int) ( $callback['type'] ?? 0 );
		$amount   = (int) ( $callback['amount'] ?? 0 );

		if ( 'SUCCESS' !== $result || '' === $tracking || $provider !== (string) $payment['authority'] ) {
			return array(
				'ok'      => false,
				'ref'     => '',
				'toman'   => 0,
				'message' => 'بازگشت دیجی‌پی پرداخت را تأیید نکرد.',
				'raw'     => $callback,
			);
		}

		if ( $amount !== (int) $payment['amount_rial'] ) {
			return array(
				'ok'      => false,
				'ref'     => '',
				'toman'   => 0,
				'message' => 'مبلغ برگشتی دیجی‌پی با مبلغ سفارش یکی نیست.',
				'raw'     => $callback,
			);
		}

		$token = self::token();
		if ( ! $token['ok'] ) {
			return array( 'ok' => false, 'ref' => '', 'toman' => 0, 'message' => $token['message'], 'raw' => $callback );
		}

		$types    = $type > 0 ? array( $type ) : array( 13, 5 );
		$verified = array( 'ok' => false, 'json' => null, 'error' => '' );
		$used     = $type;

		foreach ( $types as $try ) {
			$verified = Http::json(
				'POST',
				self::url( '/purchases/verify?type=' . $try ),
				array(
					'trackingCode' => $tracking,
					'providerId'   => $provider,
				),
				self::headers( $token['token'] )
			);
			$payload         = is_array( $verified['json'] ) ? $verified['json'] : array();
			$verified_amount = (int) ( $payload['amount'] ?? 0 );
			$verified_status = (int) ( $payload['result']['status'] ?? -1 );
			$used            = $try;

			if ( $verified['ok'] && 0 === $verified_status && $verified_amount === (int) $payment['amount_rial'] ) {
				break;
			}
		}

		$payload         = is_array( $verified['json'] ) ? $verified['json'] : array();
		$verified_amount = (int) ( $payload['amount'] ?? 0 );
		$verified_status = (int) ( $payload['result']['status'] ?? -1 );

		if ( ! $verified['ok'] || 0 !== $verified_status || $verified_amount !== (int) $payment['amount_rial'] ) {
			return array(
				'ok'      => false,
				'ref'     => '',
				'toman'   => 0,
				'message' => self::message( $verified, 'تأیید دیجی‌پی ناموفق بود.' ),
				'raw'     => array( 'callback' => $callback, 'verify' => $verified['json'] ),
			);
		}

		$delivery = null;
		if ( in_array( $used, array( 5, 13 ), true ) ) {
			$delivery = Http::json(
				'POST',
				self::url( '/purchases/deliver?type=' . $used ),
				array(
					'deliveryDate'  => (int) round( microtime( true ) * 1000 ),
					'invoiceNumber' => (string) $payment['order_id'],
					'trackingCode'  => $tracking,
					'products'      => array( 'طراحی سایت' ),
				),
				self::headers( $token['token'] )
			);
		}

		$rrn = (string) ( $callback['rrn'] ?? ( $verified['json']['rrn'] ?? '' ) );
		$ref = $tracking . ( '' !== $rrn ? ' / ' . $rrn : '' );

		return array(
			'ok'      => true,
			'ref'     => $ref,
			'toman'   => (int) floor( $verified_amount / 10 ),
			'message' => '',
			'raw'     => array(
				'callback' => $callback,
				'verify'   => $verified['json'],
				'delivery' => $delivery['json'] ?? null,
			),
		);
	}

	/**
	 * @return array{ok:bool,message:string}
	 */
	public static function probe(): array {
		$token = self::token();
		return array(
			'ok'      => $token['ok'],
			'message' => $token['ok'] ? 'توکن دیجی‌پی گرفته شد.' : $token['message'],
		);
	}

	/**
	 * @return array{ok:bool,token:string,message:string}
	 */
	private static function token(): array {
		$settings = Options::all();
		$cache    = 'ultrafact_digipay_token_' . md5( (string) $settings['digipay_username'] . (string) $settings['digipay_client_id'] );
		$stored   = get_transient( $cache );
		if ( is_string( $stored ) && '' !== $stored ) {
			return array( 'ok' => true, 'token' => $stored, 'message' => '' );
		}

		$response = Http::request(
			'POST',
			self::url( '/oauth/token' ),
			array(
				'Authorization' => 'Basic ' . base64_encode( $settings['digipay_client_id'] . ':' . $settings['digipay_client_secret'] ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			array(
				'username'   => $settings['digipay_username'],
				'password'   => $settings['digipay_password'],
				'grant_type' => 'password',
			)
		);

		$access = (string) ( $response['json']['access_token'] ?? '' );
		if ( ! $response['ok'] || '' === $access ) {
			return array(
				'ok'      => false,
				'token'   => '',
				'message' => '' !== $response['error'] ? $response['error'] : 'توکن دیجی‌پی گرفته نشد.',
			);
		}

		$ttl = max( 60, (int) ( $response['json']['expires_in'] ?? 3600 ) - 30 );
		set_transient( $cache, $access, $ttl );
		return array( 'ok' => true, 'token' => $access, 'message' => '' );
	}

	/**
	 * @return array<string,string>
	 */
	private static function headers( string $token ): array {
		return array(
			'Authorization'   => 'Bearer ' . $token,
			'Agent'           => 'WEB',
			'Digipay-Version' => '2022-02-02',
		);
	}

	private static function url( string $path ): string {
		return rtrim( (string) Options::all()['digipay_base'], '/' ) . '/' . ltrim( $path, '/' );
	}

	/**
	 * @param array{ok:bool,json:array<string,mixed>|null,error:string} $response Response.
	 */
	private static function message( array $response, string $fallback ): string {
		$text = (string) ( $response['json']['result']['message'] ?? '' );
		if ( '' !== $text ) {
			return $text;
		}
		return '' !== $response['error'] ? $response['error'] : $fallback;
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
}
