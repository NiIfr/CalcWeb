<?php
/**
 * Navasan response parsing.
 *
 * @package UltraFact
 */

namespace UltraFact\Rate;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a toman-per-dollar rate from a Navasan payload.
 */
final class Parser {

	/**
	 * Return tomans for one dollar, or null when the payload has no rate.
	 *
	 * @param array<string,mixed> $json Decoded Navasan response.
	 */
	public static function navasan( array $json ): ?float {
		$node = $json['usd_sell'] ?? ( $json['usd'] ?? null );

		if ( is_array( $node ) ) {
			$node = $node['value'] ?? null;
		}

		if ( ! is_numeric( $node ) ) {
			return null;
		}

		$value = (float) $node;

		if ( $value <= 0 ) {
			return null;
		}

		// Navasan quotes the free-market dollar in rials.
		if ( $value >= 300000 ) {
			$value = $value / 10;
		}

		return $value;
	}
}
