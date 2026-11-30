<?php
/**
 * USD, toman, and rial conversions.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Money math shared by quotes, gateways, and PDFs.
 */
final class Money {

	/**
	 * Convert a USD amount to whole tomans.
	 */
	public static function toman( float $usd, float $rate ): int {
		if ( $usd <= 0 || $rate <= 0 ) {
			return 0;
		}

		return (int) round( $usd * $rate );
	}

	/**
	 * Gateways that speak rial want toman × 10.
	 */
	public static function rial( int $toman ): int {
		return max( 0, $toman ) * 10;
	}

	/**
	 * Format a USD amount without trailing zeros.
	 */
	public static function usd( float $amount ): string {
		$rounded = round( $amount, 2 );
		$decimals = abs( $rounded - round( $rounded ) ) < 0.001 ? 0 : 2;

		return number_format( $rounded, $decimals, '.', ',' );
	}

	/**
	 * Format tomans with a thousands separator.
	 */
	public static function amount( int $toman ): string {
		return number_format( max( 0, $toman ) );
	}
}
