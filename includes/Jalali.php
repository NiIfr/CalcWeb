<?php
/**
 * Gregorian to Jalali dates.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Calendar conversion for invoice dates.
 */
final class Jalali {

	/**
	 * Convert a Gregorian date to Jalali year, month, and day.
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function toJalali( int $gy, int $gm, int $gd ): array {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gm    = max( 1, min( 12, $gm ) );
		$gd    = max( 1, min( 31, $gd ) );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 ) + (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * (int) ( $days / 12053 ) );
		$days %= 12053;
		$jy   += 4 * (int) ( $days / 1461 );
		$days %= 1461;

		if ( $days > 365 ) {
			$jy   += (int) ( ( $days - 1 ) / 365 );
			$days  = ( $days - 1 ) % 365;
		}

		if ( $days < 186 ) {
			$jm = 1 + (int) ( $days / 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + (int) ( ( $days - 186 ) / 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}

		return array( $jy, $jm, $jd );
	}

	/**
	 * Format a timestamp as Y/m/d in the site timezone when WordPress is loaded.
	 */
	public static function format( int $timestamp ): string {
		if ( $timestamp < 0 ) {
			$timestamp = time();
		}

		try {
			$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			$date = ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone );
			$gy   = (int) $date->format( 'Y' );
			$gm   = (int) $date->format( 'n' );
			$gd   = (int) $date->format( 'j' );
		} catch ( \Throwable $error ) {
			unset( $error );
			$gy = (int) gmdate( 'Y', $timestamp );
			$gm = (int) gmdate( 'n', $timestamp );
			$gd = (int) gmdate( 'j', $timestamp );
		}

		[ $jy, $jm, $jd ] = self::toJalali( $gy, $gm, $gd );

		return sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
	}
}
