<?php
/**
 * A later proforma that points at the original order.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * The child has its own amount and link. The parent pricing is not rewritten.
 */
final class Supplement {

	/**
	 * @param array<string,mixed> $parent Main order.
	 * @return array{parent:array<string,mixed>,pricing:array<string,mixed>}
	 */
	public static function pricing( array $parent, string $label, int $toman ): array {
		$parent_pricing = is_array( $parent['pricing'] ?? null ) ? $parent['pricing'] : array();
		$label          = '' !== trim( $label ) ? trim( $label ) : 'امکانات اضافه';

		return array(
			'parent'  => $parent,
			'pricing' => array(
				'lines'                 => array(
					array(
						'label' => $label,
						'toman' => $toman,
					),
				),
				'total_toman'           => $toman,
				'deposit_toman'         => 0,
				'balance_after_deposit' => $toman,
				'rate'                  => (float) ( $parent_pricing['rate'] ?? 0 ),
				'parent_id'             => (int) ( $parent['id'] ?? 0 ),
				'parent_number'         => (string) ( $parent['public_number'] ?? '' ),
			),
		);
	}
}
