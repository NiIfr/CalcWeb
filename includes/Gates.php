<?php
/**
 * Stored phone codes, sessions, and one-time messages.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Rows for the order link. Callers check each write.
 */
final class Gates {

	/**
	 * @param array<string,mixed> $data Gate values.
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			Store::table( 'gates' ),
			array(
				'order_id'    => (int) ( $data['order_id'] ?? 0 ),
				'kind'        => (string) ( $data['kind'] ?? '' ),
				'secret_hash' => (string) ( $data['secret_hash'] ?? '' ),
				'expires_at'  => (string) ( $data['expires_at'] ?? '' ),
				'attempts'    => (int) ( $data['attempts'] ?? 0 ),
				'created_at'  => Store::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function latest( int $order_id, string $kind ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . Store::table( 'gates' ) . ' WHERE order_id = %d AND kind = %s ORDER BY id DESC LIMIT 1',
				$order_id,
				$kind
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	public static function attempts( int $id, int $attempts ): bool {
		global $wpdb;
		$updated = $wpdb->update(
			Store::table( 'gates' ),
			array( 'attempts' => $attempts ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
		return DbTransaction::oneRow( $updated );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function message( string $event_key ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Store::table( 'messages' ) . ' WHERE event_key = %s', $event_key ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Insert a message once. A repeated event key does not create another row.
	 *
	 * @param array<string,mixed> $data Message values.
	 */
	public static function claimMessage( array $data ): bool {
		global $wpdb;
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . Store::table( 'messages' ) . ' (order_id, event_key, phone, body, status, error, created_at, updated_at) VALUES (%d, %s, %s, %s, %s, %s, %s, %s)',
				(int) ( $data['order_id'] ?? 0 ),
				(string) ( $data['event_key'] ?? '' ),
				(string) ( $data['phone'] ?? '' ),
				(string) ( $data['body'] ?? '' ),
				'pending',
				'',
				Store::now(),
				Store::now()
			)
		);
		return false !== $inserted && (int) $inserted > 0;
	}

	public static function finishMessage( string $event_key, string $status, string $error ): bool {
		global $wpdb;
		$updated = $wpdb->update(
			Store::table( 'messages' ),
			array(
				'status'     => $status,
				'error'      => $error,
				'updated_at' => Store::now(),
			),
			array( 'event_key' => $event_key ),
			array( '%s', '%s', '%s' ),
			array( '%s' )
		);
		return DbTransaction::oneRow( $updated );
	}
}
