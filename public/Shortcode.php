<?php
/**
 * Public shortcode.
 *
 * @package UltraFact
 */

namespace UltraFact\Frontend;

use UltraFact\Options;
use UltraFact\Quotes;
use UltraFact\Rates;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Renders [ultrafact id="1"].
 */
final class Shortcode {

	/**
	 * Register the shortcode and assets.
	 */
	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'registerAssets' ) );
		add_shortcode( 'ultrafact', array( $this, 'render' ) );
		add_shortcode( 'ultrafact_order', array( OrderPage::class, 'shortcode' ) );
	}

	/**
	 * Register assets without printing them on every page.
	 */
	public function registerAssets(): void {
		wp_register_style( 'ultrafact', ULTRAFACT_URL . 'assets/css/frontend.css', array(), ULTRAFACT_VERSION );
		wp_register_script( 'ultrafact-form', ULTRAFACT_URL . 'assets/js/frontend.js', array(), ULTRAFACT_VERSION, true );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array<string,string>|string $atts Attributes.
	 */
	public function render( $atts ): string {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}

		$atts = shortcode_atts( array( 'id' => '0' ), is_array( $atts ) ? $atts : array(), 'ultrafact' );
		$id   = (int) $atts['id'];

		if ( $id < 1 ) {
			foreach ( Store::forms() as $form ) {
				if ( 'publish' === $form['status'] ) {
					$id = (int) $form['id'];
					break;
				}
			}
		}

		$loaded = Quotes::form( $id );
		if ( is_wp_error( $loaded ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="uf-error">' . esc_html( $loaded->get_error_message() ) . '</p>' : '';
		}

		wp_enqueue_style( 'ultrafact' );
		wp_enqueue_script( 'ultrafact-form' );
		wp_localize_script(
			'ultrafact-form',
			'UltraFactForm',
			array(
				'formId'       => (int) $loaded['id'],
				'schema'       => $loaded['schema'],
				'settings'     => $loaded['settings'],
				'rest'         => esc_url_raw( rest_url( 'ultrafact/v1/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'consultation' => ! empty( $loaded['settings']['consultation'] ),
				'gateways'     => array(
					'zarinpal' => Options::gatewayReady( 'zarinpal' ),
					'snapp'    => Options::gatewayReady( 'snapp' ),
					'digipay'  => Options::gatewayReady( 'digipay' ),
				),
				'pricing'      => Rates::quote( $loaded['schema'], array(), $loaded['settings'] ),
			)
		);

		return Form::html( $loaded );
	}
}
