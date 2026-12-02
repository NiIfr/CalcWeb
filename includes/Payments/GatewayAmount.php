<?php
/**
 * Toman and rial amounts at a gateway boundary.
 *
 * @package UltraFact
 */

namespace UltraFact\Payments;

use UltraFact\Pricer;

defined( 'ABSPATH' ) || exit;

/**
 * The charge sent to a gateway is always derived from the stored order price.
 * Zarinpal is asked for tomans (IRT). Snapp Pay and DigiPay are asked for rials (IRR).
 */
final class GatewayAmount {

	/**
	 * @param array<string,mixed> $pricing Stored order pricing.
	 * @return array{toman:int,rial:int,unit:string,charge:int}
	 */
	public static function fromOrder( string $gateway, string $mode, array $pricing ): array {
		$toman = Pricer::chargeToman( $mode, $pricing );
		$rial  = $toman * 10;

		if ( 'zarinpal' === $gateway ) {
			return array(
				'toman'  => $toman,
				'rial'   => $rial,
				'unit'   => 'IRT',
				'charge' => $toman,
			);
		}

		return array(
			'toman'  => $toman,
			'rial'   => $rial,
			'unit'   => 'IRR',
			'charge' => $rial,
		);
	}

	/**
	 * Whether a figure echoed by the gateway equals the amount stored for this attempt.
	 * Null means the gateway contract does not echo an amount.
	 *
	 * @param array<string,mixed> $payment Stored payment.
	 */
	public static function reportedMatches( string $gateway, array $payment, ?int $reported ): bool {
		if ( null === $reported ) {
			return true;
		}

		if ( 'zarinpal' === $gateway ) {
			return $reported === (int) $payment['amount_toman'];
		}

		return $reported === (int) $payment['amount_rial'];
	}
}
