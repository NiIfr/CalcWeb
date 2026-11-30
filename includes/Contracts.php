<?php
/**
 * Contract template matching and placeholders.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Picks a contract from the site-type answers and fills its placeholders.
 */
final class Contracts {

	/**
	 * First matching template, otherwise the default template.
	 *
	 * @param array<int,array<string,mixed>> $templates Stored templates.
	 * @param array<string,mixed>            $answers Form answers.
	 * @return array<string,mixed>|null
	 */
	public static function pick( array $templates, array $answers ): ?array {
		$default = null;

		foreach ( $templates as $template ) {
			if ( ! empty( $template['is_default'] ) ) {
				$default = $template;
				continue;
			}

			if ( self::matches( $template['rules'] ?? array(), $answers ) ) {
				return $template;
			}
		}

		return $default;
	}

	/**
	 * Placeholder values for one order. Text is escaped. The items table is HTML.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array<string,string>
	 */
	public static function variables( array $order ): array {
		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$customer = is_array( $order['customer'] ?? null ) ? $order['customer'] : array();
		$paid     = (int) ( $pricing['paid_toman'] ?? 0 );
		$total    = (int) ( $pricing['total_toman'] ?? 0 );
		$remain   = array_key_exists( 'remaining_toman', $pricing ) ? (int) $pricing['remaining_toman'] : $total;
		$tx       = trim( (string) ( $pricing['transaction_id'] ?? '' ) );
		$created  = strtotime( (string) ( $order['created_at'] ?? '' ) ) ?: time();

		return array(
			'customer_name'   => esc_html( (string) ( $customer['name'] ?? '' ) ),
			'phone'           => esc_html( (string) ( $customer['phone'] ?? '' ) ),
			'business'        => esc_html( (string) ( $customer['business'] ?? '' ) ),
			'items_table'     => self::itemsTable( $pricing ),
			'total_toman'     => esc_html( Digits::fa( Money::amount( $total ) ) ),
			'total_usd'       => esc_html( Digits::fa( Money::usd( (float) ( $pricing['total_usd'] ?? 0 ) ) ) ),
			'paid_toman'      => esc_html( Digits::fa( Money::amount( $paid ) ) ),
			'remaining_toman' => esc_html( Digits::fa( Money::amount( max( 0, $remain ) ) ) ),
			'transaction_id'  => esc_html( '' !== $tx ? $tx : 'پس از پرداخت ثبت می‌شود' ),
			'gateway'         => esc_html( (string) ( $pricing['gateway_label'] ?? Documents::gateway( (string) ( $pricing['gateway'] ?? '' ) ) ) ),
			'date'            => esc_html( Digits::fa( Jalali::format( $created ) ) ),
			'invoice_number'  => esc_html( (string) ( $order['public_number'] ?? '' ) ),
			'rate'            => esc_html( Digits::fa( Money::amount( (int) round( (float) ( $pricing['rate'] ?? 0 ) ) ) ) ),
		);
	}

	/**
	 * HTML table of priced lines.
	 *
	 * @param array<string,mixed> $pricing Pricing.
	 */
	public static function itemsTable( array $pricing ): string {
		$rows = '';
		foreach ( $pricing['lines'] ?? array() as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$rows .= '<tr><td>' . esc_html( (string) ( $line['label'] ?? '' ) ) . '</td><td>'
				. esc_html( Digits::fa( Money::usd( (float) ( $line['usd'] ?? 0 ) ) ) ) . '</td><td>'
				. esc_html( Digits::fa( Money::amount( (int) ( $line['toman'] ?? 0 ) ) ) ) . '</td></tr>';
		}

		if ( '' === $rows ) {
			$rows = '<tr><td colspan="3">قلمی انتخاب نشده است.</td></tr>';
		}

		return '<table><thead><tr><th>شرح</th><th>دلار</th><th>تومان</th></tr></thead><tbody>' . $rows . '</tbody></table>';
	}

	/**
	 * Replace placeholders. Values are already escaped by the caller except items_table.
	 *
	 * @param array<string,string> $vars Placeholder values.
	 */
	public static function fill( string $body, array $vars ): string {
		$replace = array();
		foreach ( $vars as $key => $value ) {
			$replace[ '{' . $key . '}' ] = (string) $value;
		}

		return strtr( $body, $replace );
	}

	/**
	 * Whether template rules match the answers.
	 *
	 * @param array<int,array<string,mixed>> $rules Rules.
	 * @param array<string,mixed>            $answers Answers.
	 */
	private static function matches( array $rules, array $answers ): bool {
		if ( array() === $rules ) {
			return false;
		}

		return Conditions::matches(
			array(
				'match'  => 'all',
				'groups' => array(
					array(
						'match' => 'all',
						'rules' => $rules,
					),
				),
			),
			$answers
		);
	}
}
