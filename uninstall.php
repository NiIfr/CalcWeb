<?php
/**
 * Remove plugin data when CalcWeb is deleted from the dashboard.
 *
 * @package CalcWeb
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'calcweb_version' );
