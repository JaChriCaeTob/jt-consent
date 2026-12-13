<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
foreach ( [ 'jtc_settings', 'jtc_services', 'jtc_custom_services', 'jtc_scan', 'jtc_scan_token', 'jtc_unknown_hosts', 'jtc_new_services', 'jtc_db_version', 'jtc_rate_window' ] as $opt ) {
	delete_option( $opt );
}
// The consent log is proof of consent; only drop it when explicitly requested.
if ( defined( 'JTC_UNINSTALL_DROP_LOG' ) && JTC_UNINSTALL_DROP_LOG ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}jtc_consent_log" ); // phpcs:ignore
}
wp_clear_scheduled_hook( 'jtc_weekly_scan' );
wp_clear_scheduled_hook( 'jtc_purge_log' );
