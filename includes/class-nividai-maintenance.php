<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- This plugin's own tables; no core API exists for them.

/**
 * Daily housekeeping (question log retention) and multisite table handling.
 */
class NividAI_Maintenance {

	const CRON = 'nividai_daily';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		// Multisite: drop this plugin's tables when a site is deleted.
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_tables' ) );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Delete logged questions older than the retention setting (0 = keep). */
	public static function daily() {
		global $wpdb;
		$days = (int) NividAI_Settings::get( 'log_days' );
		if ( $days < 1 ) {
			return 0;
		}
		$table = NividAI_Indexer::log_table();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function drop_tables( $tables ) {
		$tables[] = NividAI_Indexer::chunks_table();
		$tables[] = NividAI_Indexer::log_table();
		return $tables;
	}
}
