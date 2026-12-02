<?php
/**
 * Gateway returns, the result page, and PDF downloads.
 *
 * @package UltraFact
 */

namespace UltraFact\Frontend;

use UltraFact\Payments\Checkout;
use UltraFact\Pdf\Agreement;
use UltraFact\Pdf\Invoice;
use UltraFact\Quotes;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Handles front-end URLs that are not the shortcode.
 */
final class Callbacks {

	/**
	 * Listen for payment returns and downloads.
	 */
	public function hooks(): void {
		add_action( 'template_redirect', array( $this, 'handle' ) );
	}

	/**
	 * Dispatch query arguments.
	 */
	public function handle(): void {
		if ( isset( $_GET['ultrafact_pay'], $_GET['token'] ) ) {
			$gateway = sanitize_key( wp_unslash( $_GET['ultrafact_pay'] ) );
			$token    = sanitize_text_field( wp_unslash( $_GET['token'] ) );
			Checkout::returned( $gateway, $token );
		}

		if ( isset( $_GET['ultrafact_file'], $_GET['token'] ) ) {
			$this->file(
				sanitize_key( wp_unslash( $_GET['ultrafact_file'] ) ),
				sanitize_text_field( wp_unslash( $_GET['token'] ) )
			);
		}

		if ( isset( $_GET['ultrafact_result'] ) ) {
			$this->result( sanitize_text_field( wp_unslash( $_GET['ultrafact_result'] ) ) );
		}
	}

	/**
	 * Stream a PDF.
	 */
	private function file( string $kind, string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'فایل پیدا نشد.', 'ultrafact' ), '', array( 'response' => 404 ) );
		}

		ob_start();

		try {
			if ( 'contract' === $kind ) {
				if ( ! in_array( $order['status'], array( 'paid', 'deposit' ), true ) ) {
					$this->discardBuffers();
					wp_die( esc_html__( 'قرارداد بعد از تأیید پرداخت ساخته می‌شود.', 'ultrafact' ), '', array( 'response' => 403 ) );
				}
				$binary = Agreement::binary( $order );
				$name   = 'ultrafact-contract-' . $order['public_number'] . '.pdf';
			} else {
				$binary = Invoice::binary( $order );
				$name   = 'ultrafact-invoice-' . $order['public_number'] . '.pdf';
			}
		} catch ( \Throwable $error ) {
			$this->discardBuffers();
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 500 ) );
		}

		$this->discardBuffers();

		$name = preg_replace( '/[^A-Za-z0-9._-]/', '', $name );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = 'ultrafact.pdf';
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $binary ) );
		echo $binary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
		exit;
	}

	/**
	 * Drop anything printed while the PDF was built, including PHP warnings.
	 */
	private function discardBuffers(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
	}

	/**
	 * Simple result screen after the gateway.
	 */
	private function result( string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'سفارش پیدا نشد.', 'ultrafact' ), '', array( 'response' => 404 ) );
		}

		$present = Quotes::present( $order );
		$status  = (string) $order['status'];
		$failure = (string) ( $order['pricing']['failure'] ?? '' );
		$title   = 'paid' === $status || 'deposit' === $status ? 'پرداخت ثبت شد' : ( 'failed' === $status ? 'پرداخت انجام نشد' : ( 'pending' === $status ? 'پرداخت در حال تأیید است' : 'وضعیت سفارش' ) );

		nocache_headers();
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html lang="fa" dir="rtl">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( $title ); ?></title>
			<link rel="stylesheet" href="<?php echo esc_url( ULTRAFACT_URL . 'assets/css/frontend.css?ver=' . ULTRAFACT_VERSION ); ?>">
		</head>
		<body class="uf-result-body">
			<main class="uf-result">
				<p class="uf-kicker">وبلبز</p>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p>شماره سفارش <?php echo esc_html( (string) $present['number'] ); ?></p>
				<?php if ( '' !== $failure && 'failed' === $status ) : ?>
					<p class="uf-error"><?php echo esc_html( $failure ); ?></p>
				<?php endif; ?>
				<?php if ( (int) ( $present['pricing']['paid_toman'] ?? 0 ) > 0 ) : ?>
					<p>مبلغ پرداخت‌شده: <?php echo esc_html( number_format( (int) $present['pricing']['paid_toman'] ) ); ?> تومان</p>
					<p>مانده: <?php echo esc_html( number_format( (int) ( $present['pricing']['remaining_toman'] ?? 0 ) ) ); ?> تومان</p>
				<?php endif; ?>
				<?php if ( ! empty( $present['pricing']['transaction_id'] ) ) : ?>
					<p>شماره پیگیری: <?php echo esc_html( (string) $present['pricing']['transaction_id'] ); ?></p>
				<?php endif; ?>
				<p class="uf-actions">
					<a class="uf-button" href="<?php echo esc_url( (string) $present['invoice_url'] ); ?>">دانلود فاکتور</a>
					<?php if ( '' !== $present['contract_url'] ) : ?>
						<a class="uf-button uf-button-ghost" href="<?php echo esc_url( (string) $present['contract_url'] ); ?>">دانلود قرارداد</a>
					<?php endif; ?>
				</p>
			</main>
		</body>
		</html>
		<?php
		exit;
	}
}
