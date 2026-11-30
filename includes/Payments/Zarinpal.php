<?php
/**
 * Zarinpal gateway for full payment and deposit.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Http;
use UltraFact\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Zarinpal REST v4. Amounts are tomans because currency is IRT.
 */
final class Zarinpal {

	/**
	 * Ask Zarinpal for an authority and the redirect URL.
	 *
	 * @param array<string,string> $meta Mobile and order id.
	 * @return array{ok:bool,redirect:string,authority:string,message:string,raw:array<string,mixed>}
	 */
	public static function request( int $toman, string $callback, string $description, array $meta ): array {
		$settings = Options::all();
		$payload  = array(
			'merchant_id'  => (string) $settings['zarinpal_merchant'],
			'amount'       => $toman,
			'currency'     => 'IRT',
			'description'  => $description,
			'callback_url' => $callback,
			'metadata'     => array(
				'mobile'   => (string) ( $meta['mobile'] ?? '' ),
				'order_id' => (string) ( $meta['order_id'] ?? '' ),
			),
		);

		$response = Http::json( 'POST', self::endpoint( 'request' ), $payload );
		$data     = $response['json']['data'] ?? array();
		$authority = is_array( $data ) ? (string) ( $data['authority'] ?? '' ) : '';
		$code      = is_array( $data ) ? (int) ( $data['code'] ?? 0 ) : 0;

		if ( $response['ok'] && 100 === $code && '' !== $authority ) {
			return array(
				'ok'        => true,
				'redirect'  => self::start( $authority ),
				'authority' => $authority,
				'message'   => '',
				'raw'       => $response['json'] ?? array(),
			);
		}

		return array(
			'ok'        => false,
			'redirect'  => '',
			'authority' => '',
			'message'   => self::message( $response ),
			'raw'       => $response['json'] ?? array( 'error' => $response['error'] ),
		);
	}

	/**
	 * Verify a returned authority. Codes 100 and 101 are success.
	 *
	 * @return array{ok:bool,ref:string,message:string,raw:array<string,mixed>}
	 */
	public static function verify( int $toman, string $authority ): array {
		$settings = Options::all();
		$response = Http::json(
			'POST',
			self::endpoint( 'verify' ),
			array(
				'merchant_id' => (string) $settings['zarinpal_merchant'],
				'amount'      => $toman,
				'authority'   => $authority,
			)
		);

		$data = $response['json']['data'] ?? array();
		$code = is_array( $data ) ? (int) ( $data['code'] ?? 0 ) : 0;
		$ref  = is_array( $data ) ? (string) ( $data['ref_id'] ?? '' ) : '';

		if ( $response['ok'] && in_array( $code, array( 100, 101 ), true ) && '' !== $ref ) {
			return array(
				'ok'      => true,
				'ref'     => $ref,
				'message' => '',
				'raw'     => $response['json'] ?? array(),
			);
		}

		return array(
			'ok'      => false,
			'ref'     => '',
			'message' => self::message( $response ),
			'raw'     => $response['json'] ?? array( 'error' => $response['error'] ),
		);
	}

	/**
	 * Connection test. Sandbox creates an unpaid 1000 toman request.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function probe(): array {
		$settings = Options::all();
		if ( strlen( (string) $settings['zarinpal_merchant'] ) < 36 ) {
			return array( 'ok' => false, 'message' => 'مرچنت زرین‌پال باید ۳۶ کاراکتر باشد.' );
		}

		if ( empty( $settings['zarinpal_sandbox'] ) ) {
			return array( 'ok' => true, 'message' => 'مرچنت ذخیره شده است. برای درخواست آزمایشی بدون برداشت، حالت آزمایشی را روشن کن.' );
		}

		$result = self::request( 1000, home_url( '/' ), 'آزمایش اتصال اولترا فکت', array() );
		if ( $result['ok'] ) {
			return array( 'ok' => true, 'message' => 'اتصال آزمایشی زرین‌پال برقرار است. پرداختی انجام نشد.' );
		}

		return array( 'ok' => false, 'message' => $result['message'] );
	}

	/**
	 * Request or verify URL.
	 */
	private static function endpoint( string $method ): string {
		$settings = Options::all();
		$host     = empty( $settings['zarinpal_sandbox'] ) ? 'https://payment.zarinpal.com' : 'https://sandbox.zarinpal.com';
		return $host . '/pg/v4/payment/' . $method . '.json';
	}

	/**
	 * Browser URL for an authority.
	 */
	private static function start( string $authority ): string {
		$settings = Options::all();
		$host     = empty( $settings['zarinpal_sandbox'] ) ? 'https://payment.zarinpal.com' : 'https://sandbox.zarinpal.com';
		return $host . '/pg/StartPay/' . rawurlencode( $authority );
	}

	/**
	 * @param array{ok:bool,code:int,json:array<string,mixed>|null,raw:string,error:string} $response Response.
	 */
	private static function message( array $response ): string {
		$errors = $response['json']['errors'] ?? null;
		if ( is_array( $errors ) ) {
			$message = $errors['message'] ?? ( $errors[0]['message'] ?? '' );
			if ( is_string( $message ) && '' !== $message ) {
				return $message;
			}
		}

		return '' !== $response['error'] ? $response['error'] : 'زرین‌پال پاسخ معتبری نداد.';
	}
}
