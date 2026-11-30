<?php
/**
 * Iranian mobile numbers.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes mobile numbers for gateways and SMS.
 */
final class Phone {

	/**
	 * 09xxxxxxxxx form.
	 */
	public static function local( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		$digits = (string) $digits;

		if ( str_starts_with( $digits, '0098' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( str_starts_with( $digits, '98' ) ) {
			$digits = substr( $digits, 2 );
		}

		if ( str_starts_with( $digits, '9' ) ) {
			$digits = '0' . $digits;
		}

		return $digits;
	}

	/**
	 * +989xxxxxxxxx form used by Snapp Pay.
	 */
	public static function international( string $phone ): string {
		$local = self::local( $phone );

		if ( str_starts_with( $local, '0' ) ) {
			return '+98' . substr( $local, 1 );
		}

		return $local;
	}
}
