<?php
/**
 * Receipt for one verified attempt.
 *
 * @package UltraFact
 */

namespace UltraFact\Pdf;

use UltraFact\Digits;
use UltraFact\Documents;
use UltraFact\Money;

defined( 'ABSPATH' ) || exit;

/**
 * The amount and tracking number belong to this payment, not the whole order.
 */
final class Receipt {

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	public static function binary( array $order, array $payment ): string {
		return Engine::binary( self::html( $order, $payment ), 'رسید', Invoice::tempDir() );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payment Payment.
	 */
	public static function html( array $order, array $payment ): string {
		$amount = (int) $payment['verified_toman'];
		$ref    = (string) $payment['ref_id'];

		ob_start();
		?>
		<!DOCTYPE html>
		<html lang="fa" dir="rtl">
		<head>
			<meta charset="utf-8">
			<style>
				body { font-family: <?php echo esc_html( \UltraFact\ThemeFont::cssName() ); ?>, sans-serif; color: #1d1d1f; font-size: 13px; }
				h1 { color: #515070; font-size: 22px; }
			</style>
		</head>
		<body>
			<p>وبلبز</p>
			<h1>رسید <?php echo esc_html( (string) $order['public_number'] ); ?></h1>
			<p>مبلغ این تراکنش: <?php echo esc_html( Digits::fa( Money::amount( $amount ) ) ); ?> تومان</p>
			<p>شماره پیگیری: <?php echo esc_html( $ref ); ?></p>
			<p>درگاه: <?php echo esc_html( Documents::gateway( (string) $payment['gateway'] ) ); ?></p>
			<p>روش: <?php echo esc_html( Documents::mode( (string) $payment['mode'] ) ); ?></p>
		</body>
		</html>
		<?php
		return (string) ob_get_clean();
	}
}
