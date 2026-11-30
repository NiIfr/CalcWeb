<?php
/**
 * Dollar rate used to show tomans.
 *
 * @package UltraFact
 */

namespace UltraFact;

use UltraFact\Rate\Parser;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the free-market dollar rate and locks it onto a quote.
 */
final class Rates {

	/**
	 * Current toman-per-dollar rate.
	 *
	 * @return array{toman:float,source:string,at:string}
	 */
	public static function current(): array {
		$settings = Options::all();
		$manual   = (float) $settings['manual_rate'];

		if ( $manual > 0 ) {
			return array(
				'toman'  => $manual,
				'source' => 'manual',
				'at'     => current_time( 'mysql' ),
			);
		}

		$cached = get_transient( 'ultrafact_rate' );
		if ( is_array( $cached ) && ! empty( $cached['toman'] ) ) {
			return $cached;
		}

		$key = trim( (string) $settings['navasan_api_key'] );

		if ( '' !== $key ) {
			$fresh = self::navasan( $key );
			if ( null !== $fresh ) {
				set_transient( 'ultrafact_rate', $fresh, 30 * MINUTE_IN_SECONDS );
				update_option( 'ultrafact_rate_last', $fresh, false );
				return $fresh;
			}
		}

		$last = get_option( 'ultrafact_rate_last' );
		if ( is_array( $last ) && ! empty( $last['toman'] ) ) {
			$last['source'] = 'last';
			return $last;
		}

		$manual = (float) $settings['manual_rate'];

		return array(
			'toman'  => $manual,
			'source' => $manual > 0 ? 'manual' : 'missing',
			'at'     => current_time( 'mysql' ),
		);
	}

	/**
	 * Forget the 30 minute cache and read again.
	 *
	 * @return array{toman:float,source:string,at:string}
	 */
	public static function refresh(): array {
		delete_transient( 'ultrafact_rate' );
		return self::current();
	}

	/**
	 * Price a form with the current rate.
	 *
	 * @param array<string,mixed> $schema Schema.
	 * @param array<string,mixed> $answers Answers.
	 * @param array<string,mixed> $settings Form settings.
	 * @return array<string,mixed>
	 */
	public static function quote( array $schema, array $answers, array $settings ): array {
		$rate    = self::current();
		$pricing = Pricer::calculate( $schema, $answers, (float) $rate['toman'], $settings );
		$pricing['rate_source'] = $rate['source'];
		$pricing['rate_at']     = $rate['at'];
		return $pricing;
	}

	/**
	 * Reprice with a rate already stored on an order.
	 *
	 * @param array<string,mixed> $schema Schema.
	 * @param array<string,mixed> $answers Answers.
	 * @param array<string,mixed> $settings Form settings.
	 * @param array<string,mixed> $locked Previous pricing.
	 * @return array<string,mixed>
	 */
	public static function locked( array $schema, array $answers, array $settings, array $locked ): array {
		$pricing = Pricer::calculate( $schema, $answers, (float) ( $locked['rate'] ?? 0 ), $settings );
		$pricing['rate_source'] = (string) ( $locked['rate_source'] ?? 'locked' );
		$pricing['rate_at']     = (string) ( $locked['rate_at'] ?? '' );
		return $pricing;
	}

	/**
	 * @return array{toman:float,source:string,at:string}|null
	 */
	private static function navasan( string $key ): ?array {
		$url      = 'https://api.navasan.tech/latest/?api_key=' . rawurlencode( $key );
		$response = Http::request( 'GET', $url );
		$parsed   = is_array( $response['json'] ) ? Parser::navasan( $response['json'] ) : null;

		if ( ! $response['ok'] || null === $parsed ) {
			return null;
		}

		return array(
			'toman'  => $parsed,
			'source' => 'navasan',
			'at'     => current_time( 'mysql' ),
		);
	}
}
