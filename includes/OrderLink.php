<?php
/**
 * The private address of one order.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * The calculator page and the order page stay on the plugin's own output.
 */
final class OrderLink {

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function url( array $order ): string {
		return add_query_arg( 'ultrafact_order', rawurlencode( (string) $order['token'] ), self::base( (int) Options::all()['order_page_id'] ) );
	}

	/**
	 * Page that holds [ultrafact id="…"].
	 */
	public static function form(): string {
		$page = (int) Options::all()['form_page_id'];
		if ( $page > 0 ) {
			$link = get_permalink( $page );
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Permalink of a configured page, otherwise the site root.
	 */
	private static function base( int $page ): string {
		if ( $page > 0 ) {
			$link = get_permalink( $page );
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}

		return home_url( '/' );
	}
}
