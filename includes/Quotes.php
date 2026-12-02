<?php
/**
 * Builds a priced order from a form submission.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Shared preparation for quotes, checkout, and consultation.
 */
final class Quotes {

	/**
	 * Load a published form, or a draft when an admin is previewing.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function form( int $id ) {
		$form = Store::findForm( $id );
		if ( ! $form ) {
			return new \WP_Error( 'ultrafact_form', 'فرم پیدا نشد.', array( 'status' => 404 ) );
		}

		if ( 'publish' !== $form['status'] && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'ultrafact_form', 'این فرم منتشر نشده است.', array( 'status' => 404 ) );
		}

		return $form;
	}

	/**
	 * Clean answers and price them.
	 *
	 * @param array<string,mixed> $raw Raw answers.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function prepare( int $form_id, array $raw, string $token, bool $validate ) {
		$form = self::form( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$answers  = Answers::sanitize( $form['schema'], $raw );
		$existing = '' !== $token ? Store::orderByToken( $token ) : null;
		if ( $existing && (int) $existing['form_id'] !== (int) $form['id'] ) {
			$existing = null;
		}
		if ( $existing && in_array( $existing['status'], array( 'paid', 'deposit' ), true ) ) {
			return new \WP_Error( 'ultrafact_closed', 'این سفارش قبلاً پرداخت شده است.', array( 'status' => 409 ) );
		}

		if ( $existing && ! empty( $existing['pricing']['rate'] ) ) {
			$pricing = Rates::locked( $form['schema'], $answers, $form['settings'], $existing['pricing'] );
		} else {
			$pricing = Rates::quote( $form['schema'], $answers, $form['settings'] );
		}

		if ( $validate ) {
			$errors = Pricer::validate( $form['schema'], $answers );
			if ( $errors ) {
				return new \WP_Error( 'ultrafact_fields', implode( ' ', $errors ), array( 'status' => 400 ) );
			}
		}

		return array(
			'form'     => $form,
			'answers'  => $answers,
			'customer' => Answers::customer( $form['schema'], $answers ),
			'pricing'  => $pricing,
			'order'    => $existing,
		);
	}

	/**
	 * Insert or update the order row.
	 *
	 * @param array<string,mixed> $prepared Prepared submission.
	 * @return array<string,mixed>
	 */
	public static function persist( array $prepared, string $status, string $mode, bool $accepted ): array {
		$pricing = is_array( $prepared['pricing'] ?? null ) ? $prepared['pricing'] : array();
		$phone   = Phone::local( (string) ( $prepared['customer']['phone'] ?? '' ) );
		$until   = (string) ( $prepared['order']['valid_until'] ?? ( $pricing['valid_until'] ?? '' ) );
		if ( '' === $until ) {
			$days  = max( 1, (int) Options::all()['validity_days'] );
			$zone  = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			$until = ( new \DateTimeImmutable( 'now', $zone ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d H:i:s' );
		}
		$pricing['valid_until'] = $until;

		$data = array(
			'status'            => $status,
			'payment_mode'      => $mode,
			'customer'          => $prepared['customer'],
			'answers'           => $prepared['answers'],
			'pricing'           => $pricing,
			'contract_accepted' => $accepted,
			'phone'             => $phone,
			'valid_until'       => $until,
		);

		if ( ! empty( $prepared['order']['id'] ) ) {
			Store::updateOrder( (int) $prepared['order']['id'], $data );
			$order = Store::findOrder( (int) $prepared['order']['id'] );
			return $order ?? array();
		}

		$id = Store::insertOrder(
			array_merge(
				$data,
				array(
					'form_id' => (int) $prepared['form']['id'],
					'token'   => bin2hex( random_bytes( 16 ) ),
				)
			)
		);

		return Store::findOrder( $id ) ?? array();
	}

	/**
	 * Public shape returned to the browser.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array<string,mixed>
	 */
	public static function present( array $order ): array {
		$state   = Documents::presentState( $order, Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) ) );
		$pricing = $state['pricing'];
		$status  = $state['status'];

		return array(
			'token'          => $order['token'],
			'number'         => $order['public_number'],
			'status'         => $status,
			'status_label'   => Documents::status( $status ),
			'pricing'        => self::publicPricing( $pricing ),
			'invoice_url'    => self::fileUrl( 'invoice', (string) $order['token'] ),
			'contract_url'   => in_array( $status, array( 'paid', 'deposit' ), true ) ? self::fileUrl( 'contract', (string) $order['token'] ) : '',
		);
	}

	/**
	 * Pricing the browser may show. Dollar amounts stay in the stored order.
	 *
	 * @param array<string,mixed> $pricing Stored pricing.
	 * @return array<string,mixed>
	 */
	public static function publicPricing( array $pricing ): array {
		$lines = array();

		foreach ( $pricing['lines'] ?? array() as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$lines[] = array(
				'label' => (string) ( $line['label'] ?? '' ),
				'toman' => (int) ( $line['toman'] ?? 0 ),
			);
		}

		$total = (int) ( $pricing['total_toman'] ?? 0 );

		return array(
			'lines'                 => $lines,
			'total_toman'           => $total,
			'deposit_toman'         => (int) ( $pricing['deposit_toman'] ?? 0 ),
			'balance_after_deposit' => (int) ( $pricing['balance_after_deposit'] ?? 0 ),
			'paid_toman'            => (int) ( $pricing['paid_toman'] ?? 0 ),
			'remaining_toman'       => (int) ( $pricing['remaining_toman'] ?? $total ),
			'transaction_id'        => (string) ( $pricing['transaction_id'] ?? '' ),
		);
	}

	/**
	 * Download URL for a PDF.
	 */
	public static function fileUrl( string $kind, string $token ): string {
		return add_query_arg(
			array(
				'ultrafact_file' => $kind,
				'token'          => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Stop noisy public requests from one address.
	 */
	public static function limited( string $bucket, int $limit ): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'local';
		$key = 'ultrafact_rl_' . md5( $bucket . '|' . $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return true;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return false;
	}
}
