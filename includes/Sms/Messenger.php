<?php
/**
 * Consultation SMS.
 *
 * @package UltraFact
 */

namespace UltraFact\Sms;

use UltraFact\Http;
use UltraFact\Options;
use UltraFact\Phone;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one text through the provider selected in settings.
 */
final class Messenger {

	/**
	 * Send the same text to every configured number.
	 *
	 * @param string[] $phones Local mobile numbers.
	 * @return array{ok:bool,error:string}
	 */
	public static function send( string $message, array $phones ): array {
		if ( array() === $phones ) {
			return array( 'ok' => false, 'error' => 'شماره‌ای برای پیامک ثبت نشده است.' );
		}

		$errors = array();
		foreach ( $phones as $phone ) {
			$result = self::one( Phone::local( $phone ), $message );
			if ( ! $result['ok'] ) {
				$errors[] = $phone . ': ' . $result['error'];
			}
		}

		if ( $errors ) {
			return array( 'ok' => false, 'error' => implode( ' | ', $errors ) );
		}

		return array( 'ok' => true, 'error' => '' );
	}

	/**
	 * Send a test text to the saved numbers.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function probe(): array {
		return self::send( 'تست پیامک اولترا فکت وبلبز.', Options::phones() );
	}

	/**
	 * @return array{ok:bool,error:string}
	 */
	private static function one( string $phone, string $message ): array {
		$settings = Options::all();
		$provider = (string) $settings['sms_provider'];

		if ( 'melipayamak' === $provider ) {
			return self::melipayamak( $phone, $message, $settings );
		}

		if ( 'smsir' === $provider ) {
			return self::smsir( $phone, $message, $settings );
		}

		return self::kavenegar( $phone, $message, $settings );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return array{ok:bool,error:string}
	 */
	private static function kavenegar( string $phone, string $message, array $settings ): array {
		$key = trim( (string) $settings['sms_api_key'] );
		if ( '' === $key ) {
			return array( 'ok' => false, 'error' => 'کلید کاوه‌نگار خالی است.' );
		}

		$response = Http::request(
			'POST',
			'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json',
			array(),
			array(
				'receptor' => $phone,
				'sender'   => (string) $settings['sms_line'],
				'message'  => $message,
			)
		);

		$status = (int) ( $response['json']['return']['status'] ?? 0 );
		if ( $response['ok'] && 200 === $status ) {
			return array( 'ok' => true, 'error' => '' );
		}

		$msg = (string) ( $response['json']['return']['message'] ?? $response['error'] );
		return array( 'ok' => false, 'error' => '' !== $msg ? $msg : 'کاوه‌نگار پاسخ نداد.' );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return array{ok:bool,error:string}
	 */
	private static function melipayamak( string $phone, string $message, array $settings ): array {
		$response = Http::json(
			'POST',
			'https://rest.payamak-panel.com/api/SendSMS/SendSMS',
			array(
				'username' => (string) $settings['sms_username'],
				'password' => (string) $settings['sms_password'],
				'to'       => $phone,
				'from'     => (string) $settings['sms_line'],
				'text'     => $message,
				'isFlash'  => false,
			)
		);

		if ( $response['ok'] && 1 === (int) ( $response['json']['RetStatus'] ?? 0 ) ) {
			return array( 'ok' => true, 'error' => '' );
		}

		$msg = (string) ( $response['json']['StrRetStatus'] ?? $response['error'] );
		return array( 'ok' => false, 'error' => '' !== $msg ? $msg : 'ملی‌پیامک پاسخ نداد.' );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return array{ok:bool,error:string}
	 */
	private static function smsir( string $phone, string $message, array $settings ): array {
		$key = trim( (string) $settings['sms_api_key'] );
		if ( '' === $key ) {
			return array( 'ok' => false, 'error' => 'کلید SMS.ir خالی است.' );
		}

		$response = Http::json(
			'POST',
			'https://api.sms.ir/v1/send/bulk',
			array(
				'lineNumber'  => (int) $settings['sms_line'],
				'messageText' => $message,
				'mobiles'     => array( $phone ),
			),
			array( 'x-api-key' => $key )
		);

		if ( $response['ok'] && 1 === (int) ( $response['json']['status'] ?? 0 ) ) {
			return array( 'ok' => true, 'error' => '' );
		}

		$msg = (string) ( $response['json']['message'] ?? $response['error'] );
		return array( 'ok' => false, 'error' => '' !== $msg ? $msg : 'SMS.ir پاسخ نداد.' );
	}
}
