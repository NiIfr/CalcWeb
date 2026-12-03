<?php
/**
 * Contract PDF.
 *
 * @package UltraFact
 */

namespace UltraFact\Pdf;

use UltraFact\Contracts;
use UltraFact\Documents;
use UltraFact\Options;
use UltraFact\Store;
use UltraFact\ThemeFont;

defined( 'ABSPATH' ) || exit;

/**
 * Fills the matching contract template and renders it.
 */
final class Agreement {

	/**
	 * PDF bytes. Empty when the order is not paid.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function binary( array $order ): string {
		$state = Documents::presentState( $order, Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) ) );
		return Engine::binary( self::html( $order ), Documents::watermark( $state['status'] ), self::tempDir() );
	}

	/**
	 * Contract HTML for PDF or the pre-payment preview.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function html( array $order ): string {
		$state            = Documents::presentState( $order, Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) ) );
		$order['status']  = $state['status'];
		$order['pricing'] = $state['pricing'];
		$template         = Contracts::pick( Store::contracts(), $order['answers'] );
		$body     = $template ? Contracts::fill( (string) $template['body'], Contracts::variables( $order ) ) : '<p>قالب قراردادی پیدا نشد.</p>';
		$body     = Contracts::withoutDollar( $body );
		$company  = (string) ( Options::all()['company_name'] ?? 'وبلبز' );
		$body    .= Contracts::closing( $order, $company );
		$title    = $template ? (string) $template['title'] : 'قرارداد';

		return '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><style>'
			. 'body{font-family:' . ThemeFont::cssName() . ',sans-serif;color:#1d1d1f;font-size:12px;line-height:1.9;}'
			. 'h1,h2{color:#515070;} h1{font-size:20px;} h2{font-size:15px;margin-top:18px;}'
			. '.brand{color:#ff8f70;font-weight:bold;}'
			. 'table{width:100%;border-collapse:collapse;} th{background:#6f6aa3;color:#fff;padding:6px;text-align:right;} td{border-bottom:1px solid #e7e1f2;padding:6px;vertical-align:top;}'
			. '.signs td{width:50%;border:1px solid #e7e1f2;padding:12px;}'
			. '.sign-box{height:72px;margin-top:28px;border-bottom:1px solid #515070;}'
			. '</style></head><body><div class="brand">وبلبز</div><h1>' . esc_html( $title ) . '</h1>' . $body . '</body></html>';
	}

	/**
	 * Preview HTML without the full document chrome, for the form.
	 *
	 * @param array<string,mixed> $order Order-like data.
	 */
	public static function preview( array $order ): string {
		$mode = (string) ( $order['payment_mode'] ?? '' );
		return Contracts::withoutDollar( Contracts::customerSummary( $order, $mode ) );
	}

	/**
	 * Temp directory shared with invoices.
	 */
	private static function tempDir(): string {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['error'] ) ) {
			return trailingslashit( $uploads['basedir'] ) . 'ultrafact/tmp';
		}
		return sys_get_temp_dir();
	}
}
