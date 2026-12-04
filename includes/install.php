<?php
// Brownie for WordPress: Install, upgrade, uninstall, cleanup cron.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 02: INSTALL, UPGRADE, UNINSTALL, CLEANUP CRON ===================== */

// Return the prefixed jobs table name.
function brownie_table_jobs(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_jobs';
}

// Return the prefixed change log table name.
function brownie_table_log(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_log';
}

// Return the prefixed 404 log table name.
function brownie_table_404(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_404';
}

// Return the prefixed AI usage counters table name.
function brownie_table_ai_usage(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_usage';
}

// Return the prefixed AI reported names table name.
function brownie_table_ai_names(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_names';
}

// Return the prefixed access history table name (metadata only; no credentials or bodies).
function brownie_table_ai_access(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_access';
}

// Create or update Brownie database tables, default options, and cleanup schedule.
function brownie_install(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset_collate = $wpdb->get_charset_collate();
	$jobs_table      = brownie_table_jobs();
	$log_table       = brownie_table_log();
	$table_404       = brownie_table_404();
	$ai_usage_table  = brownie_table_ai_usage();
	$ai_names_table  = brownie_table_ai_names();
	$ai_access_table = brownie_table_ai_access();

	$sql_jobs = "CREATE TABLE {$jobs_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		job_id varchar(40) NOT NULL,
		ai_name varchar(60) NOT NULL DEFAULT '',
		label varchar(190) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		status varchar(20) NOT NULL DEFAULT 'open',
		change_count int(11) NOT NULL DEFAULT 0,
		watchdog longtext NULL,
		created_at datetime NOT NULL,
		finished_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY job_id (job_id),
		KEY status (status),
		KEY created_at (created_at)
	) {$charset_collate};";

	$sql_log = "CREATE TABLE {$log_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		job_id varchar(40) NOT NULL DEFAULT '',
		tool varchar(60) NOT NULL DEFAULT '',
		object_type varchar(20) NOT NULL DEFAULT '',
		object_id bigint(20) unsigned NOT NULL DEFAULT 0,
		object_key varchar(191) NOT NULL DEFAULT '',
		field varchar(60) NOT NULL DEFAULT '',
		old_value longtext NULL,
		new_value longtext NULL,
		ai_name varchar(60) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		status varchar(20) NOT NULL DEFAULT '',
		message text NULL,
		created_at datetime NOT NULL,
		undone_at datetime NULL,
		PRIMARY KEY  (id),
		KEY job_id (job_id),
		KEY created_at (created_at),
		KEY tool_status_created (tool, status, created_at)
	) {$charset_collate};";

	$sql_404 = "CREATE TABLE {$table_404} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		uri varchar(255) NOT NULL,
		hits int(11) NOT NULL DEFAULT 1,
		first_seen datetime NOT NULL,
		last_seen datetime NOT NULL,
		referer varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY uri (uri),
		KEY hits (hits),
		KEY last_seen (last_seen)
	) {$charset_collate};";

	$sql_ai_usage = "CREATE TABLE {$ai_usage_table} (
		password_uuid char(36) NOT NULL,
		usage_day date NOT NULL,
		calls bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (password_uuid, usage_day),
		KEY usage_day (usage_day)
	) {$charset_collate};";

	$sql_ai_names = "CREATE TABLE {$ai_names_table} (
		password_uuid char(36) NOT NULL,
		ai_name varchar(60) NOT NULL,
		first_seen datetime NOT NULL,
		last_seen datetime NOT NULL,
		PRIMARY KEY  (password_uuid, ai_name),
		KEY last_seen (last_seen)
	) {$charset_collate};";

	$sql_ai_access = "CREATE TABLE {$ai_access_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		password_uuid char(36) NOT NULL DEFAULT '',
		event varchar(24) NOT NULL,
		method varchar(10) NOT NULL DEFAULT '',
		route varchar(120) NOT NULL DEFAULT '',
		device varchar(48) NOT NULL DEFAULT '',
		client_ip varchar(45) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY password_created (password_uuid, created_at),
		KEY created_at (created_at)
	) {$charset_collate};";

	dbDelta( $sql_jobs );
	dbDelta( $sql_log );
	dbDelta( $sql_404 );
	dbDelta( $sql_ai_usage );
	dbDelta( $sql_ai_names );
	dbDelta( $sql_ai_access );

	update_option( 'brownie_db_version', BROWNIE_DB_VERSION, false );

	if ( false === get_option( 'brownie_settings', false ) ) {
		update_option( 'brownie_settings', brownie_default_settings(), false );
	} else {
		brownie_update_settings( brownie_get_settings() );
	}
	if ( false === get_option( 'brownie_guard', false ) ) {
		update_option( 'brownie_guard', brownie_default_guard(), false );
	}

	if ( ! wp_next_scheduled( 'brownie_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'brownie_cleanup' );
	}
}

// Clear scheduled Brownie events on plugin deactivation.
function brownie_deactivate(): void {
	wp_clear_scheduled_hook( 'brownie_cleanup' );
}

// Remove Brownie database tables, options, and transients if uninstall cleanup is opted in.
function brownie_uninstall(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'brownie_cleanup' );

	$settings = get_option( 'brownie_settings', array() );
	$remove   = is_array( $settings ) && ! empty( $settings['remove_data_on_uninstall'] );

	if ( ! $remove ) {
		return;
	}

	$jobs_table      = brownie_table_jobs();
	$log_table       = brownie_table_log();
	$table_404       = brownie_table_404();
	$ai_usage_table  = brownie_table_ai_usage();
	$ai_names_table  = brownie_table_ai_names();
	$ai_access_table = brownie_table_ai_access();

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$log_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$jobs_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$table_404}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$ai_usage_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$ai_names_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$ai_access_table}`" );

	delete_option( 'brownie_business' );

	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'brownie_' ) . '%'
		)
	);
	if ( is_array( $option_names ) ) {
		foreach ( $option_names as $option_name ) {
			delete_option( $option_name );
		}
	}

	delete_transient( 'brownie_github_release' );
	delete_transient( 'brownie_github_release_backup' );
	delete_transient( 'brownie_github_retry' );
	delete_transient( 'brownie_ai_active' );
	delete_transient( 'brownie_orphan_graph' );
	delete_transient( 'brownie_report_snapshot' );
	Brownie_App_Connections::delete_pairing_options();
}

// Upgrade database schema when BROWNIE_DB_VERSION changes and ensure cleanup cron is scheduled.
function brownie_maybe_upgrade_db(): void {
	$previous_db = (string) get_option( 'brownie_db_version' );
	if ( $previous_db !== BROWNIE_DB_VERSION ) {
		brownie_install();
		if ( '' !== $previous_db && version_compare( $previous_db, '2.2.2', '<' ) ) {
			global $wpdb;
			$table_404 = brownie_table_404();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table_404}` WHERE uri LIKE %s", '%' . $wpdb->esc_like( '?' ) . '%' ) );
		}
	}
	if ( ! wp_next_scheduled( 'brownie_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'brownie_cleanup' );
	}
}

// Prune old log rows, finished jobs, excess 404 entries, usage buckets, and expired pairings.
function brownie_run_cleanup(): void {
	global $wpdb;

	$settings       = brownie_get_settings();
	$retention_days = max( 1, (int) $settings['retention_days'] );
	$cutoff         = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

	$log_table       = brownie_table_log();
	$jobs_table      = brownie_table_jobs();
	$table_404       = brownie_table_404();
	$ai_usage_table  = brownie_table_ai_usage();
	$ai_names_table  = brownie_table_ai_names();
	$ai_access_table = brownie_table_ai_access();

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$log_table}` WHERE created_at < %s", $cutoff ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$jobs_table}` WHERE status != %s AND created_at < %s", 'open', $cutoff ) );

	// Keep at most 5,000 rows in brownie_404 ordered oldest first.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$total_404 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_404}`" );
	if ( $total_404 > 5000 ) {
		$excess = $total_404 - 5000;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table_404}` ORDER BY last_seen ASC, id ASC LIMIT %d", $excess ) );
	}

	$usage_cutoff = wp_date( 'Y-m-d', time() - ( 8 * DAY_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_usage_table}` WHERE usage_day < %s", $usage_cutoff ) );
	$name_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_names_table}` WHERE last_seen < %s", $name_cutoff ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_access_table}` WHERE created_at < %s", $cutoff ) );
	Brownie_App_Connections::delete_expired_pairings();
}

register_activation_hook( BROWNIE_FILE, 'brownie_install' );
register_deactivation_hook( BROWNIE_FILE, 'brownie_deactivate' );
register_uninstall_hook( BROWNIE_FILE, 'brownie_uninstall' );

