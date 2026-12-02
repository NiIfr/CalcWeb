<?php
/**
 * Proves the visitor owns the mobile number stored on the order.
 *
 * @package UltraFact
 */

namespace UltraFact;

use UltraFact\Sms\Messenger;

defined( 'ABSPATH' ) || exit;

/**
 * Details, documents, and a new payment require a live session for that order.
 */
final class Access {

	private const COOKIE = 'uf_gate';

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function allows( array $order ): bool {
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return true;
		}
		$token = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $token ) {
			return false;
		}
		$row = Gates::latest( (int) $order['id'], 'session' );
		if ( ! is_array( $row ) ) {
			return false;
		}
		if ( time() > self::stamp( (string) $row['expires_at'] ) ) {
			return false;
		}
		return hash_equals( (string) $row['secret_hash'], AccessCode::hash( $token ) );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @return array{ok:bool,error:string}
	 */
	public static function issue( array $order ): array {
		$phone = self::phone( $order );
		if ( strlen( $phone ) < 10 ) {
			return array( 'ok' => false, 'error' => 'برای این سفارش شمارهٔ موبایل ثبت نشده است.' );
		}
		$latest = Gates::latest( (int) $order['id'], 'otp' );
		if ( is_array( $latest ) ) {
			$created = strtotime( (string) $latest['created_at'] );
			$expires = self::stamp( (string) $latest['expires_at'] );
			if ( false !== $created && false !== $expires && time() < $expires && ( time() - $created ) < 60 && (int) $latest['attempts'] < AccessCode::MAX_ATTEMPTS ) {
				return array( 'ok' => true, 'error' => '' );
			}
		}

		$code = (string) random_int( 10000, 99999 );
		Gates::insert(
			array(
				'order_id'    => (int) $order['id'],
				'kind'        => 'otp',
				'secret_hash' => AccessCode::hash( $code ),
				'expires_at'  => (string) ( time() + AccessCode::TTL ),
				'attempts'    => 0,
			)
		);

		return Messenger::send( 'کد پیگیری سفارش وبلبز: ' . $code, array( $phone ) );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @return array{ok:bool,error:string}
	 */
	public static function verify( array $order, string $code ): array {
		$row = Gates::latest( (int) $order['id'], 'otp' );
		if ( ! is_array( $row ) ) {
			return array( 'ok' => false, 'error' => 'اول کد را دریافت کن.' );
		}
		$result = AccessCode::verify( $code, (string) $row['secret_hash'], self::stamp( (string) $row['expires_at'] ), (int) $row['attempts'], time() );
		if ( ! $result['ok'] ) {
			if ( 'mismatch' === $result['reason'] ) {
				Gates::attempts( (int) $row['id'], (int) $result['attempts'] );
			}
			$messages = array(
				'locked'   => 'تعداد تلاش تمام شد. کمی بعد دوباره کد بگیر.',
				'expired'  => 'کد منقضی شده است. یک کد تازه بگیر.',
				'mismatch' => 'کد درست نیست.',
			);
			return array( 'ok' => false, 'error' => $messages[ $result['reason'] ] ?? 'کد پذیرفته نشد.' );
		}

		$token = bin2hex( random_bytes( 16 ) );
		Gates::insert(
			array(
				'order_id'    => (int) $order['id'],
				'kind'        => 'session',
				'secret_hash' => AccessCode::hash( $token ),
				'expires_at'  => (string) ( time() + 12 * HOUR_IN_SECONDS ),
				'attempts'    => 0,
			)
		);
		setcookie(
			self::COOKIE,
			$token,
			array(
				'expires'  => time() + 12 * HOUR_IN_SECONDS,
				'path'     => ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $token;

		return array( 'ok' => true, 'error' => '' );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function phone( array $order ): string {
		$stored = (string) ( $order['phone'] ?? '' );
		if ( strlen( Phone::local( $stored ) ) >= 10 ) {
			return Phone::local( $stored );
		}
		return Phone::local( (string) ( $order['customer']['phone'] ?? '' ) );
	}

	private static function stamp( string $value ): int {
		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}
		$time = strtotime( $value );
		return false === $time ? 0 : $time;
	}

	public static function mask( string $phone ): string {
		$phone = Phone::local( $phone );
		if ( strlen( $phone ) < 8 ) {
			return '';
		}
		return substr( $phone, 0, 4 ) . '***' . substr( $phone, -3 );
	}
}
