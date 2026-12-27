<?php
// Remove all plugin data when the plugin is deleted from the Plugins screen, on every site of a network.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dropping this plugin's own tables.

function nividai_uninstall_site() {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nividai_chunks" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nividai_log" );
	foreach ( array( 'nividai_settings', 'nividai_db_version', 'nividai_last_index', 'nividai_last_error' ) as $option ) {
		delete_option( $option );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'nividai\\_spend\\_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nividai\\_%' OR option_name LIKE '\\_transient\\_timeout\\_nividai\\_%'" );
	delete_post_meta_by_key( '_nividai_hide_widget' );
	delete_post_meta_by_key( '_nividai_exclude' );
	wp_clear_scheduled_hook( 'nividai_daily' );
	wp_clear_scheduled_hook( 'nividai_rebuild' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $nividai_site_id ) {
		switch_to_blog( $nividai_site_id );
		nividai_uninstall_site();
		restore_current_blog();
	}
} else {
	nividai_uninstall_site();
}
