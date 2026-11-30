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

	public const DB_VERSION = '1';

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
				customer_json longtext NULL,
				answers_json longtext NULL,
				pricing_json longtext NULL,
				contract_accepted tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY form_id (form_id),
				KEY status (status)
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

		self::directories();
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
