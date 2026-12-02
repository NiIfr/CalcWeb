<?php
/**
 * Custom tables.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes forms, orders, payments, contracts, and consultations.
 */
final class Store {

	/**
	 * Current site time in MySQL format.
	 */
	public static function now(): string {
		return current_time( 'mysql' );
	}

	/**
	 * Prefixed table name.
	 */
	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'ultrafact_' . $name;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function forms(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'forms' ) . ' ORDER BY id DESC', ARRAY_A );
		return array_map( array( self::class, 'form' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findForm( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'forms' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return is_array( $row ) ? self::form( $row ) : null;
	}

	/**
	 * Insert or update a form. Pass 0 to insert.
	 *
	 * @param array<string,mixed> $schema Schema.
	 * @param array<string,mixed> $settings Settings.
	 */
	public static function saveForm( int $id, string $title, string $status, array $schema, array $settings ): int {
		global $wpdb;

		$row = array(
			'title'         => $title,
			'status'        => 'publish' === $status ? 'publish' : 'draft',
			'schema_json'   => wp_json_encode( $schema ),
			'settings_json' => wp_json_encode( $settings ),
			'updated_at'    => self::now(),
		);

		if ( $id > 0 ) {
			$wpdb->update( self::table( 'forms' ), $row, array( 'id' => $id ) );
			return $id;
		}

		$row['created_at'] = self::now();
		$wpdb->insert( self::table( 'forms' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function deleteForm( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table( 'forms' ), array( 'id' => $id ) );
	}

	public static function countForms(): int {
		return self::count( 'forms' );
	}

	/**
	 * @param array<string,mixed> $data Column values.
	 */
	public static function insertOrder( array $data ): int {
		global $wpdb;

		$wpdb->insert(
			self::table( 'orders' ),
			array(
				'form_id'           => (int) ( $data['form_id'] ?? 0 ),
				'public_number'     => '',
				'token'             => (string) ( $data['token'] ?? '' ),
				'status'            => (string) ( $data['status'] ?? 'quote' ),
				'payment_mode'      => (string) ( $data['payment_mode'] ?? '' ),
				'parent_id'         => (int) ( $data['parent_id'] ?? 0 ),
				'phone'             => (string) ( $data['phone'] ?? '' ),
				'valid_until'       => (string) ( $data['valid_until'] ?? '' ),
				'customer_json'     => wp_json_encode( $data['customer'] ?? array() ),
				'answers_json'      => wp_json_encode( $data['answers'] ?? array() ),
				'pricing_json'      => wp_json_encode( $data['pricing'] ?? array() ),
				'contract_accepted' => empty( $data['contract_accepted'] ) ? 0 : 1,
				'created_at'        => self::now(),
				'updated_at'        => self::now(),
			)
		);

		$id = (int) $wpdb->insert_id;
		$year = (int) substr( Jalali::format( time() ), 0, 4 );
		$wpdb->update(
			self::table( 'orders' ),
			array( 'public_number' => sprintf( 'UF-%d-%05d', $year, $id ) ),
			array( 'id' => $id )
		);

		return $id;
	}

	/**
	 * @param array<string,mixed> $data Column values. JSON keys may be arrays.
	 * @return int|false Rows changed, or false when the statement fails.
	 */
	public static function updateOrder( int $id, array $data ) {
		global $wpdb;

		$row = array( 'updated_at' => self::now() );
		foreach ( array( 'status', 'payment_mode', 'public_number', 'phone', 'valid_until' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = (string) $data[ $key ];
			}
		}
		if ( array_key_exists( 'parent_id', $data ) ) {
			$row['parent_id'] = (int) $data['parent_id'];
		}
		if ( array_key_exists( 'contract_accepted', $data ) ) {
			$row['contract_accepted'] = empty( $data['contract_accepted'] ) ? 0 : 1;
		}
		foreach ( array( 'customer' => 'customer_json', 'answers' => 'answers_json', 'pricing' => 'pricing_json' ) as $from => $column ) {
			if ( array_key_exists( $from, $data ) ) {
				$row[ $column ] = wp_json_encode( $data[ $from ] );
			}
		}

		return $wpdb->update( self::table( 'orders' ), $row, array( 'id' => $id ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findOrder( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'orders' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return is_array( $row ) ? self::order( $row ) : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function orderByToken( string $token ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'orders' ) . ' WHERE token = %s', $token ), ARRAY_A );
		return is_array( $row ) ? self::order( $row ) : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function orders( int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'orders' ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A );
		return array_map( array( self::class, 'order' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * @return array<string,int>
	 */
	public static function orderCounts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT status, COUNT(*) AS total FROM ' . self::table( 'orders' ) . ' GROUP BY status', ARRAY_A );
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * @param array<string,mixed> $data Payment values.
	 */
	public static function insertPayment( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			self::table( 'payments' ),
			array(
				'order_id'       => (int) ( $data['order_id'] ?? 0 ),
				'gateway'        => (string) ( $data['gateway'] ?? '' ),
				'mode'           => (string) ( $data['mode'] ?? '' ),
				'amount_toman'   => (int) ( $data['amount_toman'] ?? 0 ),
				'amount_rial'    => (int) ( $data['amount_rial'] ?? 0 ),
				'verified_toman' => (int) ( $data['verified_toman'] ?? 0 ),
				'authority'      => (string) ( $data['authority'] ?? '' ),
				'ref_id'         => (string) ( $data['ref_id'] ?? '' ),
				'status'         => (string) ( $data['status'] ?? 'pending' ),
				'raw_json'       => wp_json_encode( $data['raw'] ?? array() ),
				'created_at'     => self::now(),
				'updated_at'     => self::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $data Payment values.
	 * @return int|false Rows changed, or false when the statement fails.
	 */
	public static function updatePayment( int $id, array $data ) {
		global $wpdb;
		$row = array( 'updated_at' => self::now() );
		foreach ( array( 'authority', 'ref_id', 'status', 'gateway', 'mode' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = (string) $data[ $key ];
			}
		}
		foreach ( array( 'amount_toman', 'amount_rial', 'verified_toman' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = (int) $data[ $key ];
			}
		}
		if ( array_key_exists( 'raw', $data ) ) {
			$row['raw_json'] = wp_json_encode( $data['raw'] );
		}
		return $wpdb->update( self::table( 'payments' ), $row, array( 'id' => $id ) );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function paymentsForOrder( int $order_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::table( 'payments' ) . ' WHERE order_id = %d ORDER BY id ASC', $order_id ),
			ARRAY_A
		);
		return array_map( array( self::class, 'payment' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findPayment( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'payments' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return is_array( $row ) ? self::payment( $row ) : null;
	}

	/**
	 * Move an open attempt to verifying. One caller wins.
	 */
	public static function claimPayment( int $id ): bool {
		global $wpdb;

		$now     = self::now();
		$zone    = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$stale   = ( new \DateTimeImmutable( '@' . ( time() - 90 ) ) )->setTimezone( $zone )->format( 'Y-m-d H:i:s' );
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table( 'payments' ) . " SET status = 'verifying', updated_at = %s WHERE id = %d AND ( status IN ('pending','failed','review','reconcile') OR ( status = 'verifying' AND updated_at < %s ) )",
				$now,
				$id,
				$stale
			)
		);

		return DbTransaction::oneRow( $updated );
	}

	/**
	 * Keep a gateway confirmation that could not be saved, so the next return can retry it.
	 *
	 * @param array<string,mixed> $raw Gateway result.
	 */
	public static function markReconcile( int $id, array $raw ): bool {
		global $wpdb;

		$updated = $wpdb->update(
			self::table( 'payments' ),
			array(
				'status'     => 'reconcile',
				'raw_json'   => wp_json_encode( $raw ),
				'updated_at' => self::now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return DbTransaction::oneRow( $updated );
	}

	/**
	 * Write the payment rows and the order inside one database transaction.
	 *
	 * @param array<int,array<string,mixed>> $payment_patches Patches keyed by payment id.
	 * @param array<string,mixed>|null       $order_patch Order columns, or null to leave the order.
	 * @return bool False when any statement fails and the transaction is rolled back.
	 */
	public static function commitSettlement( array $payment_patches, int $order_id, ?array $order_patch ): bool {
		global $wpdb;

		$steps = array();
		foreach ( $payment_patches as $id => $patch ) {
			if ( ! is_array( $patch ) ) {
				continue;
			}
			$payment_id = (int) $id;
			$steps[]    = static function () use ( $payment_id, $patch ) {
				return DbTransaction::oneRow( self::updatePayment( $payment_id, $patch ) );
			};
		}
		if ( $order_id > 0 && is_array( $order_patch ) ) {
			$steps[] = static function () use ( $order_id, $order_patch ) {
				return DbTransaction::oneRow( self::updateOrder( $order_id, $order_patch ) );
			};
		}

		return DbTransaction::run(
			static function () use ( $wpdb ) {
				return $wpdb->query( 'START TRANSACTION' );
			},
			$steps,
			static function () use ( $wpdb ) {
				return $wpdb->query( 'COMMIT' );
			},
			static function () use ( $wpdb ) {
				return $wpdb->query( 'ROLLBACK' );
			}
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function latestPayment( int $order_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table( 'payments' ) . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', $order_id ),
			ARRAY_A
		);
		return is_array( $row ) ? self::payment( $row ) : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function contracts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'contracts' ) . ' ORDER BY is_default ASC, id ASC', ARRAY_A );
		return array_map( array( self::class, 'contract' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function findContract( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'contracts' ) . ' WHERE id = %d', $id ), ARRAY_A );
		return is_array( $row ) ? self::contract( $row ) : null;
	}

	/**
	 * @param array<int,array<string,mixed>> $rules Rules.
	 */
	public static function saveContract( int $id, string $title, string $body, array $rules, bool $is_default ): int {
		global $wpdb;

		if ( $is_default ) {
			$wpdb->query( 'UPDATE ' . self::table( 'contracts' ) . ' SET is_default = 0' );
		}

		$row = array(
			'title'      => $title,
			'body'       => $body,
			'rules_json' => wp_json_encode( array_values( $rules ) ),
			'is_default' => $is_default ? 1 : 0,
			'updated_at' => self::now(),
		);

		if ( $id > 0 ) {
			$wpdb->update( self::table( 'contracts' ), $row, array( 'id' => $id ) );
			return $id;
		}

		$row['created_at'] = self::now();
		$wpdb->insert( self::table( 'contracts' ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function deleteContract( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table( 'contracts' ), array( 'id' => $id ) );
	}

	public static function countContracts(): int {
		return self::count( 'contracts' );
	}

	/**
	 * @param array<string,mixed> $data Consultation values.
	 */
	public static function insertConsult( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			self::table( 'consultations' ),
			array(
				'form_id'     => (int) ( $data['form_id'] ?? 0 ),
				'name'        => (string) ( $data['name'] ?? '' ),
				'phone'       => (string) ( $data['phone'] ?? '' ),
				'summary'     => (string) ( $data['summary'] ?? '' ),
				'answers_json'=> wp_json_encode( $data['answers'] ?? array() ),
				'sms_status'  => (string) ( $data['sms_status'] ?? 'pending' ),
				'sms_error'   => (string) ( $data['sms_error'] ?? '' ),
				'created_at'  => self::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $data Columns.
	 */
	public static function updateConsult( int $id, array $data ): void {
		global $wpdb;
		$row = array();
		foreach ( array( 'sms_status', 'sms_error', 'summary' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = (string) $data[ $key ];
			}
		}
		if ( $row ) {
			$wpdb->update( self::table( 'consultations' ), $row, array( 'id' => $id ) );
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function consults( int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'consultations' ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A );
		$items = array();
		foreach ( (array) $rows as $row ) {
			$row['answers'] = json_decode( (string) $row['answers_json'], true ) ?: array();
			$items[] = $row;
		}
		return $items;
	}

	public static function countConsults(): int {
		return self::count( 'consultations' );
	}

	/**
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function form( array $row ): array {
		$schema = json_decode( (string) $row['schema_json'], true );
		$settings = json_decode( (string) $row['settings_json'], true );

		return array(
			'id'         => (int) $row['id'],
			'title'      => (string) $row['title'],
			'status'     => (string) $row['status'],
			'schema'     => is_array( $schema ) ? $schema : Defaults::schema(),
			'settings'   => is_array( $settings ) ? $settings : Defaults::settings(),
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
		);
	}

	/**
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function order( array $row ): array {
		return array(
			'id'                => (int) $row['id'],
			'form_id'           => (int) $row['form_id'],
			'public_number'     => (string) $row['public_number'],
			'token'             => (string) $row['token'],
			'status'            => (string) $row['status'],
			'payment_mode'      => (string) $row['payment_mode'],
			'parent_id'         => (int) ( $row['parent_id'] ?? 0 ),
			'phone'             => (string) ( $row['phone'] ?? '' ),
			'valid_until'       => (string) ( $row['valid_until'] ?? '' ),
			'customer'          => json_decode( (string) $row['customer_json'], true ) ?: array(),
			'answers'           => json_decode( (string) $row['answers_json'], true ) ?: array(),
			'pricing'           => json_decode( (string) $row['pricing_json'], true ) ?: array(),
			'contract_accepted' => (int) $row['contract_accepted'],
			'created_at'        => (string) $row['created_at'],
			'updated_at'        => (string) $row['updated_at'],
		);
	}

	/**
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function payment( array $row ): array {
		return array(
			'id'             => (int) $row['id'],
			'order_id'       => (int) $row['order_id'],
			'gateway'        => (string) $row['gateway'],
			'mode'           => (string) $row['mode'],
			'amount_toman'   => (int) $row['amount_toman'],
			'amount_rial'    => (int) $row['amount_rial'],
			'verified_toman' => (int) $row['verified_toman'],
			'authority'      => (string) $row['authority'],
			'ref_id'         => (string) $row['ref_id'],
			'status'         => (string) $row['status'],
			'raw'            => json_decode( (string) $row['raw_json'], true ) ?: array(),
			'created_at'     => (string) $row['created_at'],
			'updated_at'     => (string) $row['updated_at'],
		);
	}

	/**
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function contract( array $row ): array {
		$rules = json_decode( (string) $row['rules_json'], true );

		return array(
			'id'         => (int) $row['id'],
			'title'      => (string) $row['title'],
			'body'       => (string) $row['body'],
			'rules'      => is_array( $rules ) ? $rules : array(),
			'is_default' => (int) $row['is_default'],
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
		);
	}

	private static function count( string $name ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table( $name ) );
	}
}
