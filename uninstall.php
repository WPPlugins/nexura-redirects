<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package Nexura_Redirects
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-helper.php';

/**
 * Remove the tables and options of the current site.
 */
function nexura_redirects_uninstall_site() {
	global $wpdb;

	foreach ( array( 'nexura_redirects', 'nexura_redirect_logs', 'nexura_404_logs', 'nexura_redirect_groups' ) as $nexura_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$nexura_table}" );
	}

	// Only our own options: other Nexura plugins use the same prefix.
	foreach ( Nexura_Redirects_Helper::OPTIONS as $nexura_option ) {
		delete_option( $nexura_option );
	}
	delete_transient( 'nexura_redirects_activation_redirect' );
	wp_clear_scheduled_hook( 'nexura_redirects_daily_cleanup' );
}

if ( is_multisite() ) {
	$nexura_redirects_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $nexura_redirects_sites as $nexura_redirects_site ) {
		switch_to_blog( $nexura_redirects_site );
		nexura_redirects_uninstall_site();
		restore_current_blog();
	}
} else {
	nexura_redirects_uninstall_site();
}
