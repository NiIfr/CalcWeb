<?php
/**
 * Replay a gateway confirmation that was not stored.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The gateway said the attempt was paid, and the local transaction rolled back.
 */
final class Recovery {

	/**
	 * @param array<string,mixed> $payment Payment.
	 * @return array<string,mixed>|null
	 */
	public static function fromPayment( array $payment ): ?array {
		$raw = is_array( $payment['raw'] ?? null ) ? $payment['raw'] : array();
		$saved = is_array( $raw['ultrafact_confirmed'] ?? null ) ? $raw['ultrafact_confirmed'] : array();
		$ref = trim( (string) ( $saved['ref'] ?? '' ) );
		$toman = (int) ( $saved['verified_toman'] ?? 0 );
		if ( '' === $ref || $toman < 1 ) {
			return null;
		}

		$reported = $saved['reported_amount'] ?? null;

		return array(
			'outcome'         => 'success',
			'ref'             => $ref,
			'verified_toman'  => $toman,
			'reported_amount' => null === $reported ? null : (int) $reported,
			'message'         => '',
			'raw'             => $raw,
		);
	}

	/**
	 * @param array<string,mixed> $verdict Verdict.
	 * @return array<string,mixed>
	 */
	public static function remember( array $verdict ): array {
		$raw = is_array( $verdict['raw'] ?? null ) ? $verdict['raw'] : array();
		$raw['ultrafact_confirmed'] = array(
			'ref'             => (string) ( $verdict['ref'] ?? '' ),
			'verified_toman'  => (int) ( $verdict['verified_toman'] ?? 0 ),
			'reported_amount' => $verdict['reported_amount'] ?? null,
		);
		return $raw;
	}
}
