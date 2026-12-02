<?php
/**
 * The private page for one order.
 *
 * @package UltraFact
 */

namespace UltraFact\Frontend;

use UltraFact\Access;
use UltraFact\Digits;
use UltraFact\Documents;
use UltraFact\Ledger;
use UltraFact\Money;
use UltraFact\Options;
use UltraFact\OrderLink;
use UltraFact\Quotes;
use UltraFact\Store;
use UltraFact\Validity;

defined( 'ABSPATH' ) || exit;

/**
 * Same markup for the query URL and the [ultrafact_order] shortcode.
 */
final class OrderPage {

	/** @var array<string,mixed>|null */
	private static $order = null;

	private static string $error = '';

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function remember( array $order, string $error ): void {
		self::$order = $order;
		self::$error = $error;
	}

	/**
	 * Shortcode body. Uses the request handled before the template when it exists.
	 */
	public static function shortcode(): string {
		$order = self::$order;
		if ( ! is_array( $order ) ) {
			$token = isset( $_GET['ultrafact_order'] ) ? sanitize_text_field( wp_unslash( $_GET['ultrafact_order'] ) ) : '';
			$order = '' !== $token ? Store::orderByToken( $token ) : null;
		}
		if ( ! is_array( $order ) ) {
			return '<p class="uf-error">سفارش پیدا نشد.</p>';
		}
		nocache_headers();
		return self::render( $order, self::$error );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function render( array $order, string $error = '' ): string {
		nocache_headers();
		$phone = Access::mask( Access::phone( $order ) );
		if ( ! Access::allows( $order ) ) {
			Access::issue( $order );
			return self::gate( $order, $phone, $error );
		}

		$payments = Store::paymentsForOrder( (int) $order['id'] );
		$state    = Documents::presentState( $order, $payments );
		$pricing  = $state['pricing'];
		$remain   = Ledger::remaining( $order, $payments );
		$token    = (string) $order['token'];

		ob_start();
		?>
		<main class="uf-result" dir="rtl">
			<p class="uf-kicker">وبلبز</p>
			<h1>سفارش <?php echo esc_html( (string) $order['public_number'] ); ?></h1>
			<p><?php echo esc_html( Documents::status( $state['status'] ) ); ?></p>
			<p>مبلغ توافق‌شده: <?php echo esc_html( Digits::fa( Money::amount( (int) ( $pricing['total_toman'] ?? 0 ) ) ) ); ?> تومان</p>
			<p>پرداخت‌شده: <?php echo esc_html( Digits::fa( Money::amount( (int) ( $pricing['paid_toman'] ?? 0 ) ) ) ); ?> تومان</p>
			<p>مانده: <?php echo esc_html( Digits::fa( Money::amount( $remain ) ) ); ?> تومان</p>
			<?php if ( ! empty( $pricing['transaction_id'] ) ) : ?>
				<p>آخرین پیگیری: <?php echo esc_html( (string) $pricing['transaction_id'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $error ) : ?>
				<p class="uf-error"><?php echo esc_html( $error ); ?></p>
			<?php endif; ?>
			<p class="uf-actions">
				<a class="uf-button" href="<?php echo esc_url( Quotes::fileUrl( 'invoice', $token ) ); ?>">دانلود سند</a>
				<?php foreach ( $payments as $payment ) : ?>
					<?php if ( 'verified' === (string) $payment['status'] ) : ?>
						<a class="uf-button uf-button-ghost" href="<?php echo esc_url( add_query_arg( 'payment', (int) $payment['id'], Quotes::fileUrl( 'receipt', $token ) ) ); ?>">رسید <?php echo esc_html( (string) $payment['ref_id'] ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</p>
			<?php if ( $remain >= 1000 && Validity::canStart( $order, time(), (int) Options::all()['validity_days'] ) && Options::gatewayReady( 'zarinpal' ) ) : ?>
				<form method="post" action="<?php echo esc_url( OrderLink::url( $order ) ); ?>">
					<input type="hidden" name="ultrafact_start" value="<?php echo esc_attr( (int) ( $pricing['paid_toman'] ?? 0 ) > 0 ? 'balance' : 'full' ); ?>">
					<button class="uf-button" type="submit"><?php echo esc_html( (int) ( $pricing['paid_toman'] ?? 0 ) > 0 ? 'تسویه مانده با زرین‌پال' : 'پرداخت با زرین‌پال' ); ?></button>
				</form>
			<?php elseif ( $remain >= 1000 ) : ?>
				<p>مهلت این پیش‌فاکتور تمام شده است. از <a href="<?php echo esc_url( OrderLink::form() ); ?>">فرم سفارش</a> یک پیش‌فاکتور تازه بگیر.</p>
			<?php endif; ?>
		</main>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	private static function gate( array $order, string $phone, string $error ): string {
		ob_start();
		?>
		<main class="uf-result" dir="rtl">
			<p class="uf-kicker">وبلبز</p>
			<h1>پیگیری سفارش</h1>
			<p>کد به شماره <?php echo esc_html( $phone ); ?> پیامک می‌شود.</p>
			<?php if ( '' !== $error ) : ?>
				<p class="uf-error"><?php echo esc_html( $error ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( OrderLink::url( $order ) ); ?>">
				<input type="hidden" name="ultrafact_order" value="<?php echo esc_attr( (string) $order['token'] ); ?>">
				<label>کد پیامک <input name="ultrafact_code" inputmode="numeric" autocomplete="one-time-code" required></label>
				<button class="uf-button" type="submit">نمایش سفارش</button>
			</form>
		</main>
		<?php
		return (string) ob_get_clean();
	}
}
