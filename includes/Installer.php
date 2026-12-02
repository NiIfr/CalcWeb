<?php
/**
 * Database installation and seed data.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables and the starter form the first time the plugin runs.
 */
final class Installer {

	public const DB_VERSION = '5';

	/**
	 * Install when the stored schema version is older.
	 */
	public static function maybe(): void {
		if ( get_option( 'ultrafact_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create tables and seed empty installs.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$forms = Store::table( 'forms' );
		$orders = Store::table( 'orders' );
		$payments = Store::table( 'payments' );
		$contracts = Store::table( 'contracts' );
		$consults = Store::table( 'consultations' );
		$gates    = Store::table( 'gates' );
		$messages = Store::table( 'messages' );
		$outbox   = Store::table( 'outbox' );

		dbDelta(
			"CREATE TABLE {$forms} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				title varchar(190) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'draft',
				schema_json longtext NULL,
				settings_json longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$orders} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form_id bigint(20) unsigned NOT NULL DEFAULT 0,
				public_number varchar(32) NOT NULL DEFAULT '',
				token varchar(64) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'quote',
				payment_mode varchar(20) NOT NULL DEFAULT '',
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				phone varchar(32) NOT NULL DEFAULT '',
				valid_until varchar(19) NOT NULL DEFAULT '',
				customer_json longtext NULL,
				answers_json longtext NULL,
				pricing_json longtext NULL,
				contract_accepted tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY form_id (form_id),
				KEY status (status),
				KEY parent_id (parent_id),
				KEY phone (phone)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$payments} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				gateway varchar(20) NOT NULL DEFAULT '',
				mode varchar(20) NOT NULL DEFAULT '',
				amount_toman bigint(20) unsigned NOT NULL DEFAULT 0,
				amount_rial bigint(20) unsigned NOT NULL DEFAULT 0,
				verified_toman bigint(20) unsigned NOT NULL DEFAULT 0,
				authority varchar(191) NOT NULL DEFAULT '',
				ref_id varchar(191) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'pending',
				raw_json longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id),
				KEY authority (authority)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$contracts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				title varchar(190) NOT NULL DEFAULT '',
				body longtext NULL,
				rules_json longtext NULL,
				is_default tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY is_default (is_default)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$consults} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL DEFAULT '',
				phone varchar(32) NOT NULL DEFAULT '',
				summary longtext NULL,
				answers_json longtext NULL,
				sms_status varchar(20) NOT NULL DEFAULT 'pending',
				sms_error text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$gates} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(20) NOT NULL DEFAULT '',
				secret_hash varchar(64) NOT NULL DEFAULT '',
				expires_at varchar(19) NOT NULL DEFAULT '',
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_kind (order_id, kind)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$messages} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				event_key varchar(191) NOT NULL DEFAULT '',
				phone varchar(32) NOT NULL DEFAULT '',
				body text NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				error text NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY event_key (event_key),
				KEY order_id (order_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$outbox} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				event_key varchar(191) NOT NULL DEFAULT '',
				kind varchar(20) NOT NULL DEFAULT '',
				payload_json longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				last_error text NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY event_key (event_key),
				KEY status (status)
			) {$charset};"
		);

		update_option( 'ultrafact_db_version', self::DB_VERSION, false );
		update_option( 'ultrafact_version', ULTRAFACT_VERSION, false );

		if ( false === get_option( Options::KEY ) ) {
			add_option( Options::KEY, Options::defaults(), '', false );
		}

		if ( 0 === Store::countForms() ) {
			$form = Defaults::form();
			Store::saveForm( 0, $form['title'], 'publish', $form['schema'], $form['settings'] );
		}

		if ( 0 === Store::countContracts() ) {
			foreach ( Defaults::contracts() as $contract ) {
				Store::saveContract( 0, $contract['title'], $contract['body'], $contract['rules'], (bool) $contract['is_default'] );
			}
		}

		self::hideDollarFromCustomers();
		self::backfillOrders();
		self::directories();
	}

	/**
	 * Fill new order columns without changing stored prices or payments.
	 */
	private static function backfillOrders(): void {
		$days = max( 1, (int) Options::all()['validity_days'] );
		$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );

		foreach ( Store::orders( 5000 ) as $order ) {
			$patch = array();
			$phone = Phone::local( (string) ( $order['customer']['phone'] ?? '' ) );
			if ( '' === (string) ( $order['phone'] ?? '' ) && strlen( $phone ) >= 10 ) {
				$patch['phone'] = $phone;
			}
			if ( '' === (string) ( $order['valid_until'] ?? '' ) && '' === (string) ( $order['pricing']['valid_until'] ?? '' ) ) {
				$created = strtotime( (string) ( $order['created_at'] ?? '' ) );
				if ( false !== $created ) {
					$patch['valid_until'] = ( new \DateTimeImmutable( '@' . $created ) )->setTimezone( $zone )->modify( '+' . $days . ' days' )->format( 'Y-m-d H:i:s' );
				}
			}
			if ( $patch ) {
				Store::updateOrder( (int) $order['id'], $patch );
			}
		}
	}

	/**
	 * Remove dollar wording already stored on customer-facing text.
	 */
	private static function hideDollarFromCustomers(): void {
		$settings = get_option( Options::KEY );
		$old_note = 'این برگ تا تاریخ اعتبار، فقط برای همین اقلام و همین نرخ دلار معتبر است.';
		$new_note = 'این برگ تا تاریخ اعتبار، فقط برای همین اقلام و همین مبلغ معتبر است.';

		if ( is_array( $settings ) && isset( $settings['invoice_notes'] ) && str_contains( (string) $settings['invoice_notes'], $old_note ) ) {
			$settings['invoice_notes'] = str_replace( $old_note, $new_note, (string) $settings['invoice_notes'] );
			update_option( Options::KEY, $settings, false );
		}

		$old_total = 'مبلغ کل: {total_toman} تومان (معادل {total_usd} دلار با نرخ {rate} تومان در تاریخ {date}).';
		$new_total = 'مبلغ کل سفارش {total_toman} تومان است.';

		foreach ( Store::contracts() as $contract ) {
			$body  = (string) $contract['body'];
			$clean = str_replace( $old_total, $new_total, $body );
			if ( $clean === $body ) {
				continue;
			}
			Store::saveContract(
				(int) $contract['id'],
				(string) $contract['title'],
				$clean,
				is_array( $contract['rules'] ) ? $contract['rules'] : array(),
				! empty( $contract['is_default'] )
			);
		}

		$old_help = 'قیمت پایه هر نوع سایت به دلار است و در فرم به تومان دیده می‌شود.';
		foreach ( Store::forms() as $form ) {
			$schema  = is_array( $form['schema'] ) ? $form['schema'] : array();
			$changed = false;
			foreach ( $schema['sections'] ?? array() as $section_index => $section ) {
				if ( ! is_array( $section ) ) {
					continue;
				}
				foreach ( $section['fields'] ?? array() as $field_index => $field ) {
					if ( is_array( $field ) && ( $field['help'] ?? '' ) === $old_help ) {
						$schema['sections'][ $section_index ]['fields'][ $field_index ]['help'] = '';
						$changed = true;
					}
				}
			}
			if ( $changed ) {
				Store::saveForm(
					(int) $form['id'],
					(string) $form['title'],
					(string) $form['status'],
					$schema,
					is_array( $form['settings'] ) ? $form['settings'] : array()
				);
			}
		}
	}

	/**
	 * Make the upload folders used by logos and mPDF.
	 */
	public static function directories(): void {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}

		foreach ( array( 'ultrafact', 'ultrafact/logos', 'ultrafact/tmp' ) as $folder ) {
			$path = trailingslashit( $uploads['basedir'] ) . $folder;
			wp_mkdir_p( $path );
			if ( ! file_exists( $path . '/index.php' ) ) {
				file_put_contents( $path . '/index.php', "<?php\n// Silence is golden.\n" );
			}
		}
	}
}
