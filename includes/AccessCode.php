<?php
/**
 * Phone-code checks for an order link.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * A code is limited by time and by the number of wrong tries.
 */
final class AccessCode {

	public const MAX_ATTEMPTS = 5;
	public const TTL          = 300;

	/**
	 * @return array{ok:bool,reason:string,attempts:int}
	 */
	public static function verify( string $code, string $hash, int $expires, int $attempts, int $now ): array {
		if ( $attempts >= self::MAX_ATTEMPTS ) {
			return array( 'ok' => false, 'reason' => 'locked', 'attempts' => $attempts );
		}
		if ( $now > $expires ) {
			return array( 'ok' => false, 'reason' => 'expired', 'attempts' => $attempts );
		}
		$given = hash( 'sha256', trim( $code ) );
		if ( ! hash_equals( $hash, $given ) ) {
			return array( 'ok' => false, 'reason' => 'mismatch', 'attempts' => $attempts + 1 );
		}

		return array( 'ok' => true, 'reason' => '', 'attempts' => $attempts );
	}

	public static function hash( string $code ): string {
		return hash( 'sha256', trim( $code ) );
	}
}
