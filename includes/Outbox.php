<?php
/**
 * Delivery queue for the employer CRM.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Payment recording does not wait for this queue. A missing API stays visible.
 */
final class Outbox {

	/**
	 * Queue the case or a later note. A second pass inserts nothing new.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function sync( array $order ): void {
		$payments = Store::paymentsForOrder( (int) ( $order['id'] ?? 0 ) );
		$case     = self::find( Delivery::caseKey( $order ) );
		$opening  = 0;
		if ( is_array( $case ) ) {
			$stored  = json_decode( (string) $case['payload_json'], true );
			$opening = is_array( $stored ) ? (int) ( $stored['opening_payment_id'] ?? 0 ) : 0;
		}

		foreach ( Delivery::events( $order, $payments, is_array( $case ), $opening ) as $event ) {
			if ( is_array( self::find( $event['key'] ) ) ) {
				continue;
			}
			$subject  = $order;
			$included = $payments;
			if ( 'case' === $event['kind'] && Delivery::mainId( $order ) !== (int) $order['id'] ) {
				$parent = Store::findOrder( Delivery::mainId( $order ) );
				if ( is_array( $parent ) ) {
					$subject  = $parent;
					$included = Store::paymentsForOrder( (int) $parent['id'] );
				}
			}
			self::insert( $subject, $event['key'], $event['kind'], Delivery::payload( $subject, $included, $event['payment_id'] ) );
		}
	}

	/**
	 * Orders that already have a verified payment but lost the queue write.
	 */
	public static function catchUp(): void {
		foreach ( Store::orders( 500 ) as $order ) {
			self::sync( $order );
		}
	}

	/**
	 * Try pending rows again. Without an API contract they stay pending.
	 */
	public static function push(): void {
		foreach ( self::pending() as $row ) {
			self::mark( (int) $row['id'], 'pending', Delivery::MISSING_API, (int) $row['attempts'] + 1 );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function unresolved(): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			'SELECT * FROM ' . self::table() . " WHERE status <> 'sent' ORDER BY id DESC LIMIT 100",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param array<string,mixed> $order Order.
	 * @param array<string,mixed> $payload Payload.
	 */
	private static function insert( array $order, string $key, string $kind, array $payload ): bool {
		global $wpdb;

		$now = Store::now();
		$ok  = $wpdb->insert(
			self::table(),
			array(
				'order_id'     => Delivery::mainId( $order ),
				'event_key'    => $key,
				'kind'         => $kind,
				'payload_json' => wp_json_encode( $payload ),
				'status'       => 'pending',
				'attempts'     => 0,
				'last_error'   => '',
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);

		return false !== $ok;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function find( string $key ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE event_key = %s', $key ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function pending(): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			'SELECT * FROM ' . self::table() . " WHERE status = 'pending' ORDER BY id ASC LIMIT 100",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	private static function mark( int $id, string $status, string $error, int $attempts ): void {
		global $wpdb;

		$wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'last_error' => $error,
				'attempts'   => $attempts,
				'updated_at' => Store::now(),
			),
			array( 'id' => $id )
		);
	}

	private static function table(): string {
		return Store::table( 'outbox' );
	}
}
