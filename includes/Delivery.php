<?php
/**
 * What one verified payment should tell the employer CRM.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * The case key is the main order id, so a repeat does not open another case.
 */
final class Delivery {

	public const TASK = 'تماس اولیه و نیازسنجی';

	public const MISSING_API = 'قرارداد API و روش احراز هویت CRM در مستندات این مخزن نیست.';

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function mainId( array $order ): int {
		$parent = (int) ( $order['parent_id'] ?? 0 );
		return $parent > 0 ? $parent : (int) ( $order['id'] ?? 0 );
	}

	/**
	 * @param array<string,mixed> $order Order.
	 */
	public static function caseKey( array $order ): string {
		return 'crm_case:' . self::mainId( $order );
	}

	/**
	 * @param array<string,mixed> $payment Payment.
	 */
	public static function noteKey( array $payment ): string {
		return 'crm_note:' . (int) ( $payment['id'] ?? 0 );
	}

	/**
	 * Events still missing for this order. The first payment of the main order opens the case.
	 *
	 * @param array<string,mixed>              $order Order.
	 * @param array<int,array<string,mixed>>   $payments Payments.
	 * @return array<int,array{key:string,kind:string,payment_id:int}>
	 */
	public static function events( array $order, array $payments, bool $case_exists, int $opening_id ): array {
		$events   = array();
		$verified = array();
		foreach ( $payments as $payment ) {
			if ( self::effective( $payment ) ) {
				$verified[] = $payment;
			}
		}
		usort(
			$verified,
			static function ( array $left, array $right ): int {
				return (int) $left['id'] <=> (int) $right['id'];
			}
		);

		$is_main = self::mainId( $order ) === (int) ( $order['id'] ?? 0 );
		if ( ! $case_exists && $is_main && isset( $verified[0] ) ) {
			$opening_id = (int) $verified[0]['id'];
			$events[]   = array(
				'key'        => self::caseKey( $order ),
				'kind'       => 'case',
				'payment_id' => $opening_id,
			);
		} elseif ( ! $case_exists && ! $is_main && $verified ) {
			$events[] = array(
				'key'        => self::caseKey( $order ),
				'kind'       => 'case',
				'payment_id' => 0,
			);
		}

		foreach ( $verified as $payment ) {
			if ( (int) $payment['id'] === $opening_id ) {
				continue;
			}
			$events[] = array(
				'key'        => self::noteKey( $payment ),
				'kind'       => 'note',
				'payment_id' => (int) $payment['id'],
			);
		}

		return $events;
	}

	/**
	 * @param array<string,mixed>            $order Order.
	 * @param array<int,array<string,mixed>> $payments Payments.
	 * @return array<string,mixed>
	 */
	public static function payload( array $order, array $payments, int $opening_id ): array {
		$customer = is_array( $order['customer'] ?? null ) ? $order['customer'] : array();
		$answers  = is_array( $order['answers'] ?? null ) ? $order['answers'] : array();
		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$paid     = 0;
		foreach ( $payments as $payment ) {
			if ( self::effective( $payment ) ) {
				$paid += (int) $payment['verified_toman'];
			}
		}
		$agreed = (int) ( $pricing['total_toman'] ?? 0 );

		return array(
			'order_id'            => self::mainId( $order ),
			'case_key'            => self::caseKey( $order ),
			'opening_payment_id'  => $opening_id,
			'name'                => (string) ( $customer['name'] ?? '' ),
			'phone'               => (string) ( $order['phone'] ?? ( $customer['phone'] ?? '' ) ),
			'project'             => (string) ( $answers['site_type'] ?? '' ),
			'features'            => $answers,
			'task'                => self::TASK,
			'payment'             => array(
				'agreed_toman'    => $agreed,
				'paid_toman'      => $paid,
				'remaining_toman' => max( 0, $agreed - $paid ),
			),
		);
	}

	/**
	 * @param array<string,mixed> $payment Payment.
	 */
	public static function effective( array $payment ): bool {
		return 'verified' === (string) ( $payment['status'] ?? '' )
			&& (int) ( $payment['verified_toman'] ?? 0 ) > 0
			&& (int) ( $payment['verified_toman'] ?? 0 ) === (int) ( $payment['amount_toman'] ?? 0 );
	}
}
