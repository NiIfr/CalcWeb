<?php
/**
 * Proforma and final invoice PDF.
 *
 * @package UltraFact
 */

namespace UltraFact\Pdf;

use UltraFact\Contracts;
use UltraFact\Digits;
use UltraFact\Documents;
use UltraFact\Jalali;
use UltraFact\Money;
use UltraFact\Options;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the invoice document from a stored order.
 */
final class Invoice {

	/**
	 * PDF bytes for an order.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function binary( array $order ): string {
		$state = Documents::presentState( $order, Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) ) );
		return Engine::binary( self::html( $order ), Documents::watermark( $state['status'] ), self::tempDir() );
	}

	/**
	 * Invoice HTML.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function html( array $order ): string {
		$settings = Options::all();
		$state    = Documents::presentState( $order, Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) ) );
		$pricing  = $state['pricing'];
		$status   = $state['status'];
		$customer = is_array( $order['customer'] ?? null ) ? $order['customer'] : array();
		$created  = strtotime( (string) ( $order['created_at'] ?? '' ) ) ?: time();
		$stored_until = strtotime( (string) ( $order['valid_until'] ?? ( $pricing['valid_until'] ?? '' ) ) );
		$until_time   = false !== $stored_until ? $stored_until : ( $created + ( max( 1, (int) $settings['validity_days'] ) * DAY_IN_SECONDS ) );
		$issued       = Digits::fa( Jalali::format( $created ) );
		$until        = Digits::fa( Jalali::format( $until_time ) );
		$paid     = (int) ( $pricing['paid_toman'] ?? 0 );
		$remain   = array_key_exists( 'remaining_toman', $pricing ) ? (int) $pricing['remaining_toman'] : (int) ( $pricing['total_toman'] ?? 0 );
		$tx       = trim( (string) ( $pricing['transaction_id'] ?? '' ) );
		$logo     = self::logo( (int) $settings['logo_id'] );
		$notes    = '';

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $settings['invoice_notes'] ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line && ! str_contains( $line, 'دلار' ) ) {
				$notes .= '<li>' . esc_html( $line ) . '</li>';
			}
		}

		$installment = '';
		if ( ! empty( $pricing['installment_note'] ) ) {
			$installment = '<p class="note">' . esc_html( (string) $pricing['installment_note'] ) . '</p>';
		}

		$title = ( 'paid' === $status && $remain < 1 && $paid > 0 ) ? 'فاکتور' : 'پیش‌فاکتور';

		ob_start();
		?>
		<!DOCTYPE html>
		<html lang="fa" dir="rtl">
		<head>
			<meta charset="utf-8">
			<style>
				body { font-family: <?php echo esc_html( \UltraFact\ThemeFont::cssName() ); ?>, sans-serif; color: #1d1d1f; font-size: 12px; }
				h1 { color: #515070; font-size: 22px; margin: 0; }
				.brand { color: #ff8f70; font-weight: bold; }
				.head { border-bottom: 3px solid #6f6aa3; padding-bottom: 8px; margin-bottom: 12px; }
				table { width: 100%; border-collapse: collapse; margin-top: 8px; }
				th { background: #6f6aa3; color: #fff; padding: 6px; text-align: right; }
				td { border-bottom: 1px solid #e7e1f2; padding: 6px; vertical-align: top; }
				.meta td { border: 0; width: 50%; }
				.total { background: #fff7f2; }
				.total td { font-weight: bold; }
				.note { color: #515070; }
				.muted { color: #6b6575; }
				img.logo { height: 42px; }
			</style>
		</head>
		<body>
			<div class="head">
				<?php if ( $logo ) : ?>
					<img class="logo" src="<?php echo esc_attr( $logo ); ?>" alt="">
				<?php else : ?>
					<div class="brand">وبلبز</div>
				<?php endif; ?>
				<h1><?php echo esc_html( $title ); ?> <?php echo esc_html( (string) $order['public_number'] ); ?></h1>
				<div class="muted"><?php echo esc_html( (string) $settings['company_name'] ); ?> — <?php echo esc_html( (string) $settings['company_site'] ); ?></div>
			</div>
			<table class="meta">
				<tr>
					<td>تاریخ صدور: <?php echo esc_html( $issued ); ?></td>
					<td>اعتبار تا: <?php echo esc_html( $until ); ?></td>
				</tr>
				<tr>
					<td>مشتری: <?php echo esc_html( (string) ( $customer['name'] ?? '' ) ); ?></td>
					<td>تماس: <?php echo esc_html( (string) ( $customer['phone'] ?? '' ) ); ?></td>
				</tr>
				<tr>
					<td>حوزه کاری: <?php echo esc_html( (string) ( $customer['business'] ?? '' ) ); ?></td>
					<td></td>
				</tr>
			</table>
			<?php echo Contracts::itemsTable( $pricing ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells are escaped in itemsTable. ?>
			<table>
				<tr class="total"><td>مبلغ کل</td><td><?php echo esc_html( Digits::fa( Money::amount( (int) ( $pricing['total_toman'] ?? 0 ) ) ) ); ?> تومان</td></tr>
				<tr><td>روش پرداخت</td><td><?php echo esc_html( (string) ( $pricing['mode_label'] ?? Documents::mode( (string) ( $order['payment_mode'] ?? '' ) ) ) ); ?></td></tr>
				<tr><td>درگاه</td><td><?php echo esc_html( (string) ( $pricing['gateway_label'] ?? '—' ) ); ?></td></tr>
				<tr><td>مبلغ تأییدشده</td><td><?php echo esc_html( $paid > 0 ? Digits::fa( Money::amount( $paid ) ) . ' تومان' : 'هنوز تأیید نشده' ); ?></td></tr>
				<tr><td>مانده</td><td><?php echo esc_html( Digits::fa( Money::amount( max( 0, $remain ) ) ) ); ?> تومان</td></tr>
				<tr><td>شماره تراکنش</td><td><?php echo esc_html( '' !== $tx ? $tx : '—' ); ?></td></tr>
			</table>
			<?php echo $installment; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<?php if ( '' !== $notes ) : ?>
				<p><strong>نکات ثابت</strong></p>
				<ul><?php echo $notes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines are escaped. ?></ul>
			<?php endif; ?>
			<?php if ( '' !== (string) $settings['company_address'] || '' !== (string) $settings['company_phone'] ) : ?>
				<p class="muted"><?php echo esc_html( trim( $settings['company_phone'] . ' — ' . $settings['company_address'], ' —' ) ); ?></p>
			<?php endif; ?>
		</body>
		</html>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Local logo path for mPDF, when one is stored.
	 */
	private static function logo( int $attachment_id ): string {
		if ( $attachment_id < 1 || ! function_exists( 'get_attached_file' ) ) {
			return '';
		}
		$path = (string) get_attached_file( $attachment_id );
		return is_readable( $path ) ? $path : '';
	}

	/**
	 * Writable temp directory.
	 */
	public static function tempDir(): string {
		$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array( 'error' => true );
		if ( empty( $uploads['error'] ) ) {
			return trailingslashit( $uploads['basedir'] ) . 'ultrafact/tmp';
		}
		return sys_get_temp_dir();
	}
}
