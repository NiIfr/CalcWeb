<?php
/**
 * Contract PDF.
 *
 * @package UltraFact
 */

namespace UltraFact\Pdf;

use UltraFact\Contracts;
use UltraFact\Documents;
use UltraFact\Store;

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
		return Engine::binary( self::html( $order ), Documents::watermark( (string) $order['status'] ), self::tempDir() );
	}

	/**
	 * Contract HTML for PDF or the pre-payment preview.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function html( array $order ): string {
		$template = Contracts::pick( Store::contracts(), $order['answers'] );
		$body     = $template ? Contracts::fill( (string) $template['body'], Contracts::variables( $order ) ) : '<p>قالب قراردادی پیدا نشد.</p>';
		$title    = $template ? (string) $template['title'] : 'قرارداد';

		return '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><style>'
			. 'body{font-family:vazirmatn,sans-serif;color:#1d1d1f;font-size:12px;line-height:1.8;}'
			. 'h1{color:#515070;font-size:20px;} .brand{color:#ff8f70;font-weight:bold;}'
			. 'table{width:100%;border-collapse:collapse;} th{background:#6f6aa3;color:#fff;padding:6px;text-align:right;} td{border-bottom:1px solid #e7e1f2;padding:6px;}'
			. '</style></head><body><div class="brand">وبلبز</div><h1>' . esc_html( $title ) . '</h1>' . $body . '</body></html>';
	}

	/**
	 * Preview HTML without the full document chrome, for the form.
	 *
	 * @param array<string,mixed> $order Order-like data.
	 */
	public static function preview( array $order ): string {
		$template = Contracts::pick( Store::contracts(), $order['answers'] );
		if ( ! $template ) {
			return '<p>قالب قراردادی پیدا نشد.</p>';
		}

		return '<h3>' . esc_html( (string) $template['title'] ) . '</h3>' . Contracts::fill( (string) $template['body'], Contracts::variables( $order ) );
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
