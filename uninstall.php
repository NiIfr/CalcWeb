<?php
/**
 * Remove Ultra Fact data when the plugin is deleted.
 *
 * @package UltraFact
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	'forms',
	'orders',
	'payments',
	'contracts',
	'consultations',
);

foreach ( $tables as $table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ultrafact_' . $table );
}

delete_option( 'ultrafact_settings' );
delete_option( 'ultrafact_db_version' );
delete_option( 'ultrafact_version' );
delete_option( 'ultrafact_rate_last' );
delete_option( 'calcweb_version' );

$uploads = wp_upload_dir();
if ( empty( $uploads['error'] ) ) {
	$base = trailingslashit( $uploads['basedir'] ) . 'ultrafact';
	if ( is_dir( $base ) ) {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getPathname() );
			} else {
				unlink( $file->getPathname() );
			}
		}
		rmdir( $base );
	}
}
