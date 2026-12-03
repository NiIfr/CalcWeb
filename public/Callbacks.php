<?php
/**
 * Gateway returns, the result page, and PDF downloads.
 *
 * @package UltraFact
 */

namespace UltraFact\Frontend;

use UltraFact\Access;
use UltraFact\Options;
use UltraFact\OrderLink;
use UltraFact\Payments\Checkout;
use UltraFact\Pdf\Agreement;
use UltraFact\Pdf\Invoice;
use UltraFact\Pdf\Receipt;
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

		if ( isset( $_REQUEST['ultrafact_order'] ) ) {
			$this->orderPage( sanitize_text_field( wp_unslash( $_REQUEST['ultrafact_order'] ) ) );
		}
	}

	/**
	 * Order link. A configured page lets the theme print the same markup.
	 */
	private function orderPage( string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'سفارش پیدا نشد.', 'ultrafact' ), '', array( 'response' => 404 ) );
		}

		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		$error = '';
		if ( isset( $_POST['ultrafact_code'] ) ) {
			$checked = Access::verify( $order, sanitize_text_field( wp_unslash( $_POST['ultrafact_code'] ) ) );
			if ( ! $checked['ok'] ) {
				$error = (string) $checked['error'];
			}
		}
		if ( isset( $_POST['ultrafact_start'] ) && Access::allows( $order ) ) {
			$mode   = sanitize_key( wp_unslash( $_POST['ultrafact_start'] ) );
			$result = Checkout::begin( $order, $mode );
			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
			} else {
				wp_safe_redirect( $result['redirect'] );
				exit;
			}
		}
		OrderPage::remember( $order, $error );

		$page = (int) Options::all()['order_page_id'];
		if ( $page > 0 ) {
			if ( ! is_page( $page ) ) {
				$link = get_permalink( $page );
				if ( is_string( $link ) && '' !== $link ) {
					wp_safe_redirect( add_query_arg( 'ultrafact_order', rawurlencode( $token ), $link ) );
					exit;
				}
			}
			return;
		}

		$this->paint( OrderPage::render( $order, $error ) );
	}

	/**
	 * Print plugin markup inside the theme so the theme font and header stay.
	 */
	private function paint( string $body ): void {
		if ( ! wp_style_is( 'ultrafact', 'registered' ) ) {
			wp_register_style( 'ultrafact', ULTRAFACT_URL . 'assets/css/frontend.css', array(), ULTRAFACT_VERSION );
		}
		wp_enqueue_style( 'ultrafact' );
		nocache_headers();
		status_header( 200 );
		header( 'Cache-Control: private, no-store' );

		if ( locate_template( 'header.php' ) ) {
			get_header();
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
			get_footer();
			exit;
		}

		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?> dir="rtl">
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body <?php body_class(); ?>>
			<?php wp_body_open(); ?>
			<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Stream a PDF.
	 */
	private function file( string $kind, string $token ): void {
		$order = Store::orderByToken( $token );
		if ( ! $order ) {
			wp_die( esc_html__( 'فایل پیدا نشد.', 'ultrafact' ), '', array( 'response' => 404 ) );
		}
		if ( ! Access::allows( $order ) ) {
			wp_safe_redirect( OrderLink::url( $order ) );
			exit;
		}
		nocache_headers();

		ob_start();

		try {
			if ( 'receipt' === $kind ) {
				$payment_id = isset( $_GET['payment'] ) ? (int) $_GET['payment'] : 0;
				$payment    = null;
				foreach ( Store::paymentsForOrder( (int) $order['id'] ) as $row ) {
					if ( (int) $row['id'] === $payment_id && 'verified' === (string) $row['status'] ) {
						$payment = $row;
					}
				}
				if ( ! is_array( $payment ) ) {
					$this->discardBuffers();
					wp_die( esc_html__( 'رسید این تراکنش پیدا نشد.', 'ultrafact' ), '', array( 'response' => 404 ) );
				}
				$binary = Receipt::binary( $order, $payment );
				$name   = 'ultrafact-receipt-' . $order['public_number'] . '-' . $payment_id . '.pdf';
			} elseif ( 'contract' === $kind ) {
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
		header( 'Cache-Control: private, no-store' );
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

		ob_start();
		?>
		<main class="uf-result" dir="rtl">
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
		<?php
		$this->paint( (string) ob_get_clean() );
	}
}
