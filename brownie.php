<?php
/**
 * Plugin Name: Brownie
 * Description: Your AI's little magic helper inside WordPress. Gives AI assistants safe, simple tools for SEO, redirects and site health — every change logged and easy to undo.
 * Version: 2.3.0
 * Author: Saiful Islam
 * Requires at least: 6.9
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: brownie
 * Update URI: https://github.com/Saifulpantho/brownie
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 01: HEADER, CONSTANTS, EMERGENCY OFF SWITCH ===================== */

// v2: Updated version constants to 2.0.0
define( 'BROWNIE_VERSION', '2.3.0' ); // v2.3.0: admin reorganized into 6 menus with tabs, Try it, preview-first, new Home, Settings tabs. v2.2.2: public-release hardening (safe link checks, read permissions, private 404 log, watchdog time budget, extension change API, text object keys). v2.2.1: extension safety (capability floor, all tools OFF, verified plugin identity, inactive approvals). v2.2.0: companion plugin extension gateway (approved plugins). v2.1.3: 60-second pairing, trusted-proxy IP selection, secret-free access history.
define( 'BROWNIE_FILE', __FILE__ );
define( 'BROWNIE_DB_VERSION', '2.2.2' ); // v2.2.2: log.object_key for text-keyed extension objects. v2.1.3: per-connection access history.
define( 'BROWNIE_DSH_APP_ID', '8c10c7bf-e96b-4b5e-96b4-3a2eab5b6b21' );

if ( defined( 'BROWNIE_DISABLE' ) && BROWNIE_DISABLE ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Brownie is turned off by BROWNIE_DISABLE in wp-config.php.', 'brownie' ) . '</p></div>';
		}
	);
	return;
}

/* ===================== SECTION 02: INSTALL, UPGRADE, UNINSTALL, CLEANUP CRON ===================== */

function brownie_table_jobs(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_jobs';
}

function brownie_table_log(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_log';
}

// v2: 404 log table name helper.
function brownie_table_404(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_404';
}

function brownie_table_ai_usage(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_usage';
}

function brownie_table_ai_names(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_names';
}

// v2.1.3: Access events contain metadata only; request bodies and credentials are never stored.
function brownie_table_ai_access(): string {
	global $wpdb;
	return $wpdb->prefix . 'brownie_ai_access';
}

function brownie_install(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset_collate = $wpdb->get_charset_collate();
	$jobs_table      = brownie_table_jobs();
	$log_table       = brownie_table_log();
	$table_404       = brownie_table_404();
	$ai_usage_table  = brownie_table_ai_usage();
	$ai_names_table  = brownie_table_ai_names();
	$ai_access_table = brownie_table_ai_access(); // v2.1.3.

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

	// v2: Add brownie_404 table for built-in 404 logging.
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

	// v2.1.3: Per-credential access history, including pairing redemption metadata.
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
	dbDelta( $sql_ai_access ); // v2.1.3.

	update_option( 'brownie_db_version', BROWNIE_DB_VERSION, false );

	if ( false === get_option( 'brownie_settings', false ) ) {
		update_option( 'brownie_settings', brownie_default_settings(), false );
	} else {
		// v2: Merge new defaults into existing saved settings on upgrade without overwriting admin switches.
		brownie_update_settings( brownie_get_settings() );
	}
	if ( false === get_option( 'brownie_guard', false ) ) {
		update_option( 'brownie_guard', brownie_default_guard(), false );
	}

	if ( ! wp_next_scheduled( 'brownie_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'brownie_cleanup' );
	}
}

function brownie_deactivate(): void {
	wp_clear_scheduled_hook( 'brownie_cleanup' );
}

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
	$ai_access_table = brownie_table_ai_access(); // v2.1.3.

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$log_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$jobs_table}`" );
	// v2: Drop brownie_404 on uninstall cleanup.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$table_404}`" );
	// v2.1.0: Remove connection usage tables when Brownie data removal is enabled.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$ai_usage_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$ai_names_table}`" );
	// v2.1.3: Drop connection access history only when data removal is enabled.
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
	Brownie_App_Connections::delete_pairing_options();
}

function brownie_maybe_upgrade_db(): void {
	$previous_db = (string) get_option( 'brownie_db_version' );
	if ( $previous_db !== BROWNIE_DB_VERSION ) {
		brownie_install();
		// v2.2.2: Older versions stored 404 URLs with query strings (possible tokens/emails). Remove those rows once.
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
	$ai_access_table = brownie_table_ai_access(); // v2.1.3.

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$log_table}` WHERE created_at < %s", $cutoff ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$jobs_table}` WHERE status != %s AND created_at < %s", 'open', $cutoff ) );

	// v2: Keep at most 5,000 rows in brownie_404 (delete oldest by last_seen).
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$total_404 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_404}`" );
	if ( $total_404 > 5000 ) {
		$excess = $total_404 - 5000;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table_404}` ORDER BY last_seen ASC, id ASC LIMIT %d", $excess ) );
	}

	// v2.1.0: Keep only the day buckets needed for seven-day totals and bounded recent AI-name data.
	$usage_cutoff = wp_date( 'Y-m-d', time() - ( 8 * DAY_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_usage_table}` WHERE usage_day < %s", $usage_cutoff ) );
	$name_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_names_table}` WHERE last_seen < %s", $name_cutoff ) );
	// v2.1.3: Keep access history for the same configured retention window as Brownie's change log.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ai_access_table}` WHERE created_at < %s", $cutoff ) );
	Brownie_App_Connections::delete_expired_pairings();
}

register_activation_hook( BROWNIE_FILE, 'brownie_install' );
register_deactivation_hook( BROWNIE_FILE, 'brownie_deactivate' );
register_uninstall_hook( BROWNIE_FILE, 'brownie_uninstall' );

/* ===================== SECTION 03: SETTINGS + TOOL REGISTRY ===================== */

function brownie_default_settings(): array {
	return array(
		'paused'                   => false,
		'tools'                    => array(),
		'approved_plugins'         => array(),
		'alert_email'              => '',
		'rate_per_minute'          => 120,
		'rate_per_hour'            => 1000,
		'retention_days'           => 90,
		'remove_data_on_uninstall' => false,
		// v2: New settings with defaults.
		'log_404'                  => false,
		'auto_purge'               => true,
		'editors_php_errors'       => false,
		// v2.1.3: Never trust a forwarded-IP header unless an administrator selects it explicitly.
		'trusted_proxy_header'     => 'none',
	);
}

function brownie_default_guard(): array {
	return array(
		'disabled'  => array(),
		'incidents' => array(),
		'errors'    => array(),
	);
}

function brownie_get_settings(): array {
	$saved    = get_option( 'brownie_settings', array() );
	$defaults = brownie_default_settings();
	$merged   = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

	$merged['paused']                   = ! empty( $merged['paused'] );
	$merged['alert_email']              = is_string( $merged['alert_email'] ) ? $merged['alert_email'] : '';
	$merged['rate_per_minute']          = max( 1, min( 1000, (int) $merged['rate_per_minute'] ) );
	$merged['rate_per_hour']            = max( 1, min( 50000, (int) $merged['rate_per_hour'] ) );
	$merged['retention_days']           = max( 1, min( 3650, (int) $merged['retention_days'] ) );
	$merged['remove_data_on_uninstall'] = ! empty( $merged['remove_data_on_uninstall'] );
	// v2: New boolean settings.
	$merged['log_404']                  = ! empty( $merged['log_404'] );
	$merged['auto_purge']               = array_key_exists( 'auto_purge', $merged ) ? ! empty( $merged['auto_purge'] ) : true;
	$merged['editors_php_errors']       = ! empty( $merged['editors_php_errors'] );
	// v2.1.3: Accept only the reviewed proxy choices or the secure default.
	$merged['trusted_proxy_header']     = in_array( $merged['trusted_proxy_header'], array( 'none', 'x_forwarded_for', 'cf_connecting_ip' ), true ) ? $merged['trusted_proxy_header'] : 'none';

	// Zero-trust allowlist for companion plugin extensions.
	$approved_raw = is_array( $merged['approved_plugins'] ) ? $merged['approved_plugins'] : array();
	$approved     = array();
	foreach ( $approved_raw as $plugin_file ) {
		if ( ! is_string( $plugin_file ) ) {
			continue;
		}
		$clean = trim( wp_normalize_path( $plugin_file ) );
		if ( '' !== $clean && false === strpos( $clean, '..' ) ) {
			$approved[] = $clean;
		}
	}
	$merged['approved_plugins'] = array_values( array_unique( $approved ) );

	// v2: Tool defaults (find-replace and cache-clear switched OFF by default). v2.2.1: every companion (external) tool defaults OFF, read tools included.
	$off_by_default = array( 'find-replace', 'cache-clear' );
	$tools_map      = is_array( $merged['tools'] ) ? $merged['tools'] : array();
	foreach ( Brownie_Registry::get_tools() as $tool_id => $tool ) {
		if ( ! array_key_exists( $tool_id, $tools_map ) ) {
			if ( ! empty( $tool['external'] ) ) {
				$tools_map[ $tool_id ] = false;
			} else {
				$tools_map[ $tool_id ] = ! in_array( $tool_id, $off_by_default, true );
			}
		} else {
			$tools_map[ $tool_id ] = (bool) $tools_map[ $tool_id ];
		}
	}
	$merged['tools'] = $tools_map;

	return $merged;
}

function brownie_update_settings( array $settings ): bool {
	$updated = update_option( 'brownie_settings', $settings, false );
	// v2: Refresh tool registry cache when settings change (e.g. editors_php_errors or approved_plugins).
	Brownie_Registry::reset_cache();
	return $updated;
}

function brownie_get_guard(): array {
	$saved    = get_option( 'brownie_guard', array() );
	$defaults = brownie_default_guard();
	$guard    = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

	$guard['disabled']  = is_array( $guard['disabled'] ) ? $guard['disabled'] : array();
	$guard['incidents'] = is_array( $guard['incidents'] ) ? $guard['incidents'] : array();
	$guard['errors']    = is_array( $guard['errors'] ) ? $guard['errors'] : array();

	return $guard;
}

function brownie_update_guard( array $guard ): bool {
	return update_option( 'brownie_guard', $guard, false );
}

class Brownie_Registry {

	private const BUILTIN_OBJECT_TYPES = array( 'post', 'attachment', 'redirect', 'option', 'cache', 'application' );

	private static ?array $tools = null;
	private static array $extensions = array();
	private static array $object_type_owners = array();
	private static array $extension_tool_owners = array();

	// v2: Allow resetting cached tool definitions when settings or approvals change.
	public static function reset_cache(): void {
		self::$tools = null;
	}

	// Fires extension discovery on init priority 5 (before Brownie_MCP registers abilities).
	public static function load_extensions(): void {
		if ( ! did_action( 'brownie_register_extensions' ) ) {
			do_action( 'brownie_register_extensions' );
		}
		self::reset_cache();
	}

	public static function is_allowlist_locked(): bool {
		return defined( 'BROWNIE_APPROVED_PLUGINS' ) && is_array( BROWNIE_APPROVED_PLUGINS );
	}

	public static function get_approved_plugins(): array {
		if ( self::is_allowlist_locked() ) {
			$source = BROWNIE_APPROVED_PLUGINS;
		} else {
			$raw_settings = get_option( 'brownie_settings', array() );
			$source       = ( is_array( $raw_settings ) && isset( $raw_settings['approved_plugins'] ) && is_array( $raw_settings['approved_plugins'] ) )
				? $raw_settings['approved_plugins']
				: array();
		}

		$out = array();
		foreach ( $source as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$clean = trim( wp_normalize_path( $item ) );
			if ( '' !== $clean && false === strpos( $clean, '..' ) ) {
				$out[] = $clean;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function is_extension_approved( string $plugin ): bool {
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( '' === $plugin ) {
			return false;
		}
		return in_array( $plugin, self::get_approved_plugins(), true );
	}

	// v2.2.1: Explain a refused registration to developers (shown only with WP_DEBUG).
	private static function reject_extension( string $plugin, string $why ): bool {
		_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: extension "%1$s" was not registered. %2$s', $plugin, $why ) ), '2.2.1' );
		return false;
	}

	// v2.2.1: Where the claimed plugin's code must live. Returns array( root path, is_single_file ) or null if the plugin is not active.
	private static function plugin_code_root( string $plugin ): ?array {
		$active = (array) get_option( 'active_plugins', array() );
		$is_active = in_array( $plugin, $active, true );
		if ( ! $is_active && is_multisite() ) {
			$network   = (array) get_site_option( 'active_sitewide_plugins', array() );
			$is_active = isset( $network[ $plugin ] );
		}
		if ( $is_active ) {
			$plugins_dir = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
			if ( false === strpos( $plugin, '/' ) ) {
				return array( $plugins_dir . $plugin, true );
			}
			return array( $plugins_dir . dirname( $plugin ) . '/', false );
		}
		// Must-use plugins are always active; their files may live anywhere inside the mu-plugins folder.
		if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
			$mu_dir = trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
			if ( false === strpos( $plugin, '/' ) && is_file( $mu_dir . $plugin ) ) {
				return array( $mu_dir, false );
			}
		}
		return null;
	}

	// v2.2.1: File that defines a callback, or '' for built-in PHP functions and unknown shapes.
	private static function callable_file( $callback ): string {
		try {
			if ( $callback instanceof Closure || ( is_string( $callback ) && false === strpos( $callback, '::' ) ) ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( is_string( $callback ) ) {
				$ref = new ReflectionMethod( $callback );
			} elseif ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
		} catch ( Throwable $e ) {
			return '';
		}
		$file = $ref->getFileName();
		return is_string( $file ) ? wp_normalize_path( $file ) : '';
	}

	private static function callback_belongs_to( $callback, array $root ): bool {
		$file = self::callable_file( $callback );
		if ( '' === $file ) {
			return false;
		}
		list( $path, $single ) = $root;
		// Also compare real paths, so symlinked plugin folders (common in local development) still match.
		$paths = array( $path );
		$real  = realpath( $path );
		if ( is_string( $real ) ) {
			$real    = wp_normalize_path( $real );
			$paths[] = $single ? $real : trailingslashit( $real );
		}
		foreach ( $paths as $candidate ) {
			if ( $single ? ( $file === $candidate ) : ( 0 === strpos( $file, $candidate ) ) ) {
				return true;
			}
		}
		return false;
	}

	// v2.2.1: Lowest roles that must never be able to run companion tools.
	private static function capability_is_too_weak( string $cap, string $kind ): bool {
		if ( in_array( $cap, array( 'read', 'exist', 'level_0' ), true ) ) {
			return true;
		}
		$low_roles = array( 'subscriber', 'customer' );
		if ( 'write' === $kind ) {
			$low_roles = array_merge( $low_roles, array( 'contributor', 'author' ) );
		}
		foreach ( $low_roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	public static function register_extension( array $config ): bool {
		$raw_plugin = isset( $config['plugin'] ) && is_string( $config['plugin'] ) ? trim( $config['plugin'] ) : '';
		if ( '' === $raw_plugin || false !== strpos( $raw_plugin, '..' ) ) {
			return false;
		}
		$plugin = trim( wp_normalize_path( plugin_basename( $raw_plugin ) ) );
		if ( '' === $plugin || false !== strpos( $plugin, '..' ) ) {
			return false;
		}

		// v2.2.1: The claimed plugin must be active, and every callback must be defined inside that plugin's own files.
		$root = self::plugin_code_root( $plugin );
		if ( null === $root ) {
			return self::reject_extension( $plugin, 'That plugin is not active. Pass plugin_basename( __FILE__ ) from your main plugin file.' );
		}
		$callbacks = array();
		foreach ( array( 'can_undo', 'read_object', 'write_object', 'watchdog_urls', 'count_changes' ) as $cb_key ) {
			if ( isset( $config[ $cb_key ] ) && is_callable( $config[ $cb_key ] ) ) {
				$callbacks[ $cb_key ] = $config[ $cb_key ];
			}
		}
		if ( isset( $config['tools'] ) && is_array( $config['tools'] ) ) {
			foreach ( $config['tools'] as $t_key => $t ) {
				if ( is_array( $t ) && ! empty( $t['callback'] ) && is_callable( $t['callback'] ) ) {
					$callbacks[ 'tool ' . ( is_string( $t['id'] ?? null ) ? $t['id'] : (string) $t_key ) ] = $t['callback'];
				}
			}
		}
		foreach ( $callbacks as $cb_name => $cb ) {
			if ( ! self::callback_belongs_to( $cb, $root ) ) {
				return self::reject_extension( $plugin, sprintf( 'Callback "%s" is not defined inside this plugin\'s own files.', $cb_name ) );
			}
		}

		$name = isset( $config['name'] ) && is_string( $config['name'] ) ? sanitize_text_field( $config['name'] ) : '';
		if ( '' === $name ) {
			return false;
		}
		$description = isset( $config['description'] ) && is_string( $config['description'] ) ? sanitize_text_field( $config['description'] ) : '';

		// Re-registering the same plugin clears its prior reservations first.
		if ( isset( self::$extensions[ $plugin ] ) ) {
			foreach ( self::$object_type_owners as $ot => $owner ) {
				if ( $owner === $plugin ) {
					unset( self::$object_type_owners[ $ot ] );
				}
			}
			foreach ( self::$extension_tool_owners as $tid => $owner ) {
				if ( $owner === $plugin ) {
					unset( self::$extension_tool_owners[ $tid ] );
				}
			}
		}

		$builtin_tools = self::get_builtin_tools();

		$object_types = array();
		if ( isset( $config['object_types'] ) && is_array( $config['object_types'] ) ) {
			foreach ( $config['object_types'] as $raw_ot ) {
				if ( ! is_string( $raw_ot ) ) {
					continue;
				}
				$ot = sanitize_key( $raw_ot );
				if ( '' === $ot || strlen( $ot ) > 20 ) {
					continue;
				}
				if ( in_array( $ot, self::BUILTIN_OBJECT_TYPES, true ) ) {
					continue;
				}
				if ( isset( self::$object_type_owners[ $ot ] ) && self::$object_type_owners[ $ot ] !== $plugin ) {
					continue;
				}
				self::$object_type_owners[ $ot ] = $plugin;
				$object_types[]                  = $ot;
			}
		}
		$object_types = array_values( array_unique( $object_types ) );

		$tools = array();
		if ( isset( $config['tools'] ) && is_array( $config['tools'] ) ) {
			foreach ( $config['tools'] as $key => $tool ) {
				if ( ! is_array( $tool ) ) {
					continue;
				}
				$raw_tid = isset( $tool['id'] ) && is_string( $tool['id'] ) ? $tool['id'] : ( is_string( $key ) ? $key : '' );
				$tid     = sanitize_key( $raw_tid );
				// v2.2.0: Tool IDs must be valid Abilities API names (lowercase letters, digits, dashes) and fit the log's tool column.
				if ( '' === $tid || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $tid ) || strlen( $tid ) > 60 ) {
					_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: tool ID "%s" was skipped. Use only lowercase letters, digits and dashes (max 60 characters), e.g. "my-plugin-update".', $raw_tid ) ), '2.2.0' );
					continue;
				}
				if ( isset( $builtin_tools[ $tid ] ) ) {
					continue;
				}
				if ( isset( self::$extension_tool_owners[ $tid ] ) && self::$extension_tool_owners[ $tid ] !== $plugin ) {
					continue;
				}
				if ( empty( $tool['callback'] ) || ! is_callable( $tool['callback'] ) ) {
					continue;
				}

				$kind    = ( isset( $tool['kind'] ) && 'write' === $tool['kind'] ) ? 'write' : 'read';
				$cap     = ( isset( $tool['capability'] ) && is_string( $tool['capability'] ) && '' !== trim( $tool['capability'] ) )
					? sanitize_text_field( $tool['capability'] )
					: 'manage_options';
				// v2.2.1: Capability floor. Read tools must be beyond subscribers/customers; write tools beyond authors too.
				if ( self::capability_is_too_weak( $cap, $kind ) ) {
					_doing_it_wrong( 'Brownie_Registry::register_extension', esc_html( sprintf( 'Brownie: tool "%1$s" was skipped because capability "%2$s" is too weak for a %3$s tool. Use e.g. "edit_posts" (read) or "edit_others_posts" (write).', $tid, $cap, $kind ) ), '2.2.1' );
					continue;
				}
				$section = ( isset( $tool['section'] ) && is_string( $tool['section'] ) && '' !== trim( $tool['section'] ) )
					? sanitize_text_field( $tool['section'] )
					: $name;
				$label   = ( isset( $tool['label'] ) && is_string( $tool['label'] ) && '' !== trim( $tool['label'] ) )
					? sanitize_text_field( $tool['label'] )
					: $tid;
				$desc    = ( isset( $tool['description'] ) && is_string( $tool['description'] ) )
					? sanitize_text_field( $tool['description'] )
					: '';
				$schema  = ( isset( $tool['input_schema'] ) && is_array( $tool['input_schema'] ) )
					? $tool['input_schema']
					: array(
						'type'       => 'object',
						'properties' => (object) array(),
					);
				if ( empty( $schema['type'] ) ) {
					$schema['type'] = 'object';
				}

				self::$extension_tool_owners[ $tid ] = $plugin;
				$tools[ $tid ]                       = array(
					'id'           => $tid,
					'section'      => $section,
					'label'        => $label,
					'description'  => $desc,
					'kind'         => $kind,
					'capability'   => $cap,
					'idempotent'   => ! empty( $tool['idempotent'] ),
					'destructive'  => ( 'write' === $kind && ! empty( $tool['destructive'] ) ), // v2.2.2
					'input_schema' => $schema,
					'callback'     => $tool['callback'],
					'manage_job'   => false,
					// v2.2.0: Extension write tools must opt in to dry runs; Brownie refuses previews otherwise.
					'supports_dry_run' => ( 'write' === $kind && isset( $tool['supports_dry_run'] ) && true === $tool['supports_dry_run'] ),
					'external'     => true,
					'extension'    => $plugin,
				);
			}
		}

		self::$extensions[ $plugin ] = array(
			'plugin'        => $plugin,
			'name'          => $name,
			'description'   => $description,
			'tools'         => $tools,
			'object_types'  => $object_types,
			'can_undo'      => ( isset( $config['can_undo'] ) && is_callable( $config['can_undo'] ) ) ? $config['can_undo'] : null,
			'read_object'   => ( isset( $config['read_object'] ) && is_callable( $config['read_object'] ) ) ? $config['read_object'] : null,
			'write_object'  => ( isset( $config['write_object'] ) && is_callable( $config['write_object'] ) ) ? $config['write_object'] : null,
			'watchdog_urls' => ( isset( $config['watchdog_urls'] ) && is_callable( $config['watchdog_urls'] ) ) ? $config['watchdog_urls'] : null,
			'count_changes' => ( isset( $config['count_changes'] ) && is_callable( $config['count_changes'] ) ) ? $config['count_changes'] : null,
		);

		self::reset_cache();
		return true;
	}

	public static function get_registered_extensions(): array {
		return self::$extensions;
	}

	public static function get_extension( string $plugin ): ?array {
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( '' === $plugin || ! isset( self::$extensions[ $plugin ] ) || ! self::is_extension_approved( $plugin ) ) {
			return null;
		}
		return self::$extensions[ $plugin ];
	}

	public static function get_extension_for_object_type( string $object_type ): ?array {
		$object_type = sanitize_key( $object_type );
		if ( '' === $object_type || in_array( $object_type, self::BUILTIN_OBJECT_TYPES, true ) ) {
			return null;
		}
		$plugin = self::$object_type_owners[ $object_type ] ?? '';
		if ( '' === $plugin ) {
			return null;
		}
		return self::get_extension( $plugin );
	}

	// v2.2.2: Applied (not undone) log rows whose object type belongs to this registered extension.
	public static function count_undoable_extension_changes( string $plugin ): int {
		global $wpdb;
		$plugin = trim( wp_normalize_path( $plugin ) );
		if ( empty( self::$extensions[ $plugin ]['object_types'] ) ) {
			return 0;
		}
		$types = array_values( self::$extensions[ $plugin ]['object_types'] );
		$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = %s AND tool != %s AND object_type IN ({$marks})", array_merge( array( 'applied', 'undo' ), $types ) ) );
	}

	public static function builtin_object_types(): array {
		return self::BUILTIN_OBJECT_TYPES;
	}

	private static function get_builtin_tools(): array {
		// v2: Read editors_php_errors directly from saved option to avoid recursion with brownie_get_settings().
		$raw_settings       = get_option( 'brownie_settings', array() );
		$editors_php_errors = is_array( $raw_settings ) && ! empty( $raw_settings['editors_php_errors'] );

		return array(
			'ping'                 => array(
				'id'           => 'ping',
				'section'      => 'Info',
				'label'        => __( 'Ping', 'brownie' ),
				'description'  => __( 'Tests the connection and returns Brownie status, active user, SEO plugin and available tools. Run this first to orient yourself.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'ping' ),
			),
			'site-profile'         => array(
				'id'           => 'site-profile',
				'section'      => 'Info',
				'label'        => __( 'Site Profile', 'brownie' ),
				'description'  => __( 'Returns WordPress/PHP versions, active theme, page builder, SEO plugin, cache plugin, WooCommerce status and content counts. Use this to understand the site setup.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'site_profile' ),
			),
			'list-pages'           => array(
				'id'           => 'list-pages',
				'section'      => 'Info',
				'label'        => __( 'List Pages', 'brownie' ),
				'description'  => __( 'Returns a paginated list of pages, posts or products with IDs, titles, URLs and modified dates. Use this to find post IDs before inspecting or editing.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'enum'        => array( 'page', 'post', 'product' ),
							'default'     => 'page',
							'description' => __( 'Content type to list.', 'brownie' ),
						),
						'status'    => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'any' ),
							'default'     => 'publish',
							'description' => __( 'Post status filter.', 'brownie' ),
						),
						'page'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'list_pages' ),
			),
			'page-text'            => array(
				'id'           => 'page-text',
				'section'      => 'Info',
				'label'        => __( 'Page Text', 'brownie' ),
				'description'  => __( 'Renders a page (including Elementor) and extracts its headings and plain text. Use this to read actual page content before writing SEO metadata.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'WordPress post or page ID.', 'brownie' ),
						),
						'max_chars' => array(
							'type'    => 'integer',
							'minimum' => 200,
							'maximum' => 20000,
							'default' => 6000,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'page_text' ),
			),
			'health-report'        => array(
				'id'           => 'health-report',
				'section'      => 'Info',
				'label'        => __( 'Health Report', 'brownie' ),
				'description'  => __( 'Summarizes core, theme and plugin versions, waiting updates, late cron jobs and direct Site Health issues. Read-only check using stored update data.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'health_report' ),
			),
			// v2: New Info read tools.
			'sitemap-robots-check' => array(
				'id'           => 'sitemap-robots-check',
				'section'      => 'Info',
				'label'        => __( 'Sitemap & Robots Check', 'brownie' ),
				'description'  => __( 'Fetches robots.txt and the active XML sitemap to verify search engine access and count entries. Flags Disallow-all rules or blocked indexing.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'sitemap_robots_check' ),
			),
			'security-check'       => array(
				'id'           => 'security-check',
				'section'      => 'Info',
				'label'        => __( 'Security Check', 'brownie' ),
				'description'  => __( 'Checks WordPress security configuration, admin users, debug flags, HTTPS, XML-RPC and pending updates. Returns severity flags with plain-English fixes.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'manage_options',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'security_check' ),
			),
			'php-errors'           => array(
				'id'           => 'php-errors',
				'section'      => 'Info',
				'label'        => __( 'PHP Errors', 'brownie' ),
				'description'  => __( 'Reads the tail of the PHP debug log, groups identical messages with counts and redacts sensitive paths, emails and IPs. Filter by error type or limit.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => $editors_php_errors ? 'edit_others_posts' : 'manage_options',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'types' => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'fatal', 'warning', 'notice', 'deprecated' ),
							'default' => 'all',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'php_errors' ),
			),
			'seo-get'              => array(
				'id'           => 'seo-get',
				'section'      => 'SEO',
				'label'        => __( 'SEO Get', 'brownie' ),
				'description'  => __( 'Reads SEO title, description, focus keyword, canonical URL, robots directive and social image for one post. Use this before making targeted SEO edits.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'seo_get' ),
			),
			'seo-list'             => array(
				'id'           => 'seo-list',
				'section'      => 'SEO',
				'label'        => __( 'SEO List', 'brownie' ),
				'description'  => __( 'Returns a paginated SEO audit table with fields, lengths, robots status and issue flags across posts or pages. Set only_issues to true to focus on problems.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'   => array(
							'type'    => 'string',
							'enum'    => array( 'page', 'post', 'product' ),
							'default' => 'page',
						),
						'status'      => array(
							'type'    => 'string',
							'enum'    => array( 'publish', 'draft', 'pending', 'private', 'any' ),
							'default' => 'publish',
						),
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 25,
						),
						'only_issues' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'seo_list' ),
			),
			'heading-check'        => array(
				'id'           => 'heading-check',
				'section'      => 'SEO',
				'label'        => __( 'Heading Check', 'brownie' ),
				'description'  => __( 'Checks pages for live and content H1 heading counts and flags missing or multiple H1s. Max 20 pages per call.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'   => array(
							'type'    => 'string',
							'enum'    => array( 'page', 'post', 'product' ),
							'default' => 'page',
						),
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 10,
						),
						'only_issues' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'source'      => array(
							'type'    => 'string',
							'enum'    => array( 'live', 'content' ),
							'default' => 'live',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'heading_check' ),
			),
			'images-list'          => array(
				'id'           => 'images-list',
				'section'      => 'SEO',
				'label'        => __( 'Images List', 'brownie' ),
				'description'  => __( 'Lists image attachments with file name, title, alt text, caption and parent post. Filter by missing_alt, search text or specific IDs.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'    => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'missing_alt' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'search'      => array(
							'type'    => 'string',
							'default' => '',
						),
						'ids'         => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'images_list' ),
			),
			// v2: New SEO read tools.
			'broken-links'         => array(
				'id'           => 'broken-links',
				'section'      => 'SEO',
				'label'        => __( 'Broken Links', 'brownie' ),
				'description'  => __( 'Scans rendered page content for internal (and optionally external) links that return HTTP 400+ errors. Checks up to 20 pages per call with 1-hour result caching.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'        => array(
							'type'    => 'string',
							'enum'    => array( 'page', 'post', 'product' ),
							'default' => 'page',
						),
						'page'             => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page'         => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 10,
						),
						'include_external' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'broken_links' ),
			),
			'orphan-pages'         => array(
				'id'           => 'orphan-pages',
				'section'      => 'SEO',
				'label'        => __( 'Orphan Pages', 'brownie' ),
				'description'  => __( 'Finds published pages with zero incoming internal links from content or navigation menus. Caches the site link graph for 1 hour unless refresh is true.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'orphan_pages' ),
			),
			'oversized-images'     => array(
				'id'           => 'oversized-images',
				'section'      => 'SEO',
				'label'        => __( 'Oversized Images', 'brownie' ),
				'description'  => __( 'Lists image attachments exceeding the size (KB) or dimension (px) thresholds, sorted largest first. Read-only check to spot heavy media files.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'min_kb'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100000,
							'default' => 300,
						),
						'max_px'   => array(
							'type'    => 'integer',
							'minimum' => 100,
							'maximum' => 20000,
							'default' => 2560,
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'oversized_images' ),
			),
			'seo-update'           => array(
				'id'           => 'seo-update',
				'section'      => 'SEO',
				'label'        => __( 'SEO Update', 'brownie' ),
				'description'  => __( 'Updates SEO title, description, focus keyword, canonical URL, robots directive or social image on one post. Supports expected_old checks and dry_run previews.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'title'         => array( 'type' => 'string' ),
						'description'   => array( 'type' => 'string' ),
						'focus_keyword' => array( 'type' => 'string' ),
						'canonical'     => array( 'type' => 'string' ),
						// v2: robots and social_image fields.
						'robots'        => array(
							'type' => 'string',
							'enum' => array( 'default', 'index', 'noindex' ),
						),
						'social_image'  => array(
							'type'        => 'string',
							'description' => __( 'Attachment ID (preferred), image URL, or empty string to clear.', 'brownie' ),
						),
						'expected_old'  => array(
							'type'       => 'object',
							'properties' => array(
								'title'         => array( 'type' => 'string' ),
								'description'   => array( 'type' => 'string' ),
								'focus_keyword' => array( 'type' => 'string' ),
								'canonical'     => array( 'type' => 'string' ),
								'robots'        => array(
									'type' => 'string',
									'enum' => array( 'default', 'index', 'noindex' ),
								),
								'social_image'  => array( 'type' => 'string' ),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'seo_update' ),
			),
			'images-update'        => array(
				'id'           => 'images-update',
				'section'      => 'SEO',
				'label'        => __( 'Images Update', 'brownie' ),
				'description'  => __( 'Updates alt text, title or caption for 1 to 20 image attachments without touching media files. Supports expected_old checks and dry_run previews.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'images' ),
					'properties' => array(
						'images' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 20,
							'items'    => array(
								'type'       => 'object',
								'required'   => array( 'id' ),
								'properties' => array(
									'id'           => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
									'alt'          => array( 'type' => 'string' ),
									'title'        => array( 'type' => 'string' ),
									'caption'      => array( 'type' => 'string' ),
									'expected_old' => array(
										'type'       => 'object',
										'properties' => array(
											'alt'     => array( 'type' => 'string' ),
											'title'   => array( 'type' => 'string' ),
											'caption' => array( 'type' => 'string' ),
										),
									),
								),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'images_update' ),
			),
			'redirects-list'       => array(
				'id'           => 'redirects-list',
				'section'      => 'Redirects',
				'label'        => __( 'Redirects List', 'brownie' ),
				'description'  => __( 'Lists configured Rank Math redirects with sources, destination, HTTP type, status and hit count. Requires Rank Math Redirections.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'status'   => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'active', 'inactive' ),
							'default' => 'all',
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'redirects_list' ),
			),
			// v2: New Redirects read tool.
			'not-found-list'       => array(
				'id'           => 'not-found-list',
				'section'      => 'Redirects',
				'label'        => __( '404 Not Found List', 'brownie' ),
				'description'  => __( 'Lists top logged 404 URLs ordered by hit count from Rank Math 404 Monitor or Brownie 404 log. Use this to spot broken URLs needing redirects.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'not_found_list' ),
			),
			'redirect-create'      => array(
				'id'           => 'redirect-create',
				'section'      => 'Redirects',
				'label'        => __( 'Create Redirect', 'brownie' ),
				'description'  => __( 'Creates a new Rank Math redirect while refusing exact duplicates and redirect loops. Undoing switches the redirect inactive rather than deleting it.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'source', 'destination' ),
					'properties' => array(
						'source'      => array( 'type' => 'string' ),
						'destination' => array( 'type' => 'string' ),
						'type'        => array(
							'type'    => 'integer',
							'enum'    => array( 301, 302, 307 ),
							'default' => 301,
						),
						'comparison'  => array(
							'type'    => 'string',
							'enum'    => array( 'exact', 'contains', 'start', 'end' ),
							'default' => 'exact',
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'redirect_create' ),
			),
			'redirect-set-status'  => array(
				'id'           => 'redirect-set-status',
				'section'      => 'Redirects',
				'label'        => __( 'Set Redirect Status', 'brownie' ),
				'description'  => __( 'Switches an existing Rank Math redirect between active and inactive. Redirects are never deleted.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id', 'status' ),
					'properties' => array(
						'id'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'status' => array(
							'type' => 'string',
							'enum' => array( 'active', 'inactive' ),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'redirect_set_status' ),
			),
			// v2: New Content section tools.
			'find-replace'         => array(
				'id'           => 'find-replace',
				'section'      => 'Content',
				'label'        => __( 'Find & Replace', 'brownie' ),
				'description'  => __( 'Replaces visible plain text (never inside HTML tags, block markup or Elementor layout settings) in post content and Elementor text across allowed post types. Run a dry_run first and pass its total as expected_count.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'find', 'replace' ),
					'properties' => array(
						'find'           => array(
							'type'                => 'string',
							'preserve_whitespace' => true, // v2-fix: keep spaces exactly.
							'description'         => __( 'Plain text to search for (minimum 3 characters).', 'brownie' ),
						),
						'replace'        => array(
							'type'                => 'string',
							'allow_empty'         => true,
							'preserve_whitespace' => true, // v2-fix: keep spaces exactly.
							'default'             => '',
							'description'         => __( 'Plain replacement text (may be empty).', 'brownie' ),
						),
						'case_sensitive' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'post_types'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'post_ids'       => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'expected_count' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'max_posts'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 20,
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'find_replace' ),
			),
			'business-info-get'    => array(
				'id'           => 'business-info-get',
				'section'      => 'Content',
				'label'        => __( 'Get Business Info', 'brownie' ),
				'description'  => __( 'Reads stored business details such as name, phone, email, address, opening hours and social links. Use this before updating business fields.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'business_info_get' ),
			),
			'business-info-update' => array(
				'id'           => 'business-info-update',
				'section'      => 'Content',
				'label'        => __( 'Update Business Info', 'brownie' ),
				'description'  => __( 'Updates stored business info fields used by [brownie_info] shortcodes. Supports expected_old checks, dry_run previews and full undo.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'name'          => array( 'type' => 'string' ),
						'phone'         => array( 'type' => 'string' ),
						'email'         => array( 'type' => 'string' ),
						'address_line1' => array( 'type' => 'string' ),
						'address_line2' => array( 'type' => 'string' ),
						'city'          => array( 'type' => 'string' ),
						'region'        => array( 'type' => 'string' ),
						'postal_code'   => array( 'type' => 'string' ),
						'country'       => array( 'type' => 'string' ),
						'hours'         => array( 'type' => 'string' ),
						'website'       => array( 'type' => 'string' ),
						'facebook'      => array( 'type' => 'string' ),
						'instagram'     => array( 'type' => 'string' ),
						'tiktok'        => array( 'type' => 'string' ),
						'youtube'       => array( 'type' => 'string' ),
						'linkedin'      => array( 'type' => 'string' ),
						'expected_old'  => array(
							'type'       => 'object',
							'properties' => array(
								'name'          => array( 'type' => 'string' ),
								'phone'         => array( 'type' => 'string' ),
								'email'         => array( 'type' => 'string' ),
								'address_line1' => array( 'type' => 'string' ),
								'address_line2' => array( 'type' => 'string' ),
								'city'          => array( 'type' => 'string' ),
								'region'        => array( 'type' => 'string' ),
								'postal_code'   => array( 'type' => 'string' ),
								'country'       => array( 'type' => 'string' ),
								'hours'         => array( 'type' => 'string' ),
								'website'       => array( 'type' => 'string' ),
								'facebook'      => array( 'type' => 'string' ),
								'instagram'     => array( 'type' => 'string' ),
								'tiktok'        => array( 'type' => 'string' ),
								'youtube'       => array( 'type' => 'string' ),
								'linkedin'      => array( 'type' => 'string' ),
							),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'business_info_update' ),
			),
			// v2: New Maintenance section tools.
			'unused-images'        => array(
				'id'           => 'unused-images',
				'section'      => 'Maintenance',
				'label'        => __( 'Unused Images', 'brownie' ),
				'description'  => __( 'Finds oldest image attachments not referenced as featured images, WooCommerce galleries, logos or inside post/Elementor content. Read-only; review before deleting.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'upload_files',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'unused_images' ),
			),
			'cache-clear'          => array(
				'id'           => 'cache-clear',
				'section'      => 'Maintenance',
				'label'        => __( 'Clear Cache', 'brownie' ),
				'description'  => __( 'Flushes detected page or Elementor CSS caches when confirm is true. Logged for audit but cannot be undone.', 'brownie' ),
				'kind'         => 'write',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'targets' => array(
							'type'    => 'array',
							'default' => array( 'all-detected' ),
							'items'   => array(
								'type' => 'string',
								'enum' => array( 'litespeed', 'elementor', 'wp-rocket', 'w3tc', 'wp-super-cache', 'all-detected' ),
							),
						),
						'confirm' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Must be true to actually purge caches.', 'brownie' ),
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'cache_clear' ),
			),
			// v2: New Reports section tool.
			'report-data'          => array(
				'id'           => 'report-data',
				'section'      => 'Reports',
				'label'        => __( 'Monthly Report Data', 'brownie' ),
				'description'  => __( 'Summarizes Brownie changes, jobs, watchdog outcomes and incidents for a given month plus current SEO and health issue counts.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'month' => array(
							'type'        => 'string',
							'description' => __( 'Month in YYYY-MM format (defaults to last month).', 'brownie' ),
						),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'report_data' ),
			),
			'job-start'            => array(
				'id'           => 'job-start',
				'section'      => 'Jobs',
				'label'        => __( 'Start Job', 'brownie' ),
				'description'  => __( 'Opens a batch job so multiple write calls are grouped under one label and verified together at the end. Pass the returned job_id to write tools.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'label' ),
					'properties' => array(
						'label'   => array( 'type' => 'string' ),
						'ai_name' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'job_start' ),
			),
			'job-finish'           => array(
				'id'           => 'job-finish',
				'section'      => 'Jobs',
				'label'        => __( 'Finish Job', 'brownie' ),
				'description'  => __( 'Closes an open job, runs the site watchdog across changed pages and returns a summary. Automatically undoes the job and pauses Brownie if any check fails.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'job_id' ),
					'properties' => array(
						'job_id' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'job_finish' ),
			),
			'undo-change'          => array(
				'id'           => 'undo-change',
				'section'      => 'Jobs',
				'label'        => __( 'Undo Change', 'brownie' ),
				'description'  => __( 'Reverts a single applied change by its log ID if nothing else edited that field since. Records the undo itself in the change log.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'change_id' ),
					'properties' => array(
						'change_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'undo_change' ),
			),
			'undo-job'             => array(
				'id'           => 'undo-job',
				'section'      => 'Jobs',
				'label'        => __( 'Undo Job', 'brownie' ),
				'description'  => __( 'Reverts all applied changes in a job in reverse order and reports any fields refused because they changed since.', 'brownie' ),
				'kind'         => 'write',
				'manage_job'   => true,
				'capability'   => 'edit_others_posts',
				'idempotent'   => false,
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'job_id' ),
					'properties' => array(
						'job_id' => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Write_Tools', 'undo_job' ),
			),
			'log-list'             => array(
				'id'           => 'log-list',
				'section'      => 'Log',
				'label'        => __( 'Log List', 'brownie' ),
				'description'  => __( 'Lists recent Brownie log entries with old and new values truncated to 200 characters. Filter by job_id, status or tool.', 'brownie' ),
				'kind'         => 'read',
				'capability'   => 'edit_others_posts',
				'idempotent'   => true,
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10000,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
						'job_id'   => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'tool'     => array( 'type' => 'string' ),
					),
				),
				'callback'     => array( 'Brownie_Read_Tools', 'log_list' ),
			),
		);
	}

	public static function get_tools(): array {
		if ( null !== self::$tools ) {
			return self::$tools;
		}

		$tools = self::get_builtin_tools();

		// Zero-trust gatekeeper: only load tools from explicitly approved extensions.
		foreach ( self::$extensions as $plugin => $ext ) {
			if ( ! self::is_extension_approved( $plugin ) ) {
				continue;
			}
			if ( empty( $ext['tools'] ) || ! is_array( $ext['tools'] ) ) {
				continue;
			}
			foreach ( $ext['tools'] as $tid => $tool ) {
				if ( isset( $tools[ $tid ] ) ) {
					continue;
				}
				$tools[ $tid ] = $tool;
			}
		}

		self::$tools = $tools;
		return self::$tools;
	}

	public static function get_tool_ids(): array {
		return array_keys( self::get_tools() );
	}

	public static function get_tool( string $tool_id ): ?array {
		$tools = self::get_tools();
		return $tools[ $tool_id ] ?? null;
	}

	public static function check_availability( string $tool_id ): array {
		$tool = self::get_tool( $tool_id );
		if ( null === $tool ) {
			return array(
				'available' => false,
				'reason'    => 'unknown',
				'message'   => sprintf( __( 'Unknown tool: %s', 'brownie' ), $tool_id ),
			);
		}

		$settings = brownie_get_settings();
		$guard    = brownie_get_guard();

		if ( $settings['paused'] && 'write' === $tool['kind'] ) {
			return array(
				'available' => false,
				'reason'    => 'paused',
				'message'   => __( 'Brownie is paused. Write and job tools are temporarily blocked.', 'brownie' ),
			);
		}

		if ( empty( $settings['tools'][ $tool_id ] ) ) {
			return array(
				'available' => false,
				'reason'    => 'switched_off',
				'message'   => sprintf( __( 'Tool "%s" is switched off in Brownie settings.', 'brownie' ), $tool_id ),
			);
		}

		if ( ! empty( $guard['disabled'][ $tool_id ] ) ) {
			$info = $guard['disabled'][ $tool_id ];
			return array(
				'available' => false,
				'reason'    => 'guard_disabled',
				'message'   => sprintf(
					__( 'Tool "%1$s" was disabled by Brownie self-protection (%2$s).', 'brownie' ),
					$tool_id,
					$info['reason'] ?? 'guard'
				),
			);
		}

		return array(
			'available' => true,
			'reason'    => '',
			'message'   => '',
		);
	}

	public static function get_available_tools(): array {
		$available = array();
		foreach ( self::get_tools() as $tool_id => $tool ) {
			$check = self::check_availability( $tool_id );
			if ( $check['available'] ) {
				$available[ $tool_id ] = $tool;
			}
		}
		return $available;
	}
}

/* ===================== SECTION 04: SAFETY CORE ===================== */

class Brownie_Core {

	private const MAX_INPUT_DEPTH = 5;

	public static function ok( $data ): array {
		return array(
			'ok'    => true,
			'data'  => $data,
			'error' => null,
		);
	}

	public static function error( string $code, string $message ): array {
		return array(
			'ok'    => false,
			'data'  => null,
			'error' => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	public static function run_tool( string $tool_id, array $args = array(), array $context = array() ): array {
		$tool  = Brownie_Registry::get_tool( $tool_id );
		$avail = Brownie_Registry::check_availability( $tool_id );

		if ( ! $avail['available'] ) {
			return self::error( 'tool_unavailable', $avail['message'] );
		}

		if ( ! current_user_can( $tool['capability'] ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to run this tool.', 'brownie' ) );
		}

		// Lenient context: ai_name / job_id / dry_run may arrive in the context (door level) or inside args.
		$ai_raw = '';
		if ( isset( $context['ai_name'] ) && is_string( $context['ai_name'] ) && '' !== trim( $context['ai_name'] ) && 'Unknown AI' !== $context['ai_name'] ) {
			$ai_raw = $context['ai_name'];
		} elseif ( isset( $args['ai_name'] ) && is_string( $args['ai_name'] ) && '' !== trim( $args['ai_name'] ) ) {
			$ai_raw = $args['ai_name'];
		}
		$ai_name = '' !== $ai_raw ? substr( sanitize_text_field( $ai_raw ), 0, 60 ) : 'Unknown AI';
		if ( '' === $ai_name ) {
			$ai_name = 'Unknown AI';
		}

		$dry_run = self::to_bool( $context['dry_run'] ?? false ) || self::to_bool( $args['dry_run'] ?? false );

		$job_id = '';
		if ( isset( $context['job_id'] ) && is_scalar( $context['job_id'] ) && '' !== trim( (string) $context['job_id'] ) ) {
			$job_id = trim( sanitize_text_field( (string) $context['job_id'] ) );
		} elseif ( isset( $args['job_id'] ) && is_scalar( $args['job_id'] ) ) {
			$job_id = trim( sanitize_text_field( (string) $args['job_id'] ) );
		}

		// Job tools take job_id as an argument; accept it from the context too.
		$schema_props = isset( $tool['input_schema']['properties'] ) ? (array) $tool['input_schema']['properties'] : array();
		if ( isset( $schema_props['job_id'] ) && empty( $args['job_id'] ) && '' !== $job_id ) {
			$args['job_id'] = $job_id;
		}

		$normalized = self::normalize_input( $args, $tool['input_schema'] );
		if ( is_wp_error( $normalized ) ) {
			return self::error( 'invalid_input', $normalized->get_error_message() );
		}

		if ( in_array( $tool_id, array( 'seo-update', 'seo-get', 'page-text' ), true ) && isset( $normalized['post_id'] ) ) {
			$target = get_post( (int) $normalized['post_id'] );
			if ( $target && ! Brownie_Adapters::is_allowed_post_type( $target->post_type ) ) {
				return self::error(
					'wrong_post_type',
					sprintf( __( 'Brownie only works on these content types: %s.', 'brownie' ), implode( ', ', Brownie_Adapters::allowed_post_types() ) )
				);
			}
		}

		// v2.2.2: Object-level permissions for built-in tools: reading a post needs read_post, changing one needs edit_post.
		if ( empty( $tool['external'] ) && isset( $normalized['post_id'] ) && (int) $normalized['post_id'] > 0 ) {
			$perm_post_id = (int) $normalized['post_id'];
			if ( get_post( $perm_post_id ) ) {
				$perm_cap = ( 'write' === $tool['kind'] ) ? 'edit_post' : 'read_post';
				if ( ! current_user_can( $perm_cap, $perm_post_id ) ) {
					return self::error( 'forbidden', __( 'You do not have permission to access this post.', 'brownie' ) );
				}
			}
		}
		// v2.2.2: Listing non-published content needs the post type's own capabilities.
		if ( in_array( $tool_id, array( 'list-pages', 'seo-list' ), true ) ) {
			$perm_status = isset( $normalized['status'] ) ? (string) $normalized['status'] : 'publish';
			$perm_type   = isset( $normalized['post_type'] ) ? (string) $normalized['post_type'] : 'page';
			$perm_object = get_post_type_object( $perm_type );
			if ( $perm_object && 'publish' !== $perm_status ) {
				$needs = array( $perm_object->cap->edit_others_posts );
				if ( in_array( $perm_status, array( 'private', 'any' ), true ) ) {
					$needs[] = $perm_object->cap->read_private_posts;
				}
				foreach ( $needs as $needed_cap ) {
					if ( ! current_user_can( $needed_cap ) ) {
						return self::error( 'forbidden', __( 'You do not have permission to list content with this status.', 'brownie' ) );
					}
				}
			}
		}

		if ( 'seo-update' === $tool_id && isset( $normalized['post_id'] ) ) {
			// v2-fix: a missing post is "not found", not "no permission".
			if ( ! get_post( (int) $normalized['post_id'] ) ) {
				return self::error( 'not_found', __( 'Post not found.', 'brownie' ) );
			}
			if ( ! current_user_can( 'edit_post', (int) $normalized['post_id'] ) ) {
				return self::error( 'forbidden', __( 'You do not have permission to edit this post.', 'brownie' ) );
			}
		}

		$is_write      = ( 'write' === $tool['kind'] );
		$is_manage_job = ! empty( $tool['manage_job'] );
		$auto_job      = false;

		// v2.2.0: Never let a "preview" of an extension write tool reach a callback that can't preview.
		if ( $is_write && $dry_run && ! empty( $tool['external'] ) && empty( $tool['supports_dry_run'] ) ) {
			return self::error( 'dry_run_unsupported', __( 'This companion tool cannot preview changes (it does not support dry runs). Nothing was changed.', 'brownie' ) );
		}

		if ( $is_write && ! $is_manage_job && ! $dry_run ) {
			$rate_check = self::check_rate_limit( self::count_planned_changes( $tool_id, $normalized ) );
			if ( is_wp_error( $rate_check ) ) {
				return self::error( 'rate_limited', $rate_check->get_error_message() );
			}
		}

		if ( $is_write && ! $is_manage_job ) {
			if ( '' !== $job_id ) {
				$job = self::get_job( $job_id );
				if ( ! $job || 'open' !== $job['status'] ) {
					return self::error( 'invalid_job', __( 'Provided job_id does not exist or is not open.', 'brownie' ) );
				}
			} else {
				$job_id   = self::create_job( $tool_id, $ai_name, get_current_user_id() );
				$auto_job = true;
			}
		}

		$exec_context = array(
			'tool'    => $tool_id,
			'ai_name' => $ai_name,
			'user_id' => get_current_user_id(),
			'job_id'  => $job_id,
			'dry_run' => $dry_run,
		);

		Brownie_Guard::set_inflight( $tool_id );

		try {
			$result = call_user_func( $tool['callback'], $normalized, $exec_context );
			Brownie_Guard::clear_inflight();
			// v2.2.2: Never trust the shape of a callback result (companion tools may return WP_Error or plain data).
			if ( is_wp_error( $result ) ) {
				$result = self::error( (string) $result->get_error_code(), $result->get_error_message() );
			} elseif ( ! is_array( $result ) || ! array_key_exists( 'ok', $result ) ) {
				$result = self::error( 'bad_tool_result', sprintf( __( 'Tool "%s" returned an invalid result. Companion tools must return Brownie_Core::ok() or Brownie_Core::error().', 'brownie' ), $tool_id ) );
			}
		} catch ( Throwable $e ) {
			Brownie_Guard::clear_inflight();
			self::insert_log(
				array(
					'job_id'      => $job_id,
					'tool'        => $tool_id,
					'object_type' => '',
					'object_id'   => 0,
					'field'       => '',
					'old_value'   => '',
					'new_value'   => '',
					'ai_name'     => $ai_name,
					'user_id'     => get_current_user_id(),
					'status'      => 'failed',
					'message'     => substr( $e->getMessage(), 0, 500 ),
				)
			);
			Brownie_Guard::record_error( $tool_id, $e->getMessage() );
			return self::error( 'tool_failed', sprintf( __( 'Tool error: %s', 'brownie' ), $e->getMessage() ) );
		}

		// v2: Set "AI at work" admin-bar badge transient on AI write calls (D-ADMIN-04).
		if ( $is_write && ! $dry_run && ! empty( $result['ok'] ) && 0 !== strpos( $ai_name, 'Manual:' ) ) { // v2-fix: not for dry runs.
			set_transient(
				'brownie_ai_active',
				array(
					'ai_name' => $ai_name,
					'tool'    => $tool_id,
					'time'    => gmdate( 'Y-m-d H:i:s' ),
				),
				5 * MINUTE_IN_SECONDS
			);
		}

		if ( $auto_job && '' !== $job_id ) {
			if ( $dry_run || empty( $result['ok'] ) ) {
				self::mark_job_finished( $job_id );
			} else {
				$watchdog = Brownie_Guard::run_watchdog( $job_id );
				// A failed watchdog already undid the job and set status "watchdog_failed"; don't overwrite it.
				if ( ! empty( $watchdog['passed'] ) || ! empty( $watchdog['inconclusive'] ) ) {
					self::mark_job_finished( $job_id, $watchdog );
				}
				if ( isset( $result['data'] ) && is_array( $result['data'] ) ) {
					$result['data']['job_id']   = $job_id;
					$result['data']['watchdog'] = $watchdog;
				}
			}
		}

		return $result;
	}

	public static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (bool) (int) $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( 'true', 'yes', 'on' ), true );
		}
		return false;
	}

	public static function normalize_input( $input, array $schema, int $depth = 0 ) {
		if ( $depth > self::MAX_INPUT_DEPTH ) {
			return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
		}
		if ( is_object( $input ) ) {
			$input = (array) $input;
		}
		if ( ! is_array( $input ) ) {
			if ( null === $input || '' === $input ) {
				$input = array();
			} else {
				return new WP_Error( 'invalid_input', __( 'Input must be an object.', 'brownie' ) );
			}
		}

		$properties = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
		$required   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$output     = array();

		foreach ( $properties as $key => $prop ) {
			if ( array_key_exists( $key, $input ) ) {
				$val = self::coerce_value( $input[ $key ], is_array( $prop ) ? $prop : array(), (string) $key, $depth );
				if ( is_wp_error( $val ) ) {
					return $val;
				}
				$output[ $key ] = $val;
			} elseif ( is_array( $prop ) && array_key_exists( 'default', $prop ) ) {
				$output[ $key ] = $prop['default'];
			}
		}

		// Keep strict property filtering ON by default; allow extra keys only when explicitly opted in.
		if ( isset( $schema['additionalProperties'] ) && true === $schema['additionalProperties'] ) {
			foreach ( $input as $raw_key => $raw_val ) {
				if ( is_string( $raw_key ) && array_key_exists( $raw_key, $properties ) ) {
					continue;
				}
				$clean_key = self::clean_additional_key( (string) $raw_key );
				if ( '' === $clean_key || array_key_exists( $clean_key, $properties ) || array_key_exists( $clean_key, $output ) ) {
					continue;
				}
				$sanitized_val = self::sanitize_additional_value( $raw_val, $depth + 1 );
				if ( is_wp_error( $sanitized_val ) ) {
					return $sanitized_val;
				}
				$output[ $clean_key ] = $sanitized_val;
			}
		}

		foreach ( $required as $req_key ) {
			// v2: Support allow_empty on required string fields (e.g. find-replace "replace").
			$allow_empty = ! empty( $properties[ $req_key ]['allow_empty'] );
			if ( ! array_key_exists( $req_key, $output ) || null === $output[ $req_key ] || ( '' === $output[ $req_key ] && ! $allow_empty ) || ( is_array( $output[ $req_key ] ) && empty( $output[ $req_key ] ) ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Missing required field: %s', 'brownie' ), $req_key ) );
			}
		}

		return $output;
	}

	// v2.2.2: Keep keys as written (e.g. "ProductSKU") when they are plain identifiers; otherwise fall back to sanitize_key().
	private static function clean_additional_key( string $key ): string {
		if ( preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $key ) ) {
			return $key;
		}
		return sanitize_key( $key );
	}

	private static function sanitize_additional_value( $value, int $depth ) {
		if ( $depth > self::MAX_INPUT_DEPTH ) {
			return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return wp_check_invalid_utf8( $value );
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			if ( array() === $value ) {
				return array();
			}
			$is_list = ( array_values( $value ) === $value );
			$out     = array();
			foreach ( $value as $k => $v ) {
				$clean = self::sanitize_additional_value( $v, $depth + 1 );
				if ( is_wp_error( $clean ) ) {
					return $clean;
				}
				if ( $is_list ) {
					$out[] = $clean;
				} else {
					$sk = self::clean_additional_key( (string) $k );
					if ( '' !== $sk ) {
						$out[ $sk ] = $clean;
					}
				}
			}
			return $out;
		}
		return new WP_Error( 'invalid_input', __( 'Unsupported value type in input.', 'brownie' ) );
	}

	private static function coerce_value( $value, array $schema, string $path, int $depth = 0 ) {
		$type = $schema['type'] ?? 'string';

		if ( 'integer' === $type || 'number' === $type ) {
			if ( is_bool( $value ) || is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a number.', 'brownie' ), $path ) );
			}
			if ( is_string( $value ) ) {
				$value = trim( $value );
			}
			if ( ! is_numeric( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be numeric.', 'brownie' ), $path ) );
			}
			$num = ( 'integer' === $type ) ? (int) $value : (float) $value;
			if ( isset( $schema['minimum'] ) && $num < $schema['minimum'] ) {
				$num = ( 'integer' === $type ) ? (int) $schema['minimum'] : (float) $schema['minimum'];
			}
			if ( isset( $schema['maximum'] ) && $num > $schema['maximum'] ) {
				$num = ( 'integer' === $type ) ? (int) $schema['maximum'] : (float) $schema['maximum'];
			}
			if ( isset( $schema['enum'] ) && ! in_array( $num, $schema['enum'], true ) ) {
				return new WP_Error(
					'invalid_input',
					sprintf( __( 'Field "%1$s" must be one of: %2$s.', 'brownie' ), $path, implode( ', ', $schema['enum'] ) )
				);
			}
			return $num;
		}

		if ( 'boolean' === $type ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			if ( is_numeric( $value ) ) {
				return (bool) (int) $value;
			}
			if ( is_string( $value ) ) {
				$low = strtolower( trim( $value ) );
				if ( in_array( $low, array( 'true', '1', 'yes', 'on' ), true ) ) {
					return true;
				}
				if ( in_array( $low, array( 'false', '0', 'no', 'off', '' ), true ) ) {
					return false;
				}
			}
			return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a boolean.', 'brownie' ), $path ) );
		}

		if ( 'string' === $type ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be a string.', 'brownie' ), $path ) );
			}
			// v2: Preserve exact text when allow_empty is set (e.g. find/replace strings), else trim.
			$str = ! empty( $schema['preserve_whitespace'] ) ? (string) $value : trim( (string) $value );
			if ( isset( $schema['enum'] ) && ! in_array( $str, $schema['enum'], true ) ) {
				return new WP_Error(
					'invalid_input',
					sprintf( __( 'Field "%1$s" must be one of: %2$s.', 'brownie' ), $path, implode( ', ', $schema['enum'] ) )
				);
			}
			return $str;
		}

		if ( 'object' === $type ) {
			if ( is_object( $value ) ) {
				$value = (array) $value;
			}
			if ( ! is_array( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be an object.', 'brownie' ), $path ) );
			}
			return self::normalize_input( $value, $schema, $depth + 1 );
		}

		if ( 'array' === $type ) {
			if ( $depth + 1 > self::MAX_INPUT_DEPTH ) {
				return new WP_Error( 'invalid_input', __( 'Input exceeds maximum nesting depth.', 'brownie' ) );
			}
			if ( ! is_array( $value ) ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must be an array.', 'brownie' ), $path ) );
			}
			$list = array_values( $value );
			if ( isset( $schema['minItems'] ) && count( $list ) < (int) $schema['minItems'] ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%1$s" requires at least %2$d item(s).', 'brownie' ), $path, (int) $schema['minItems'] ) );
			}
			if ( isset( $schema['maxItems'] ) && count( $list ) > (int) $schema['maxItems'] ) {
				return new WP_Error( 'invalid_input', sprintf( __( 'Field "%1$s" allows at most %2$d item(s).', 'brownie' ), $path, (int) $schema['maxItems'] ) );
			}
			if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				$out = array();
				foreach ( $list as $idx => $item ) {
					$coerced = self::coerce_value( $item, $schema['items'], $path . '[' . $idx . ']', $depth + 1 );
					if ( is_wp_error( $coerced ) ) {
						return $coerced;
					}
					$out[] = $coerced;
				}
				return $out;
			}
			return $list;
		}

		return $value;
	}

	/** How many field changes a write call will make (used by the speed limit). */
	private static function count_planned_changes( string $tool_id, array $args ): int {
		if ( 'seo-update' === $tool_id ) {
			$n = 0;
			// v2: Include robots and social_image in planned change count.
			foreach ( array( 'title', 'description', 'focus_keyword', 'canonical', 'robots', 'social_image' ) as $f ) {
				if ( array_key_exists( $f, $args ) ) {
					++$n;
				}
			}
			return max( 1, $n );
		}
		if ( 'images-update' === $tool_id ) {
			$n = 0;
			foreach ( (array) ( $args['images'] ?? array() ) as $img ) {
				foreach ( array( 'alt', 'title', 'caption' ) as $f ) {
					if ( is_array( $img ) && array_key_exists( $f, $img ) ) {
						++$n;
					}
				}
			}
			return max( 1, $n );
		}
		// v2: Count planned changes for business-info-update, cache-clear, and find-replace.
		if ( 'business-info-update' === $tool_id ) {
			$n = 0;
			foreach ( Brownie_Adapters::business_fields() as $f ) {
				if ( array_key_exists( $f, $args ) ) {
					++$n;
				}
			}
			return max( 1, $n );
		}
		if ( 'cache-clear' === $tool_id ) {
			$targets = isset( $args['targets'] ) && is_array( $args['targets'] ) ? $args['targets'] : array( 'all-detected' );
			if ( in_array( 'all-detected', $targets, true ) ) {
				return max( 1, count( Brownie_Adapters::detect_caches() ) );
			}
			return max( 1, count( $targets ) );
		}
		if ( 'find-replace' === $tool_id ) {
			if ( ! empty( $args['post_ids'] ) && is_array( $args['post_ids'] ) ) {
				return max( 1, min( 50, count( $args['post_ids'] ) ) );
			}
			return 1;
		}

		// Allow an approved extension to report planned changes for rate limiting.
		$tool = Brownie_Registry::get_tool( $tool_id );
		if ( is_array( $tool ) && ! empty( $tool['external'] ) && ! empty( $tool['extension'] ) ) {
			$ext = Brownie_Registry::get_extension( (string) $tool['extension'] );
			if ( $ext && ! empty( $ext['count_changes'] ) && is_callable( $ext['count_changes'] ) ) {
				try {
					$count = call_user_func( $ext['count_changes'], $tool_id, $args );
					if ( is_numeric( $count ) ) {
						return max( 1, (int) $count );
					}
				} catch ( Throwable $e ) {
					unset( $e );
				}
			}
		}

		return 1;
	}

	/**
	 * Speed limit: counts each applied field change (undo and dry runs don't count).
	 * The whole call must fit, so a call is never done halfway.
	 */
	// v2: Made public so find-replace can verify exact field count before applying writes.
	public static function check_rate_limit( int $planned = 1 ) {
		$settings = brownie_get_settings();
		$windows  = array(
			array( 60, (int) $settings['rate_per_minute'], __( 'Per-minute', 'brownie' ) ),
			array( 3600, (int) $settings['rate_per_hour'], __( 'Hourly', 'brownie' ) ),
		);

		foreach ( $windows as $w ) {
			list( $seconds, $limit, $label ) = $w;
			if ( $planned > $limit ) {
				return new WP_Error(
					'rate_limited',
					sprintf(
						/* translators: 1: window label, 2: planned changes, 3: limit */
						__( '%1$s limit: this call would make %2$d changes but the limit is %3$d. Split it into smaller calls.', 'brownie' ),
						$label,
						$planned,
						$limit
					)
				);
			}
			$wait = self::rate_wait( $seconds, $limit, $planned );
			if ( $wait > 0 ) {
				return new WP_Error(
					'rate_limited',
					sprintf(
						/* translators: 1: window label, 2: planned changes, 3: seconds */
						__( '%1$s write limit reached (this call needs room for %2$d changes). Try again in %3$d second(s).', 'brownie' ),
						$label,
						$planned,
						$wait
					)
				);
			}
		}
		return true;
	}

	/** Seconds to wait until $planned more changes fit in the window; 0 if they fit now. */
	private static function rate_wait( int $seconds, int $limit, int $planned ): int {
		global $wpdb;
		$log_table = brownie_table_log();
		$now       = time();
		$cut       = gmdate( 'Y-m-d H:i:s', $now - $seconds );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut ) );
		$over  = $count + $planned - $limit;
		if ( $over <= 0 ) {
			return 0;
		}
		// The window frees up once the $over oldest changes in it have aged out.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$time = $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s ORDER BY created_at ASC, id ASC LIMIT 1 OFFSET %d", 'applied', 'undo', $cut, $over - 1 ) );
		return $time ? max( 1, $seconds - ( $now - (int) strtotime( $time . ' UTC' ) ) ) : $seconds;
	}

	// v2: Helper to read current usage counts for the Dashboard speed meter (A5).
	public static function get_rate_usage(): array {
		global $wpdb;
		$log_table = brownie_table_log();
		$now       = time();
		$cut_min   = gmdate( 'Y-m-d H:i:s', $now - 60 );
		$cut_hour  = gmdate( 'Y-m-d H:i:s', $now - 3600 );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$minute = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut_min ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hour   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE status = %s AND tool != %s AND created_at >= %s", 'applied', 'undo', $cut_hour ) );

		return array(
			'minute' => $minute,
			'hour'   => $hour,
		);
	}

	public static function create_job( string $label, string $ai_name, int $user_id ): string {
		global $wpdb;

		$job_id = 'job_' . bin2hex( random_bytes( 8 ) );
		$wpdb->insert(
			brownie_table_jobs(),
			array(
				'job_id'       => $job_id,
				'ai_name'      => substr( $ai_name, 0, 60 ),
				'label'        => substr( sanitize_text_field( $label ), 0, 190 ),
				'user_id'      => $user_id,
				'status'       => 'open',
				'change_count' => 0,
				'watchdog'     => null,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'finished_at'  => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
		return $job_id;
	}

	public static function get_job( string $job_id ): ?array {
		global $wpdb;
		$table = brownie_table_jobs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE job_id = %s", $job_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	public static function mark_job_finished( string $job_id, ?array $watchdog = null, string $status = 'finished' ): void {
		global $wpdb;
		$data   = array(
			'status'      => $status,
			'finished_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		$format = array( '%s', '%s' );
		if ( null !== $watchdog ) {
			$data['watchdog'] = wp_json_encode( $watchdog );
			$format[]         = '%s';
		}
		$wpdb->update( brownie_table_jobs(), $data, array( 'job_id' => $job_id ), $format, array( '%s' ) );
	}

	public static function insert_log( array $entry ): int {
		global $wpdb;
		$wpdb->insert(
			brownie_table_log(),
			array(
				'job_id'      => (string) ( $entry['job_id'] ?? '' ),
				'tool'        => (string) ( $entry['tool'] ?? '' ),
				'object_type' => (string) ( $entry['object_type'] ?? '' ),
				'object_id'   => (int) ( $entry['object_id'] ?? 0 ),
				'object_key'  => substr( (string) ( $entry['object_key'] ?? '' ), 0, 191 ),
				'field'       => (string) ( $entry['field'] ?? '' ),
				'old_value'   => (string) ( $entry['old_value'] ?? '' ),
				'new_value'   => (string) ( $entry['new_value'] ?? '' ),
				'ai_name'     => (string) ( $entry['ai_name'] ?? '' ),
				'user_id'     => (int) ( $entry['user_id'] ?? 0 ),
				'status'      => (string) ( $entry['status'] ?? '' ),
				'message'     => isset( $entry['message'] ) ? (string) $entry['message'] : null,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'undone_at'   => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	public static function apply_field_change( array $params ): array {
		global $wpdb;

		$context      = $params['context'];
		$object_type  = $params['object_type'];
		$object_id    = (int) $params['object_id'];
		$object_key   = isset( $params['object_key'] ) ? (string) $params['object_key'] : ''; // v2.2.2
		$field        = $params['field'];
		$new_value    = (string) $params['new_value'];
		$has_expected = ! empty( $params['has_expected'] );
		$expected_old = $has_expected ? (string) $params['expected_old'] : '';
		$reader       = $params['reader'];
		$writer       = $params['writer'];

		$current = (string) call_user_func( $reader );

		if ( $has_expected && $expected_old !== $current ) {
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'skipped_old_mismatch',
					'message'     => __( 'Expected old value does not match current value.', 'brownie' ),
				)
			);
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $current,
				'status'    => 'skipped_old_mismatch',
				'change_id' => $change_id,
			);
		}

		if ( ! empty( $context['dry_run'] ) ) {
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'dry_run',
					'message'     => __( 'Dry run preview.', 'brownie' ),
				)
			);
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $current,
				'status'    => 'dry_run',
				'change_id' => $change_id,
			);
		}

		call_user_func( $writer, $new_value );
		$read_back = (string) call_user_func( $reader );

		if ( $read_back !== $new_value ) {
			// Don't leave an unverified value on the site: put the old value back.
			call_user_func( $writer, $current );
			$restored  = ( (string) call_user_func( $reader ) === $current );
			$change_id = self::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'object_key'  => $object_key,
					'field'       => $field,
					'old_value'   => $current,
					'new_value'   => $new_value,
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'failed',
					'message'     => sprintf(
						/* translators: 1: value read back, 2: restore result */
						__( 'Read-back value differed from written value (read back: "%1$s"). Old value %2$s.', 'brownie' ),
						substr( $read_back, 0, 200 ),
						$restored ? __( 'restored', 'brownie' ) : __( 'could NOT be restored — check this field by hand', 'brownie' )
					),
				)
			);
			Brownie_Guard::record_error( $context['tool'], 'Read-back verification failed for ' . $field );
			return array(
				'field'     => $field,
				'old'       => $current,
				'new'       => $new_value,
				'read_back' => $read_back,
				'restored'  => $restored,
				'status'    => 'failed',
				'change_id' => $change_id,
			);
		}

		$change_id = self::insert_log(
			array(
				'job_id'      => $context['job_id'],
				'tool'        => $context['tool'],
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'object_key'  => $object_key,
				'field'       => $field,
				'old_value'   => $current,
				'new_value'   => $new_value,
				'ai_name'     => $context['ai_name'],
				'user_id'     => $context['user_id'],
				'status'      => 'applied',
				'message'     => null,
			)
		);

		if ( '' !== $context['job_id'] ) {
			$jobs_table = brownie_table_jobs();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
		}

		// v2: Auto-purge page cache after applied change on a post.
		if ( 'post' === $object_type && $object_id > 0 && function_exists( 'brownie_maybe_purge_post' ) ) {
			brownie_maybe_purge_post( $object_id );
		}

		$out = array(
			'field'     => $field,
			'old'       => $current,
			'new'       => $new_value,
			'read_back' => $read_back,
			'status'    => 'applied',
			'change_id' => $change_id,
		);
		if ( isset( $params['requested'] ) && (string) $params['requested'] !== $new_value ) {
			$out['adjusted'] = __( 'The value was cleaned before saving (tags or extra spaces removed, or length cut). "new" shows what was saved.', 'brownie' );
		}
		return $out;
	}

	public static function undo_change( int $change_id, string $ai_name = 'Admin', int $user_id = 0 ): array {
		global $wpdb;

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$log_table}` WHERE id = %d", $change_id ), ARRAY_A );

		if ( ! $row ) {
			return self::error( 'not_found', __( 'Log entry not found.', 'brownie' ) );
		}
		if ( 'applied' !== $row['status'] ) {
			return self::error( 'invalid_input', __( 'Only applied changes can be undone.', 'brownie' ) );
		}

		$object_type = (string) $row['object_type'];
		$object_id   = (int) $row['object_id'];
		$object_key  = (string) ( $row['object_key'] ?? '' ); // v2.2.2
		$field       = (string) $row['field'];
		$old_value   = (string) $row['old_value'];
		$new_value   = (string) $row['new_value'];

		// v2: Cache clears are not undoable (D-MAINT-01).
		if ( 'cache' === $object_type ) {
			return self::error( 'not_undoable', __( 'Cache clears cannot be undone (there is nothing to restore).', 'brownie' ) );
		}

		if ( in_array( $object_type, array( 'post', 'attachment' ), true ) && $user_id > 0 && ! user_can( $user_id, 'edit_post', $object_id ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to undo changes on this post.', 'brownie' ) );
		}
		// v2: Permission check for option undo.
		if ( 'option' === $object_type && $user_id > 0 && ! user_can( $user_id, 'edit_others_posts' ) ) {
			return self::error( 'forbidden', __( 'You do not have permission to undo business info changes.', 'brownie' ) );
		}

		// Fail-closed permission gate for approved extension object types.
		if ( ! in_array( $object_type, array( 'post', 'attachment', 'redirect', 'option' ), true ) ) {
			$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
			if ( ! $ext || empty( $ext['can_undo'] ) || ! is_callable( $ext['can_undo'] ) ) {
				return self::error( 'forbidden', __( 'Undo is not permitted for this object type.', 'brownie' ) );
			}
			try {
				$allowed = call_user_func( $ext['can_undo'], $user_id, $object_type, $object_id, $field, $object_key );
			} catch ( Throwable $e ) {
				return self::error( 'forbidden', __( 'You do not have permission to undo this change.', 'brownie' ) );
			}
			if ( true !== $allowed ) {
				return self::error( 'forbidden', __( 'You do not have permission to undo this change.', 'brownie' ) );
			}
		}

		$current = self::read_object_field( $object_type, $object_id, $field, $object_key );
		if ( is_wp_error( $current ) ) {
			return self::error( $current->get_error_code(), $current->get_error_message() );
		}

		if ( (string) $current !== $new_value ) {
			return self::error( 'changed_since', __( 'Cannot undo because the current value was changed after Brownie edited it.', 'brownie' ) );
		}

		$write_res = self::write_object_field( $object_type, $object_id, $field, $old_value, $object_key );
		if ( is_wp_error( $write_res ) ) {
			return self::error( $write_res->get_error_code(), $write_res->get_error_message() );
		}

		$read_back = self::read_object_field( $object_type, $object_id, $field, $object_key );
		if ( is_wp_error( $read_back ) || (string) $read_back !== $old_value ) {
			return self::error( 'undo_failed', __( 'Undo write could not be verified on read-back.', 'brownie' ) );
		}

		// v2: Auto-purge page cache after undoing a post change.
		if ( 'post' === $object_type && $object_id > 0 && function_exists( 'brownie_maybe_purge_post' ) ) {
			brownie_maybe_purge_post( $object_id );
		}

		$wpdb->update(
			$log_table,
			array(
				'status'    => 'undone',
				'undone_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $change_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		$undo_log_id = self::insert_log(
			array(
				'job_id'      => $row['job_id'],
				'tool'        => 'undo',
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'object_key'  => $object_key,
				'field'       => $field,
				'old_value'   => $new_value,
				'new_value'   => $old_value,
				'ai_name'     => $ai_name,
				'user_id'     => $user_id,
				'status'      => 'applied',
				'message'     => sprintf( __( 'Undid change #%d', 'brownie' ), $change_id ),
			)
		);

		return self::ok(
			array(
				'undone_change_id' => $change_id,
				'undo_log_id'      => $undo_log_id,
				'object_type'      => $object_type,
				'object_id'        => $object_id,
				'field'            => $field,
				'restored_value'   => $old_value,
			)
		);
	}

	public static function undo_job( string $job_id, string $ai_name = 'Admin', int $user_id = 0 ): array {
		global $wpdb;

		$job = self::get_job( $job_id );
		if ( ! $job ) {
			return self::error( 'not_found', __( 'Job not found.', 'brownie' ) );
		}

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM `{$log_table}` WHERE job_id = %s AND status = %s AND tool != %s ORDER BY id DESC", $job_id, 'applied', 'undo' ), ARRAY_A );

		$undone  = array();
		$refused = array();

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$cid = (int) $row['id'];
				$res = self::undo_change( $cid, $ai_name, $user_id );
				if ( $res['ok'] ) {
					$undone[] = $cid;
				} else {
					$refused[] = array(
						'change_id' => $cid,
						'code'      => $res['error']['code'] ?? 'error',
						'message'   => $res['error']['message'] ?? '',
					);
				}
			}
		}

		self::mark_job_finished( $job_id, null, 'undone' );

		return self::ok(
			array(
				'job_id'  => $job_id,
				'undone'  => $undone,
				'refused' => $refused,
			)
		);
	}

	private static function read_object_field( string $object_type, int $object_id, string $field, string $object_key = '' ) {
		if ( 'post' === $object_type ) {
			$post = get_post( $object_id );
			if ( ! $post ) {
				return new WP_Error( 'not_found', __( 'Post no longer exists.', 'brownie' ) );
			}
			// v2: Support content and elementor_data undo read-back.
			if ( 'content' === $field ) {
				return (string) $post->post_content;
			}
			if ( 'elementor_data' === $field ) {
				return (string) get_post_meta( $object_id, '_elementor_data', true );
			}
			return Brownie_Adapters::get_seo_field( $object_id, $field );
		}

		if ( 'attachment' === $object_type ) {
			$post = get_post( $object_id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return new WP_Error( 'not_found', __( 'Attachment no longer exists.', 'brownie' ) );
			}
			if ( 'alt' === $field ) {
				return (string) get_post_meta( $object_id, '_wp_attachment_image_alt', true );
			}
			if ( 'title' === $field ) {
				return (string) $post->post_title;
			}
			if ( 'caption' === $field ) {
				return (string) $post->post_excerpt;
			}
			return new WP_Error( 'invalid_input', __( 'Unknown attachment field.', 'brownie' ) );
		}

		if ( 'redirect' === $object_type ) {
			if ( ! Brownie_Adapters::redirects_available() ) {
				return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
			}
			$redirection = Brownie_Adapters::get_redirect( $object_id );
			if ( ! $redirection ) {
				return new WP_Error( 'not_found', __( 'Redirect not found.', 'brownie' ) );
			}
			if ( 'status' === $field ) {
				return (string) ( $redirection['status'] ?? '' );
			}
			return new WP_Error( 'invalid_input', __( 'Unknown redirect field.', 'brownie' ) );
		}

		// v2: Support business info option read-back.
		if ( 'option' === $object_type ) {
			if ( ! in_array( $field, Brownie_Adapters::business_fields(), true ) ) {
				return new WP_Error( 'invalid_input', __( 'Unknown business info field.', 'brownie' ) );
			}
			return Brownie_Adapters::get_business_field( $field );
		}

		$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
		if ( ! $ext || empty( $ext['read_object'] ) || ! is_callable( $ext['read_object'] ) ) {
			return new WP_Error( 'invalid_input', __( 'Unknown object type.', 'brownie' ) );
		}

		try {
			$val = call_user_func( $ext['read_object'], $object_type, $object_id, $field, $object_key );
		} catch ( Throwable $e ) {
			return new WP_Error( 'undo_failed', $e->getMessage() );
		}

		if ( is_wp_error( $val ) ) {
			return $val;
		}
		if ( null === $val || false === $val ) {
			return new WP_Error( 'not_found', __( 'Object or field could not be read.', 'brownie' ) );
		}
		if ( ! is_scalar( $val ) ) {
			return new WP_Error( 'undo_failed', __( 'Extension returned an invalid value on read-back.', 'brownie' ) );
		}
		return (string) $val;
	}

	private static function write_object_field( string $object_type, int $object_id, string $field, string $value, string $object_key = '' ) {
		if ( 'post' === $object_type ) {
			// v2: Support content and elementor_data undo writes.
			if ( 'content' === $field ) {
				// v2-fix: exact write (see Brownie_Adapters::write_post_content()).
				return Brownie_Adapters::write_post_content( $object_id, $value );
			}
			if ( 'elementor_data' === $field ) {
				if ( '' === $value ) {
					delete_post_meta( $object_id, '_elementor_data' );
				} else {
					update_post_meta( $object_id, '_elementor_data', wp_slash( $value ) );
				}
				Brownie_Adapters::clear_elementor_post_css( $object_id );
				clean_post_cache( $object_id );
				return true;
			}
			$res = Brownie_Adapters::set_seo_field( $object_id, $field, $value );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return true;
		}

		if ( 'attachment' === $object_type ) {
			if ( in_array( $field, array( 'alt', 'title', 'caption' ), true ) ) {
				// Undo writes the logged old value back as-is (it was read from the database).
				Brownie_Adapters::write_attachment_field( $object_id, $field, $value );
				return true;
			}
			return new WP_Error( 'invalid_input', __( 'Unknown attachment field.', 'brownie' ) );
		}

		if ( 'redirect' === $object_type ) {
			if ( 'status' === $field ) {
				$status = ( 'active' === $value ) ? 'active' : 'inactive';
				return Brownie_Adapters::set_redirect_status( $object_id, $status );
			}
			return new WP_Error( 'invalid_input', __( 'Unknown redirect field.', 'brownie' ) );
		}

		// v2: Support business info option writes.
		if ( 'option' === $object_type ) {
			if ( ! in_array( $field, Brownie_Adapters::business_fields(), true ) ) {
				return new WP_Error( 'invalid_input', __( 'Unknown business info field.', 'brownie' ) );
			}
			Brownie_Adapters::set_business_field( $field, $value );
			return true;
		}

		$ext = Brownie_Registry::get_extension_for_object_type( $object_type );
		if ( ! $ext || empty( $ext['write_object'] ) || ! is_callable( $ext['write_object'] ) ) {
			return new WP_Error( 'invalid_input', __( 'Unknown object type.', 'brownie' ) );
		}

		try {
			$res = call_user_func( $ext['write_object'], $object_type, $object_id, $field, $value, $object_key );
		} catch ( Throwable $e ) {
			return new WP_Error( 'undo_failed', $e->getMessage() );
		}

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( false === $res ) {
			return new WP_Error( 'undo_failed', __( 'Extension failed to restore the previous value.', 'brownie' ) );
		}
		return true;
	}
}

/* ===================== SECTION 04b: EXTENSION API (FOR COMPANION PLUGINS) ===================== */

/**
 * v2.2.2: The supported way for companion plugins to change data through Brownie.
 * change() reads the current value, honours dry runs, writes, reads back (restoring on mismatch),
 * and logs the change so it can be previewed, undone and checked by the Watchdog.
 */
final class Brownie_Extension_API {

	public static function ok( $data ): array {
		return Brownie_Core::ok( $data );
	}

	public static function error( string $code, string $message ): array {
		return Brownie_Core::error( $code, $message );
	}

	/**
	 * @param array $context The $context your tool callback received (do not build it yourself).
	 * @param array $change  object_type (string, owned by your extension), object_id (int, optional),
	 *                       object_key (string up to 191 chars, optional, for text-keyed objects), field (string up to 60 chars),
	 *                       new_value (string), expected_old (string, optional), read (callable(): string),
	 *                       write (callable( string $value ): mixed).
	 * @return array|WP_Error One row: field, old, new, read_back, status (applied|dry_run|skipped_old_mismatch|failed), change_id.
	 */
	public static function change( array $context, array $change ) {
		$tool_id = isset( $context['tool'] ) ? (string) $context['tool'] : '';
		$tool    = '' !== $tool_id ? Brownie_Registry::get_tool( $tool_id ) : null;
		if ( ! is_array( $tool ) || empty( $tool['external'] ) || 'write' !== $tool['kind'] ) {
			return new WP_Error( 'invalid_context', __( 'Brownie_Extension_API::change() must be called from an approved companion write tool, with the context Brownie passed to it.', 'brownie' ) );
		}
		if ( ! isset( $context['job_id'], $context['ai_name'], $context['user_id'] ) || ! array_key_exists( 'dry_run', $context ) ) {
			return new WP_Error( 'invalid_context', __( 'The Brownie context is incomplete.', 'brownie' ) );
		}
		$object_type = isset( $change['object_type'] ) ? sanitize_key( (string) $change['object_type'] ) : '';
		$ext         = '' !== $object_type ? Brownie_Registry::get_extension_for_object_type( $object_type ) : null;
		if ( ! $ext || $ext['plugin'] !== $tool['extension'] ) {
			return new WP_Error( 'invalid_object_type', __( 'This object type is not registered by the extension that owns this tool.', 'brownie' ) );
		}
		$field = isset( $change['field'] ) ? (string) $change['field'] : '';
		if ( '' === $field || strlen( $field ) > 60 ) {
			return new WP_Error( 'invalid_field', __( 'Field must be 1 to 60 characters.', 'brownie' ) );
		}
		$object_key = isset( $change['object_key'] ) ? (string) $change['object_key'] : '';
		if ( strlen( $object_key ) > 191 ) {
			return new WP_Error( 'invalid_object_key', __( 'object_key must be at most 191 characters.', 'brownie' ) );
		}
		if ( empty( $change['read'] ) || ! is_callable( $change['read'] ) || empty( $change['write'] ) || ! is_callable( $change['write'] ) ) {
			return new WP_Error( 'invalid_callbacks', __( 'Both read and write callbacks are required.', 'brownie' ) );
		}
		if ( ! array_key_exists( 'new_value', $change ) || ! is_scalar( $change['new_value'] ) ) {
			return new WP_Error( 'invalid_value', __( 'new_value must be a string or number.', 'brownie' ) );
		}

		return Brownie_Core::apply_field_change(
			array(
				'context'      => $context,
				'object_type'  => $object_type,
				'object_id'    => isset( $change['object_id'] ) ? max( 0, (int) $change['object_id'] ) : 0,
				'object_key'   => $object_key,
				'field'        => $field,
				'new_value'    => (string) $change['new_value'],
				'has_expected' => array_key_exists( 'expected_old', $change ),
				'expected_old' => array_key_exists( 'expected_old', $change ) ? (string) $change['expected_old'] : '',
				'reader'       => $change['read'],
				'writer'       => $change['write'],
			)
		);
	}
}

/* ===================== SECTION 05: SELF-PROTECTION (CRASH GUARD, ERROR LIMIT, WATCHDOG, ALERTS) ===================== */

class Brownie_Guard {

	public static function set_inflight( string $tool_id ): void {
		update_option(
			'brownie_inflight',
			array(
				'tool'    => $tool_id,
				'started' => time(),
			),
			false
		);
	}

	public static function clear_inflight(): void {
		delete_option( 'brownie_inflight' );
	}

	/** Refreshes the in-flight timer during long, healthy loops so they aren't mistaken for a dead request. */
	public static function touch_inflight(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( is_array( $inflight ) && ! empty( $inflight['tool'] ) ) {
			$inflight['started'] = time();
			update_option( 'brownie_inflight', $inflight, false );
		}
	}

	/** One watchdog request. Returns '' when the page looks fine, else a reason. Sets $network_error. */
	// v2: Public so the Dashboard self-test can verify loopback connectivity (B2).
	public static function check_url( string $target, bool $must_exist, ?bool &$network_error = null ): string {
		$network_error = false;
		$response      = wp_remote_get(
			add_query_arg( 'brownie_check', time() . wp_rand( 100, 999 ), $target ),
			array(
				'timeout'     => 8, // v2.2.2: was 15; the whole watchdog now has a time budget.
				'redirection' => 3,
			)
		);
		if ( is_wp_error( $response ) ) {
			$network_error = true;
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code >= 500 ) {
			return sprintf( 'HTTP %d', $code );
		}
		if ( 404 === $code && $must_exist ) {
			return 'HTTP 404';
		}
		// v2.2.2: A near-empty 200 page is a blank white screen; a short 404/3xx answer is normal, so only check 2xx.
		if ( $code >= 200 && $code < 300 && strlen( $body ) < 500 ) {
			return sprintf( 'Response body too short (%d bytes)', strlen( $body ) );
		}
		if ( false !== stripos( $body, 'There has been a critical error' ) ) {
			return 'Critical error text detected in response';
		}
		return '';
	}

	public static function on_shutdown(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( ! is_array( $inflight ) || empty( $inflight['tool'] ) ) {
			return;
		}
		$err = error_get_last();
		if ( ! is_array( $err ) ) {
			return;
		}
		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR );
		if ( in_array( (int) $err['type'], $fatal_types, true ) ) {
			$msg = sprintf( '%s (%s:%d)', $err['message'] ?? 'Fatal error', basename( (string) ( $err['file'] ?? '' ) ), (int) ( $err['line'] ?? 0 ) );
			self::disable_tool( (string) $inflight['tool'], 'crash', $msg );
			self::clear_inflight();
		}
	}

	public static function check_stale_inflight(): void {
		$inflight = get_option( 'brownie_inflight', false );
		if ( ! is_array( $inflight ) || empty( $inflight['tool'] ) || empty( $inflight['started'] ) ) {
			return;
		}
		if ( ( time() - (int) $inflight['started'] ) > 120 ) {
			self::disable_tool(
				(string) $inflight['tool'],
				'crash',
				__( 'Tool did not finish within 120 seconds (request died or timed out).', 'brownie' )
			);
			self::clear_inflight();
		}
	}

	public static function record_error( string $tool_id, string $message ): void {
		$guard = brownie_get_guard();
		$now   = time();
		$list  = isset( $guard['errors'][ $tool_id ] ) && is_array( $guard['errors'][ $tool_id ] ) ? $guard['errors'][ $tool_id ] : array();
		$list  = array_values(
			array_filter(
				$list,
				static function ( $ts ) use ( $now ) {
					return ( $now - (int) $ts ) <= 3600;
				}
			)
		);
		$list[]                      = $now;
		$guard['errors'][ $tool_id ] = $list;
		brownie_update_guard( $guard );

		if ( count( $list ) >= 5 ) {
			self::disable_tool( $tool_id, 'too_many_errors', $message );
		}
	}

	public static function disable_tool( string $tool_id, string $reason, string $message ): void {
		$guard = brownie_get_guard();

		$guard['disabled'][ $tool_id ] = array(
			'reason'  => $reason,
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'message' => substr( $message, 0, 500 ),
		);
		brownie_update_guard( $guard );

		$summary = ( 'crash' === $reason )
			? sprintf( __( 'Tool "%1$s" crashed and was disabled: %2$s', 'brownie' ), $tool_id, $message )
			: sprintf( __( 'Tool "%1$s" hit 5 errors in 60 minutes and was disabled: %2$s', 'brownie' ), $tool_id, $message );

		self::record_incident(
			array(
				'type'    => $reason,
				'tool'    => $tool_id,
				'job_id'  => '',
				'message' => $summary,
			)
		);
	}

	public static function enable_tool( string $tool_id ): void {
		$guard = brownie_get_guard();
		unset( $guard['disabled'][ $tool_id ] );
		unset( $guard['errors'][ $tool_id ] );
		brownie_update_guard( $guard );
	}

	public static function record_incident( array $incident ): void {
		$guard = brownie_get_guard();
		$entry = array(
			'id'        => 'inc_' . bin2hex( random_bytes( 6 ) ),
			'type'      => (string) ( $incident['type'] ?? 'alert' ),
			'tool'      => (string) ( $incident['tool'] ?? '' ),
			'job_id'    => (string) ( $incident['job_id'] ?? '' ),
			'message'   => (string) ( $incident['message'] ?? '' ),
			'time'      => gmdate( 'Y-m-d H:i:s' ),
			'dismissed' => false,
		);

		array_unshift( $guard['incidents'], $entry );
		$guard['incidents'] = array_slice( $guard['incidents'], 0, 50 );
		brownie_update_guard( $guard );

		self::send_alert_email( $entry );
	}

	public static function dismiss_incident( string $incident_id ): void {
		$guard = brownie_get_guard();
		foreach ( $guard['incidents'] as &$inc ) {
			if ( isset( $inc['id'] ) && $inc['id'] === $incident_id ) {
				$inc['dismissed'] = true;
			}
		}
		unset( $inc );
		brownie_update_guard( $guard );
	}

	public static function run_watchdog( string $job_id ): array {
		global $wpdb;

		// The watchdog can take a while (up to 15 URLs, with retries). It is not a tool crash risk,
		// so clear the crash marker first; otherwise a slow check could disable job-finish.
		self::clear_inflight();

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM `{$log_table}` WHERE job_id = %s AND object_type = %s AND status = %s LIMIT 15", $job_id, 'post', 'applied' ) );

		$urls = array(
			array(
				'url'        => home_url( '/' ),
				'must_exist' => true,
			),
		);

		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $pid ) {
				if ( count( $urls ) >= 10 ) {
					break;
				}
				$pid  = (int) $pid;
				$post = get_post( $pid );
				if ( ! $post ) {
					continue;
				}
				$permalink = get_permalink( $pid );
				if ( ! $permalink ) {
					continue;
				}
				$exists = false;
				foreach ( $urls as $u ) {
					if ( $u['url'] === $permalink ) {
						$exists = true;
						break;
					}
				}
				if ( ! $exists ) {
					$urls[] = array(
						'url'        => $permalink,
						'must_exist' => ( 'publish' === $post->post_status ),
					);
				}
			}
		}

		// Allow approved extensions to append frontend URLs for jobs touching their object_type(s).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$builtin_types = Brownie_Registry::builtin_object_types();
		$type_marks    = implode( ',', array_fill( 0, count( $builtin_types ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ext_rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT object_type, object_id, object_key FROM `{$log_table}` WHERE job_id = %s AND status = %s AND object_type NOT IN ({$type_marks}) LIMIT 50", array_merge( array( $job_id, 'applied' ), $builtin_types ) ), ARRAY_A );
		if ( is_array( $ext_rows ) && ! empty( $ext_rows ) ) {
			$by_type = array();
			$keys_by_type = array();
			foreach ( $ext_rows as $er ) {
				$ot = sanitize_key( (string) ( $er['object_type'] ?? '' ) );
				if ( '' !== $ot ) {
					$by_type[ $ot ][] = (int) ( $er['object_id'] ?? 0 );
					if ( '' !== (string) ( $er['object_key'] ?? '' ) ) {
						$keys_by_type[ $ot ][] = (string) $er['object_key'];
					}
				}
			}
			$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			foreach ( $by_type as $ot => $obj_ids ) {
				if ( count( $urls ) >= 15 ) {
					break;
				}
				$ext = Brownie_Registry::get_extension_for_object_type( $ot );
				if ( ! $ext || empty( $ext['watchdog_urls'] ) || ! is_callable( $ext['watchdog_urls'] ) ) {
					continue;
				}
				try {
					$extra = call_user_func( $ext['watchdog_urls'], array_values( array_unique( $obj_ids ) ), $job_id, $ot, array_values( array_unique( $keys_by_type[ $ot ] ?? array() ) ) );
				} catch ( Throwable $e ) {
					$extra = array();
				}
				if ( ! is_array( $extra ) ) {
					continue;
				}
				foreach ( $extra as $entry ) {
					if ( count( $urls ) >= 15 ) {
						break;
					}
					$raw_url    = is_string( $entry ) ? $entry : ( is_array( $entry ) && isset( $entry['url'] ) && is_string( $entry['url'] ) ? $entry['url'] : '' );
					$must_exist = is_array( $entry ) && array_key_exists( 'must_exist', $entry ) ? (bool) $entry['must_exist'] : true;
					$clean_url  = esc_url_raw( trim( $raw_url ) );
					if ( '' === $clean_url ) {
						continue;
					}
					$scheme = strtolower( (string) wp_parse_url( $clean_url, PHP_URL_SCHEME ) );
					$host   = strtolower( (string) wp_parse_url( $clean_url, PHP_URL_HOST ) );
					if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || $host !== $home_host ) {
						continue;
					}
					$exists = false;
					foreach ( $urls as $u ) {
						if ( $u['url'] === $clean_url ) {
							$exists = true;
							break;
						}
					}
					if ( ! $exists ) {
						$urls[] = array(
							'url'        => $clean_url,
							'must_exist' => $must_exist,
						);
					}
				}
			}
		}

		$checked        = array();
		$failures       = array();
		$network_errors = 0;

		// v2.2.2: Total time budget, so an AI client never times out (and retries) while the watchdog is still checking.
		$wd_started = microtime( true );
		$wd_budget  = (int) apply_filters( 'brownie_watchdog_time_budget', 45 );
		$skipped    = array();

		foreach ( $urls as $item ) {
			$target = $item['url'];
			if ( ( microtime( true ) - $wd_started ) > $wd_budget ) {
				$skipped[] = $target;
				$checked[] = array(
					'url'    => $target,
					'ok'     => null,
					'reason' => 'skipped (time budget)',
				);
				continue;
			}
			$net_err = false;
			$reason  = self::check_url( $target, $item['must_exist'], $net_err );

			// Retry once (if time allows): a single slow or dropped request shouldn't undo good work.
			if ( '' !== $reason && ( microtime( true ) - $wd_started ) < ( $wd_budget - 10 ) ) {
				sleep( 2 );
				$reason = self::check_url( $target, $item['must_exist'], $net_err );
			}

			$checked[] = array(
				'url'    => $target,
				'ok'     => ( '' === $reason ),
				'reason' => $reason,
			);

			if ( '' !== $reason ) {
				$failures[] = $target . ' (' . $reason . ')';
				if ( $net_err ) {
					++$network_errors;
				}
			}
		}

		// If every URL failed with a network error (no HTTP answer at all), the site probably
		// can't call itself (loopback blocked, firewall, DNS). That says nothing about our change,
		// so report it instead of undoing.
		$tried        = count( $urls ) - count( $skipped );
		$inconclusive = ( 0 === $tried ) || ( ! empty( $failures ) && count( $failures ) === $tried && $network_errors === $tried );

		$result = array(
			'passed'       => empty( $failures ) && 0 < $tried,
			'inconclusive' => $inconclusive,
			'checked_at'   => gmdate( 'Y-m-d H:i:s' ),
			'urls'         => $checked,
			'failures'     => $failures,
			'skipped'      => $skipped,
			'partial'      => ! empty( $skipped ), // v2.2.2: true when the time budget stopped some checks.
		);

		if ( $inconclusive ) {
			self::record_incident(
				array(
					'type'    => 'watchdog_inconclusive',
					'tool'    => '',
					'job_id'  => $job_id,
					'message' => sprintf(
						/* translators: 1: job id, 2: failure list */
						__( 'Watchdog could not reach the site for job %1$s, so nothing was undone. The site may block requests to itself. Please check the changed pages by hand. Details: %2$s', 'brownie' ),
						$job_id,
						implode( '; ', $failures )
					),
				)
			);
		} elseif ( ! $result['passed'] ) {
			Brownie_Core::undo_job( $job_id, 'Watchdog', 0 );
			Brownie_Core::mark_job_finished( $job_id, $result, 'watchdog_failed' );

			$settings           = brownie_get_settings();
			$settings['paused'] = true;
			brownie_update_settings( $settings );

			self::record_incident(
				array(
					'type'    => 'watchdog',
					'tool'    => '',
					'job_id'  => $job_id,
					'message' => sprintf(
						__( 'Watchdog failed for job %1$s. Job undone and Brownie paused. Failed URLs: %2$s', 'brownie' ),
						$job_id,
						implode( '; ', $failures )
					),
				)
			);
		}

		return $result;
	}

	public static function send_alert_email( array $incident ): void {
		$throttle = get_option( 'brownie_alert_throttle', array() );
		if ( ! is_array( $throttle ) ) {
			$throttle = array();
		}

		$type = $incident['type'];
		$now  = time();
		if ( isset( $throttle[ $type ] ) && ( $now - (int) $throttle[ $type ] ) < 900 ) {
			return;
		}

		$settings = brownie_get_settings();
		$to       = ( '' !== $settings['alert_email'] && is_email( $settings['alert_email'] ) )
			? $settings['alert_email']
			: get_option( 'admin_email' );

		if ( ! is_email( $to ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$what      = $type;
		if ( 'crash' === $type ) {
			$what = __( 'Tool crashed and disabled', 'brownie' );
		} elseif ( 'too_many_errors' === $type ) {
			$what = __( 'Tool hit error limit', 'brownie' );
		} elseif ( 'watchdog' === $type ) {
			$what = __( 'Site watchdog failed — job undone & Brownie paused', 'brownie' );
		} elseif ( 'watchdog_inconclusive' === $type ) {
			$what = __( 'Site watchdog could not reach the site — please check by hand', 'brownie' );
		}

		$subject = sprintf( '[Brownie] %s: %s', $site_name, $what );

		$lines = array(
			sprintf( __( 'Site: %s', 'brownie' ), home_url( '/' ) ),
			sprintf( __( 'Event: %s', 'brownie' ), $what ),
		);
		if ( ! empty( $incident['tool'] ) ) {
			$lines[] = sprintf( __( 'Tool: %s', 'brownie' ), $incident['tool'] );
		}
		if ( ! empty( $incident['job_id'] ) ) {
			$lines[] = sprintf( __( 'Job: %s', 'brownie' ), $incident['job_id'] );
		}
		$lines[] = sprintf( __( 'Time (UTC): %s', 'brownie' ), $incident['time'] );
		$lines[] = sprintf( __( 'Details: %s', 'brownie' ), $incident['message'] );
		$lines[] = '';
		$lines[] = sprintf( __( 'Brownie Home: %s', 'brownie' ), admin_url( 'admin.php?page=brownie' ) );
		$lines[] = sprintf( __( 'Activity log: %s', 'brownie' ), admin_url( 'admin.php?page=brownie-log&tab=changes' ) );

		$sent = wp_mail( $to, $subject, implode( "\n", $lines ) );
		if ( $sent ) {
			$throttle[ $type ] = $now;
			update_option( 'brownie_alert_throttle', $throttle, false );
		}
	}

	public static function render_admin_notices(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			// v2.3.0: Home shows the same incidents under "Needs attention", so the red notice is hidden there only.
			$notice_page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'brownie' === $notice_page ) {
				return;
			}
		$guard = brownie_get_guard();
		foreach ( $guard['incidents'] as $inc ) {
			if ( ! empty( $inc['dismissed'] ) ) {
				continue;
			}
			$dismiss_url = wp_nonce_url(
				add_query_arg(
					array(
						'page'           => 'brownie',
						'brownie_action' => 'dismiss_incident',
						'incident_id'    => $inc['id'],
					),
					admin_url( 'admin.php' )
				),
				'brownie_dismiss_' . $inc['id']
			);
			echo '<div class="notice notice-error">';
			echo '<p><strong>' . esc_html__( 'Brownie Alert:', 'brownie' ) . '</strong> ' . esc_html( $inc['message'] ) . ' ';
			echo '<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'brownie' ) . '</a></p>';
			echo '</div>';
		}
	}
}

/* ===================== SECTION 06: ADAPTERS (SEO, REDIRECTS, ELEMENTOR CONTENT, BUSINESS INFO, CACHE) ===================== */

class Brownie_Adapters {

	public static function detect_seo_plugin(): string {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			return 'yoast';
		}
		return 'none';
	}

	public static function seo_meta_map( string $plugin ): array {
		if ( 'rankmath' === $plugin ) {
			return array(
				'title'           => 'rank_math_title',
				'description'     => 'rank_math_description',
				'focus_keyword'   => 'rank_math_focus_keyword',
				'canonical'       => 'rank_math_canonical_url',
				'robots'          => 'rank_math_robots',
				'social_image'    => 'rank_math_facebook_image',
				'social_image_id' => 'rank_math_facebook_image_id',
			);
		}
		if ( 'yoast' === $plugin ) {
			return array(
				'title'           => '_yoast_wpseo_title',
				'description'     => '_yoast_wpseo_metadesc',
				'focus_keyword'   => '_yoast_wpseo_focuskw',
				'canonical'       => '_yoast_wpseo_canonical',
				'robots'          => '_yoast_wpseo_meta-robots-noindex',
				'social_image'    => '_yoast_wpseo_opengraph-image',
				'social_image_id' => '_yoast_wpseo_opengraph-image-id',
			);
		}
		return array();
	}

	public static function get_seo_field( int $post_id, string $field ): string {
		$plugin = self::detect_seo_plugin();
		$map    = self::seo_meta_map( $plugin );

		// v2: Handle robots field per plugin (D-SEO-07).
		if ( 'robots' === $field ) {
			if ( 'rankmath' === $plugin ) {
				$raw = get_post_meta( $post_id, $map['robots'], true );
				if ( is_array( $raw ) ) {
					if ( in_array( 'noindex', $raw, true ) ) {
						return 'noindex';
					}
					if ( in_array( 'index', $raw, true ) ) {
						return 'index';
					}
				}
				return 'default';
			}
			if ( 'yoast' === $plugin ) {
				$raw = (string) get_post_meta( $post_id, $map['robots'], true );
				if ( '1' === $raw ) {
					return 'noindex';
				}
				if ( '2' === $raw ) {
					return 'index';
				}
				return 'default';
			}
			return 'default';
		}

		if ( isset( $map[ $field ] ) ) {
			return (string) get_post_meta( $post_id, $map[ $field ], true );
		}
		return '';
	}

	public static function get_all_seo_fields( int $post_id ): array {
		$plugin = self::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			$post = get_post( $post_id );
			return array(
				'seo_plugin'    => 'none',
				'title'         => $post ? (string) $post->post_title : '',
				'description'   => $post ? wp_strip_all_tags( (string) $post->post_excerpt ) : '',
				'focus_keyword' => '',
				'canonical'     => '',
				'robots'        => 'default',
				'social_image'  => '',
			);
		}
		return array(
			'seo_plugin'    => $plugin,
			'title'         => self::get_seo_field( $post_id, 'title' ),
			'description'   => self::get_seo_field( $post_id, 'description' ),
			'focus_keyword' => self::get_seo_field( $post_id, 'focus_keyword' ),
			'canonical'     => self::get_seo_field( $post_id, 'canonical' ),
			'robots'        => self::get_seo_field( $post_id, 'robots' ),
			'social_image'  => self::get_seo_field( $post_id, 'social_image' ),
		);
	}

	/** Content types Brownie may read or change. */
	public static function allowed_post_types(): array {
		$types = apply_filters( 'brownie_post_types', array( 'page', 'post', 'product' ) );
		return is_array( $types ) ? array_values( array_filter( $types, 'is_string' ) ) : array( 'page', 'post' );
	}

	public static function is_allowed_post_type( string $post_type ): bool {
		return in_array( $post_type, self::allowed_post_types(), true );
	}

	/**
	 * Single-line text cleaner. Unlike sanitize_text_field() it keeps "%xx" sequences,
	 * so SEO variables like %category% / %%date%% survive.
	 */
	public static function clean_text( string $value ): string {
		$value = wp_check_invalid_utf8( $value );
		$value = wp_strip_all_tags( $value, true );
		$value = preg_replace( '/[\r\n\t ]+/u', ' ', $value );
		return trim( (string) $value );
	}

	/** Multi-line cleaner (keeps line breaks), for captions and hours. */
	public static function clean_multiline( string $value ): string {
		$value = wp_check_invalid_utf8( $value );
		$value = wp_strip_all_tags( $value, false );
		$value = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		$value = preg_replace( '/[\t ]+/u', ' ', $value );
		$value = preg_replace( '/ *\n */u', "\n", (string) $value );
		return trim( (string) $value );
	}

	public static function sanitize_seo_value( string $field, string $value ): string {
		if ( 'canonical' === $field || 'social_image' === $field ) {
			$trimmed = trim( $value );
			return '' === $trimmed ? '' : esc_url_raw( $trimmed );
		}
		if ( 'robots' === $field ) {
			$v = strtolower( trim( $value ) );
			return in_array( $v, array( 'default', 'index', 'noindex' ), true ) ? $v : 'default';
		}
		return self::clean_text( $value );
	}

	// v2: Resolve attachment ID or image URL for social_image (D-SEO-08).
	public static function resolve_social_image( string $raw, bool $check_cap = true ) {
		$trimmed = trim( $raw );
		if ( '' === $trimmed ) {
			return array(
				'url' => '',
				'id'  => 0,
			);
		}
		if ( ctype_digit( $trimmed ) ) {
			$att_id = (int) $trimmed;
			$post   = get_post( $att_id );
			if ( ! $post || 'attachment' !== $post->post_type || 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
				return new WP_Error( 'not_found', __( 'Social image attachment not found.', 'brownie' ) );
			}
			if ( $check_cap && ! current_user_can( 'edit_post', $att_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to use this image attachment.', 'brownie' ) );
			}
			$url = wp_get_attachment_url( $att_id );
			if ( ! $url ) {
				return new WP_Error( 'not_found', __( 'Could not resolve attachment URL.', 'brownie' ) );
			}
			return array(
				'url' => (string) $url,
				'id'  => $att_id,
			);
		}
		$url = esc_url_raw( $trimmed );
		if ( '' === $url ) {
			return new WP_Error( 'invalid_input', __( 'Invalid social image URL.', 'brownie' ) );
		}
		$att_id = (int) attachment_url_to_postid( $url );
		return array(
			'url' => $url,
			'id'  => $att_id,
		);
	}

	/**
	 * Returns the value exactly as WordPress will store it for an attachment field,
	 * so the read-back check compares like with like (e.g. kses turning & into &amp;).
	 */
	public static function prepare_attachment_value( int $att_id, string $field, string $value ): string {
		if ( 'alt' === $field ) {
			$clean = self::clean_text( $value );
			return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 255, 'UTF-8' ) : substr( $clean, 0, 255 );
		}
		if ( 'title' === $field ) {
			$clean = self::clean_text( $value );
			return (string) wp_unslash( sanitize_post_field( 'post_title', wp_slash( $clean ), $att_id, 'db' ) );
		}
		if ( 'caption' === $field ) {
			$clean = self::clean_multiline( $value );
			return (string) wp_unslash( sanitize_post_field( 'post_excerpt', wp_slash( $clean ), $att_id, 'db' ) );
		}
		return $value;
	}

	public static function read_attachment_field( int $att_id, string $field ): string {
		if ( 'alt' === $field ) {
			return (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
		}
		$p = get_post( $att_id );
		if ( ! $p ) {
			return '';
		}
		return 'title' === $field ? (string) $p->post_title : (string) $p->post_excerpt;
	}

	/** Writes an already-prepared value (wp_slash is applied here, as WordPress expects). */
	public static function write_attachment_field( int $att_id, string $field, string $value ): void {
		if ( 'alt' === $field ) {
			if ( '' === $value ) {
				delete_post_meta( $att_id, '_wp_attachment_image_alt' );
			} else {
				update_post_meta( $att_id, '_wp_attachment_image_alt', wp_slash( $value ) );
			}
		} elseif ( 'title' === $field ) {
			wp_update_post( wp_slash( array( 'ID' => $att_id, 'post_title' => $value ) ) );
		} elseif ( 'caption' === $field ) {
			wp_update_post( wp_slash( array( 'ID' => $att_id, 'post_excerpt' => $value ) ) );
		}
		clean_post_cache( $att_id );
	}

	/**
	 * Turns "https://site.com/old-page/?x=1", "/old-page/" or "old-page" into the
	 * path form Rank Math stores ("old-page/?x=1"), relative to the site's home path.
	 */
	public static function normalize_redirect_source( string $source ): string {
		$source = trim( $source );
		if ( preg_match( '#^https?://#i', $source ) || 0 === strpos( $source, '//' ) ) {
			$parts  = wp_parse_url( $source );
			$source = ( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		}
		$source    = (string) preg_replace( '/#.*$/', '', $source );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = trim( $home_path, '/' );
		$source    = ltrim( $source, '/' );
		if ( '' !== $home_path && 0 === strpos( $source, $home_path . '/' ) ) {
			$source = substr( $source, strlen( $home_path ) + 1 );
		}
		return ltrim( self::clean_text( $source ), '/' );
	}

	public static function set_seo_field( int $post_id, string $field, string $value, ?int $social_image_id = null ) {
		$plugin = self::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			return new WP_Error( 'no_seo_plugin', __( 'No supported SEO plugin (Rank Math or Yoast SEO) is active.', 'brownie' ) );
		}
		$map = self::seo_meta_map( $plugin );
		if ( ! isset( $map[ $field ] ) ) {
			return new WP_Error( 'invalid_input', sprintf( __( 'Unknown SEO field: %s', 'brownie' ), $field ) );
		}

		// v2: Handle robots directive while preserving other directives (D-SEO-07).
		if ( 'robots' === $field ) {
			$clean = self::sanitize_seo_value( 'robots', $value );
			if ( 'rankmath' === $plugin ) {
				$existing = get_post_meta( $post_id, $map['robots'], true );
				$arr      = is_array( $existing ) ? $existing : array();
				$arr      = array_values( array_diff( $arr, array( 'index', 'noindex' ) ) );
				if ( 'index' === $clean || 'noindex' === $clean ) {
					$arr[] = $clean;
				}
				if ( empty( $arr ) ) {
					delete_post_meta( $post_id, $map['robots'] );
				} else {
					update_post_meta( $post_id, $map['robots'], $arr );
				}
			} elseif ( 'yoast' === $plugin ) {
				if ( 'noindex' === $clean ) {
					update_post_meta( $post_id, $map['robots'], '1' );
				} elseif ( 'index' === $clean ) {
					update_post_meta( $post_id, $map['robots'], '2' );
				} else {
					delete_post_meta( $post_id, $map['robots'] );
				}
			}
			clean_post_cache( $post_id );
			if ( 'yoast' === $plugin ) {
				self::refresh_yoast_indexable( $post_id );
			}
			return $clean;
		}

		// v2: Handle social_image URL + ID pair (D-SEO-08).
		if ( 'social_image' === $field ) {
			$clean       = self::sanitize_seo_value( 'social_image', $value );
			$id_to_store = $social_image_id;
			if ( null === $id_to_store && '' !== $clean ) {
				$id_to_store = (int) attachment_url_to_postid( $clean );
			}
			if ( '' === $clean ) {
				delete_post_meta( $post_id, $map['social_image'] );
				delete_post_meta( $post_id, $map['social_image_id'] );
			} else {
				update_post_meta( $post_id, $map['social_image'], wp_slash( $clean ) );
				if ( $id_to_store > 0 ) {
					update_post_meta( $post_id, $map['social_image_id'], $id_to_store );
				} else {
					delete_post_meta( $post_id, $map['social_image_id'] );
				}
			}
			clean_post_cache( $post_id );
			if ( 'yoast' === $plugin ) {
				self::refresh_yoast_indexable( $post_id );
			}
			return $clean;
		}

		$meta_key = $map[ $field ];
		$clean    = self::sanitize_seo_value( $field, $value );

		if ( '' === $clean ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, wp_slash( $clean ) );
		}

		clean_post_cache( $post_id );

		if ( 'yoast' === $plugin ) {
			self::refresh_yoast_indexable( $post_id );
		}

		return $clean;
	}

	private static function refresh_yoast_indexable( int $post_id ): void {
		if ( ! function_exists( 'YoastSEO' ) ) {
			return;
		}
		try {
			$yoast = YoastSEO();
			if ( ! is_object( $yoast ) || ! isset( $yoast->classes ) ) {
				return;
			}
			$watcher_class = '\Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher';
			if ( class_exists( $watcher_class ) ) {
				$watcher = $yoast->classes->get( $watcher_class );
				if ( is_object( $watcher ) && method_exists( $watcher, 'build_indexable' ) ) {
					$watcher->build_indexable( $post_id );
				}
			}
		} catch ( Throwable $e ) {
			// Skip silently if Yoast indexable container service is unavailable.
			unset( $e );
		}
	}

	public static function redirects_available(): bool {
		return class_exists( '\RankMath\Redirections\DB' ) && class_exists( '\RankMath\Redirections\Redirection' );
	}

	public static function list_redirects( int $page = 1, int $per_page = 50, string $status = 'all' ): array {
		if ( ! self::redirects_available() ) {
			return array( 'items' => array(), 'total' => 0 );
		}
		// Rank Math's DB::get_redirections() pages with "paged" + "limit" (not "offset").
		$args = array(
			'limit' => $per_page,
			'paged' => max( 1, $page ),
		);
		if ( 'all' !== $status ) {
			$args['status'] = $status;
		}
		$res   = \RankMath\Redirections\DB::get_redirections( $args );
		$rows  = isset( $res['redirections'] ) && is_array( $res['redirections'] ) ? $res['redirections'] : array();
		$count = isset( $res['count'] ) ? (int) $res['count'] : count( $rows );

		$items = array();
		foreach ( $rows as $row ) {
			$sources = maybe_unserialize( $row['sources'] ?? '' );
			$items[] = array(
				'id'          => (int) ( $row['id'] ?? 0 ),
				'sources'     => is_array( $sources ) ? $sources : array(),
				'destination' => (string) ( $row['url_to'] ?? '' ),
				'type'        => (int) ( $row['header_code'] ?? 301 ),
				'status'      => (string) ( $row['status'] ?? '' ),
				'hits'        => (int) ( $row['hits'] ?? 0 ),
			);
		}

		return array(
			'items' => $items,
			'total' => $count,
		);
	}

	public static function get_redirect( int $id ): ?array {
		if ( ! self::redirects_available() ) {
			return null;
		}
		$row = \RankMath\Redirections\DB::get_redirection_by_id( $id, 'all' );
		return is_array( $row ) && ! empty( $row['id'] ) ? $row : null;
	}

	public static function set_redirect_status( int $id, string $status ) {
		if ( ! self::redirects_available() ) {
			return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
		}
		$status = ( 'active' === $status ) ? 'active' : 'inactive';
		\RankMath\Redirections\DB::change_status( array( $id ), $status );
		return true;
	}

	public static function has_exact_active_duplicate( string $source ): bool {
		if ( ! self::redirects_available() ) {
			return false;
		}
		// Compare the way Rank Math matches in practice: ignore case and a trailing slash.
		$key = strtolower( rtrim( self::normalize_redirect_source( $source ), '/' ) );
		if ( '' === $key ) {
			return false;
		}
		// Walk the active redirects ourselves (match_redirections() missed exact matches in testing).
		for ( $page = 1; $page <= 50; $page++ ) {
			$res  = \RankMath\Redirections\DB::get_redirections(
				array(
					'limit'  => 200,
					'paged'  => $page,
					'status' => 'active',
				)
			);
			$rows = isset( $res['redirections'] ) && is_array( $res['redirections'] ) ? $res['redirections'] : array();
			foreach ( $rows as $row ) {
				if ( isset( $row['status'] ) && 'active' !== $row['status'] ) {
					continue;
				}
				$sources = maybe_unserialize( $row['sources'] ?? '' );
				if ( ! is_array( $sources ) ) {
					continue;
				}
				foreach ( $sources as $src ) {
					if ( ! is_array( $src ) || 'exact' !== ( $src['comparison'] ?? 'exact' ) ) {
						continue;
					}
					$pattern = strtolower( trim( (string) ( $src['pattern'] ?? '' ), '/' ) );
					if ( $pattern === $key ) {
						return true;
					}
				}
			}
			if ( count( $rows ) < 200 ) {
				break;
			}
		}
		return false;
	}

	public static function create_redirect( string $source, string $destination, int $type = 301, string $comparison = 'exact' ) {
		if ( ! self::redirects_available() ) {
			return new WP_Error( 'redirects_unavailable', __( 'Rank Math redirections are not available.', 'brownie' ) );
		}

		$clean_source = self::normalize_redirect_source( $source );
		$clean_dest   = ( 0 === strpos( $destination, '/' ) )
			? '/' . ltrim( self::clean_text( $destination ), '/' )
			: esc_url_raw( $destination );

		if ( '' === $clean_source || '' === $clean_dest ) {
			return new WP_Error( 'invalid_input', __( 'Both source and destination are required.', 'brownie' ) );
		}

		if ( 'exact' === $comparison && self::has_exact_active_duplicate( $clean_source ) ) {
			return new WP_Error( 'duplicate_redirect', __( 'An active exact redirect already exists for this source.', 'brownie' ) );
		}

		$redirection = \RankMath\Redirections\Redirection::from(
			array(
				'sources'     => array(
					array(
						'pattern'    => $clean_source,
						'comparison' => $comparison,
					),
				),
				'url_to'      => $clean_dest,
				'header_code' => $type,
				'status'      => 'active',
			)
		);

		if ( method_exists( $redirection, 'is_infinite_loop' ) && $redirection->is_infinite_loop() ) {
			return new WP_Error( 'redirect_loop', __( 'This redirect would create an infinite loop.', 'brownie' ) );
		}

		$new_id = (int) $redirection->save();
		if ( $new_id <= 0 ) {
			return new WP_Error( 'tool_failed', __( 'Failed to save redirect.', 'brownie' ) );
		}

		return $new_id;
	}

	// v2: Elementor data string-value walker + CSS cache clearer (D-CONTENT-01).
	public static function replace_in_plain_text( string $text, string $find, string $replace, bool $case_sensitive, int &$count ): string {
		$count = 0;
		if ( '' === $find || '' === $text ) {
			return $text;
		}
		// v2-fix: only replace in visible text, never inside HTML tags, comments or block markup.
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $text;
		}
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 || '' === $part ) {
				continue; // Odd parts are tags/comments.
			}
			$c = 0;
			if ( $case_sensitive ) {
				$parts[ $i ] = str_replace( $find, $replace, $part, $c );
			} else {
				$res = preg_replace_callback(
					'/' . preg_quote( $find, '/' ) . '/iu',
					static function () use ( $replace ): string {
						return $replace;
					},
					$part,
					-1,
					$c
				);
				if ( null === $res ) {
					$c = 0;
				} else {
					$parts[ $i ] = $res;
				}
			}
			$count += $c;
		}
		return $count > 0 ? implode( '', $parts ) : $text;
	}

	/** v2-fix: Elementor settings that hold layout/style/IDs/URLs, not visible text. Never touched by find-replace. */
	public static function is_elementor_structural_key( $key ): bool {
		if ( ! is_string( $key ) ) {
			return false;
		}
		if ( '' !== $key && '_' === $key[0] ) {
			return true; // Advanced tab: _margin, _css_classes, _element_id, _animation ...
		}
		// v2.0.3-fix: Elementor 4 element parts that are never visible text (CSS, interactions, layer names).
		if ( in_array( strtolower( $key ), array( 'styles', 'interactions', 'editor_settings', 'custom_css', 'variants', 'props', 'meta' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/(^|_)(id|eltype|widgettype|isinner|align|alignment|size|unit|tag|position|layout|direction|justify|width|height|type|style|view|shape|skin|icon|selected_icon|library|value|url|link|image|images|gallery|video|class|classes|css|color|background|family|weight|transform|decoration|animation|duration|delay|border|radius|padding|margin|gap|ratio|order|overflow|display|font|line_height|letter_spacing|word_spacing|z_index|motion_fx|sticky|hide_desktop|hide_tablet|hide_mobile|template|query|source|anchor|hover|transition|blend_mode|filters|shadow|opacity|repeat|attachment)(_(mobile|tablet|laptop|widescreen|mobile_extra|tablet_extra|hover|active))?$/i', $key );
	}

	public static function walk_replace_strings( $node, string $find, string $replace, bool $case_sensitive, int &$count, array &$snippets ) {
		if ( is_string( $node ) ) {
			$c   = 0;
			$new = self::replace_in_plain_text( $node, $find, $replace, $case_sensitive, $c );
			if ( $c > 0 ) {
				$count += $c;
				if ( count( $snippets ) < 3 ) {
					$snippets = array_merge( $snippets, self::extract_snippets( $node, $find, $case_sensitive, 3 - count( $snippets ) ) );
				}
			}
			return $new;
		}
		if ( is_array( $node ) ) {
			// v2.0.2-fix: Elementor 4 (atomic) props look like {"$$type":"html","value":"..."}.
			// Only text types are changed (in "value"); the "$$type" label and every other prop type
			// (link, url, image, size, color, classes ...) are left alone.
			if ( array_key_exists( '$$type', $node ) ) {
				$ptype = is_string( $node['$$type'] ) ? $node['$$type'] : '';
				// v2.0.3-fix: Elementor 4 also uses "escaped-html".
				if ( array_key_exists( 'value', $node ) && preg_match( '/^(string|(escaped-)?html(-v\d+)?)$/', $ptype ) ) {
					$node['value'] = self::walk_replace_strings( $node['value'], $find, $replace, $case_sensitive, $count, $snippets );
				}
				return $node;
			}
			foreach ( $node as $k => $v ) {
				// v2-fix: never change element IDs, widget types, style settings or URLs.
				if ( self::is_elementor_structural_key( $k ) ) {
					continue;
				}
				$node[ $k ] = self::walk_replace_strings( $v, $find, $replace, $case_sensitive, $count, $snippets );
			}
		}
		return $node;
	}

	public static function extract_snippets( string $text, string $find, bool $case_sensitive, int $max = 3 ): array {
		$snippets = array();
		// v2.0.2-fix: keep words apart where tags were ("Big-league<br>websites" -> "Big-league websites").
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) preg_replace( '/<[^>]*>/', ' ', $text ) ) ) );
		if ( '' === $plain ) {
			$plain = $text;
		}
		$offset = 0;
		$len_f  = function_exists( 'mb_strlen' ) ? mb_strlen( $find, 'UTF-8' ) : strlen( $find );
		$len_p  = function_exists( 'mb_strlen' ) ? mb_strlen( $plain, 'UTF-8' ) : strlen( $plain );
		while ( count( $snippets ) < $max && $offset < $len_p ) {
			if ( function_exists( 'mb_stripos' ) && function_exists( 'mb_strpos' ) && function_exists( 'mb_substr' ) ) {
				$pos = $case_sensitive ? mb_strpos( $plain, $find, $offset, 'UTF-8' ) : mb_stripos( $plain, $find, $offset, 'UTF-8' );
				if ( false === $pos ) {
					break;
				}
				$start      = max( 0, $pos - 40 );
				$end        = min( $len_p, $pos + $len_f + 40 );
				$snip       = ( $start > 0 ? '…' : '' ) . mb_substr( $plain, $start, $end - $start, 'UTF-8' ) . ( $end < $len_p ? '…' : '' );
				$snippets[] = $snip;
				$offset     = $pos + max( 1, $len_f );
			} else {
				$pos = $case_sensitive ? strpos( $plain, $find, $offset ) : stripos( $plain, $find, $offset );
				if ( false === $pos ) {
					break;
				}
				$start      = max( 0, $pos - 40 );
				$snip       = ( $start > 0 ? '...' : '' ) . substr( $plain, $start, $len_f + 80 );
				$snippets[] = $snip;
				$offset     = $pos + max( 1, $len_f );
			}
		}
		return $snippets;
	}

	public static function clear_elementor_post_css( int $post_id ): void {
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				$css = \Elementor\Core\Files\CSS\Post::create( $post_id );
				if ( is_object( $css ) && method_exists( $css, 'delete' ) ) {
					$css->delete();
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
	}

	/**
	 * v2-fix: Save post_content exactly as given (still creates a revision).
	 * Core's save filters (kses, rel="noopener") would change the text and make the read-back fail.
	 * Safe because Brownie only changes visible text and refuses HTML in the replacement for
	 * users without unfiltered_html; undo writes back a value that was already stored.
	 */
	public static function write_post_content( int $post_id, string $value ) {
		kses_remove_filters();
		if ( function_exists( 'wp_remove_targeted_link_rel_filters' ) ) {
			wp_remove_targeted_link_rel_filters();
		}
		try {
			$updated = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post_id,
						'post_content' => $value,
					)
				),
				true
			);
		} finally {
			kses_init();
			if ( function_exists( 'wp_init_targeted_link_rel_filters' ) ) {
				wp_init_targeted_link_rel_filters();
			}
		}
		clean_post_cache( $post_id );
		return is_wp_error( $updated ) ? $updated : true;
	}

	public static function is_elementor_page( int $post_id ): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		if ( 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return true;
		}
		if ( isset( \Elementor\Plugin::$instance->documents ) ) {
			$doc = \Elementor\Plugin::$instance->documents->get( $post_id );
			if ( $doc && method_exists( $doc, 'is_built_with_elementor' ) && $doc->is_built_with_elementor() ) {
				return true;
			}
		}
		return false;
	}

	// v2: Business info helpers (D-CONTENT-02).
	public static function business_fields(): array {
		return array(
			'name',
			'phone',
			'email',
			'address_line1',
			'address_line2',
			'city',
			'region',
			'postal_code',
			'country',
			'hours',
			'website',
			'facebook',
			'instagram',
			'tiktok',
			'youtube',
			'linkedin',
		);
	}

	public static function get_business_info(): array {
		$saved = get_option( 'brownie_business', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::business_fields() as $field ) {
			$out[ $field ] = isset( $saved[ $field ] ) ? (string) $saved[ $field ] : '';
		}
		return $out;
	}

	public static function get_business_field( string $field ): string {
		$all = self::get_business_info();
		return $all[ $field ] ?? '';
	}

	public static function sanitize_business_field( string $field, string $value ): string {
		if ( 'email' === $field ) {
			return sanitize_email( trim( $value ) );
		}
		if ( in_array( $field, array( 'website', 'facebook', 'instagram', 'tiktok', 'youtube', 'linkedin' ), true ) ) {
			$trimmed = trim( $value );
			return '' === $trimmed ? '' : esc_url_raw( $trimmed );
		}
		if ( 'hours' === $field ) {
			return self::clean_multiline( $value );
		}
		return self::clean_text( $value );
	}

	public static function set_business_field( string $field, string $value ): string {
		$all           = self::get_business_info();
		$clean         = self::sanitize_business_field( $field, $value );
		$all[ $field ] = $clean;
		update_option( 'brownie_business', $all, false );
		return $clean;
	}

	// v2: Cache detection and flushing (D-MAINT-01).
	public static function detect_caches(): array {
		$detected = array();
		if ( defined( 'LSCWP_V' ) ) {
			$detected[] = 'litespeed';
		}
		if ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) ) {
			$detected[] = 'elementor';
		}
		if ( defined( 'WP_ROCKET_VERSION' ) || function_exists( 'rocket_clean_domain' ) ) {
			$detected[] = 'wp-rocket';
		}
		if ( defined( 'W3TC' ) || function_exists( 'w3tc_flush_all' ) ) {
			$detected[] = 'w3tc';
		}
		if ( defined( 'WPCACHEHOME' ) || function_exists( 'wp_cache_clear_cache' ) ) {
			$detected[] = 'wp-super-cache';
		}
		return $detected;
	}

	public static function clear_cache_target( string $target ): bool {
		try {
			if ( 'litespeed' === $target && defined( 'LSCWP_V' ) ) {
				do_action( 'litespeed_purge_all' );
				return true;
			}
			if ( 'elementor' === $target && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				return true;
			}
			if ( 'wp-rocket' === $target && function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
				return true;
			}
			if ( 'w3tc' === $target && function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
				return true;
			}
			if ( 'wp-super-cache' === $target && function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
				return true;
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
		return false;
	}
}

/* ===================== SECTION 07: READ TOOLS ===================== */

class Brownie_Read_Tools {

	public static function ping( array $args, array $context ): array {
		unset( $args, $context );
		$user     = wp_get_current_user();
		$settings = brownie_get_settings();

		return Brownie_Core::ok(
			array(
				'brownie_version' => BROWNIE_VERSION,
				'site_name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'site_url'        => home_url( '/' ),
				'user'            => array(
					'login' => $user ? $user->user_login : '',
					'roles' => $user ? array_values( (array) $user->roles ) : array(),
				),
				'paused'          => (bool) $settings['paused'],
				'seo_plugin'      => Brownie_Adapters::detect_seo_plugin(),
				'available_tools' => array_keys( Brownie_Registry::get_available_tools() ),
			)
		);
	}

	public static function site_profile( array $args, array $context ): array {
		unset( $args, $context );
		global $wp_version;

		$theme            = wp_get_theme();
		$elementor_active = did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
		$elementor_ver    = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null;
		$atomic_editor    = false;

		if ( $elementor_active ) {
			$exp_v4        = get_option( 'elementor_experiment-e_atomic_elements', '' );
			$exp_editor_v4 = get_option( 'elementor_experiment-editor_v4', '' );
			$atomic_editor = ( 'active' === $exp_v4 || 'active' === $exp_editor_v4 );
		}

		$cache_plugin = 'none';
		if ( defined( 'LSCWP_V' ) ) {
			$cache_plugin = 'LiteSpeed Cache';
		} elseif ( defined( 'WP_ROCKET_VERSION' ) ) {
			$cache_plugin = 'WP Rocket';
		} elseif ( defined( 'W3TC' ) ) {
			$cache_plugin = 'W3 Total Cache';
		} elseif ( defined( 'WPCACHEHOME' ) || function_exists( 'wp_cache_serve_cache_file' ) ) {
			$cache_plugin = 'WP Super Cache';
		}

		$woo_active     = class_exists( 'WooCommerce' );
		$page_counts    = wp_count_posts( 'page' );
		$post_counts    = wp_count_posts( 'post' );
		$product_counts = $woo_active && post_type_exists( 'product' ) ? wp_count_posts( 'product' ) : null;

		return Brownie_Core::ok(
			array(
				'wp_version'      => $wp_version,
				'php_version'     => PHP_VERSION,
				'brownie_version' => BROWNIE_VERSION,
				'active_theme'    => array(
					'name'    => $theme->get( 'Name' ),
					'version' => $theme->get( 'Version' ),
				),
				'page_builder'    => array(
					'elementor'        => $elementor_active,
					'elementor_ver'    => $elementor_ver,
					'atomic_v4_editor' => $atomic_editor,
				),
				'seo_plugin'      => Brownie_Adapters::detect_seo_plugin(),
				'cache_plugin'    => $cache_plugin,
				'woocommerce'     => $woo_active,
				'published_count' => array(
					'pages'    => isset( $page_counts->publish ) ? (int) $page_counts->publish : 0,
					'posts'    => isset( $post_counts->publish ) ? (int) $post_counts->publish : 0,
					'products' => ( $product_counts && isset( $product_counts->publish ) ) ? (int) $product_counts->publish : 0,
				),
			)
		);
	}

	public static function list_pages( array $args, array $context ): array {
		unset( $context );
		$post_type = $args['post_type'] ?? 'page';
		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => 1,
					'per_page'    => (int) ( $args['per_page'] ?? 50 ),
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$status   = $args['status'] ?? 'publish';

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => $status,
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $p ) {
			$items[] = array(
				'id'       => (int) $p->ID,
				'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'      => get_permalink( $p ),
				'status'   => $p->post_status,
				'modified' => $p->post_modified_gmt,
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	public static function render_post_html_and_headings( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'error' => new WP_Error( 'not_found', __( 'Post not found.', 'brownie' ) ),
			);
		}

		$html         = '';
		$is_elementor = Brownie_Adapters::is_elementor_page( $post_id );

		// Buffer output: some shortcodes/widgets echo instead of returning, which would break the JSON reply.
		ob_start();
		try {
			if ( $is_elementor && isset( \Elementor\Plugin::$instance->frontend ) ) {
				$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id );
			} else {
				$GLOBALS['post'] = $post;
				setup_postdata( $post );
				$html = (string) apply_filters( 'the_content', $post->post_content );
				wp_reset_postdata();
			}
		} finally {
			$stray = (string) ob_get_clean();
		}
		if ( '' === trim( $html ) && '' !== trim( $stray ) ) {
			$html = $stray;
		}

		return self::parse_html( $html ) + array(
			'post' => $post,
			'html' => $html,
		);
	}

	/** Extracts ordered headings and plain text from HTML. */
	public static function parse_html( string $html ): array {
		$headings = array();
		$text     = '';

		// v2: Add spaces at <br> and closing block tags so adjacent blocks don't merge words.
		$spaced_html = preg_replace( '#<br\s*/?>#i', ' $0', $html );
		$spaced_html = preg_replace( '#</(p|div|li|h[1-6]|tr|td|th|blockquote|section|article|header|footer|aside|main|nav)>#i', '$0 ', (string) $spaced_html );

		if ( '' !== trim( (string) $spaced_html ) && class_exists( 'DOMDocument' ) ) {
			$prev_err = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?><body>' . $spaced_html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_err );

			if ( $loaded ) {
				$xpath = new DOMXPath( $dom );
				foreach ( $xpath->query( '//script|//style|//noscript' ) as $remove_node ) {
					if ( $remove_node->parentNode ) {
						$remove_node->parentNode->removeChild( $remove_node );
					}
				}
				foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $h_node ) {
					$htext = trim( preg_replace( '/\s+/u', ' ', (string) $h_node->textContent ) );
					if ( '' !== $htext ) {
						$headings[] = array(
							'level' => strtolower( $h_node->nodeName ),
							'text'  => $htext,
						);
					}
				}
				$body = $dom->getElementsByTagName( 'body' )->item( 0 );
				$raw  = $body ? (string) $body->textContent : wp_strip_all_tags( (string) $spaced_html );
				$text = trim( preg_replace( '/\s+/u', ' ', $raw ) );
			}
		}

		if ( '' === $text && '' !== trim( (string) $spaced_html ) ) {
			$cleaned = preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', (string) $spaced_html );
			$text    = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $cleaned ) ) );
			if ( empty( $headings ) && preg_match_all( '/<(h[1-6])\b[^>]*>(.*?)<\/\1>/is', (string) $cleaned, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $m ) {
					$htext = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $m[2] ) ) );
					if ( '' !== $htext ) {
						$headings[] = array(
							'level' => strtolower( $m[1] ),
							'text'  => $htext,
						);
					}
				}
			}
		}

		return array(
			'headings' => $headings,
			'text'     => $text,
		);
	}

	public static function page_text( array $args, array $context ): array {
		unset( $context );
		$post_id   = (int) $args['post_id'];
		$max_chars = (int) ( $args['max_chars'] ?? 6000 );
		$rendered  = self::render_post_html_and_headings( $post_id );

		if ( isset( $rendered['error'] ) ) {
			return Brownie_Core::error( 'not_found', $rendered['error']->get_error_message() );
		}

		$text      = $rendered['text'];
		$truncated = false;
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
				$text      = mb_substr( $text, 0, $max_chars, 'UTF-8' );
				$truncated = true;
			}
		} elseif ( strlen( $text ) > $max_chars ) {
			$text      = substr( $text, 0, $max_chars );
			$truncated = true;
		}

		return Brownie_Core::ok(
			array(
				'post_id'   => $post_id,
				'title'     => html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
				'url'       => get_permalink( $post_id ),
				'headings'  => $rendered['headings'],
				'text'      => $text,
				'truncated' => $truncated,
			)
		);
	}

	public static function health_report( array $args, array $context ): array {
		unset( $args, $context );
		global $wpdb, $wp_version;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$core_updates   = get_site_transient( 'update_core' );

		$active_list = array();
		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}
			$pdata  = $all_plugins[ $plugin_file ];
			$update = ( is_object( $plugin_updates ) && isset( $plugin_updates->response[ $plugin_file ]->new_version ) )
				? (string) $plugin_updates->response[ $plugin_file ]->new_version
				: null;
			$active_list[] = array(
				'file'           => $plugin_file,
				'name'           => (string) ( $pdata['Name'] ?? $plugin_file ),
				'version'        => (string) ( $pdata['Version'] ?? '' ),
				'update_version' => $update,
			);
		}

		$theme            = wp_get_theme();
		$theme_stylesheet = $theme->get_stylesheet();
		$theme_update     = ( is_object( $theme_updates ) && isset( $theme_updates->response[ $theme_stylesheet ]['new_version'] ) )
			? (string) $theme_updates->response[ $theme_stylesheet ]['new_version']
			: null;

		$core_update_ver = null;
		if ( is_object( $core_updates ) && ! empty( $core_updates->updates ) && is_array( $core_updates->updates ) ) {
			foreach ( $core_updates->updates as $upd ) {
				if ( isset( $upd->response ) && 'upgrade' === $upd->response && ! empty( $upd->current ) ) {
					$core_update_ver = (string) $upd->current;
					break;
				}
			}
		}

		$now         = time();
		$cron_array  = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$late_events = array();
		if ( is_array( $cron_array ) ) {
			foreach ( $cron_array as $ts => $hooks ) {
				$lateness = $now - (int) $ts;
				if ( $lateness > 600 && is_array( $hooks ) ) {
					foreach ( $hooks as $hook => $instances ) {
						$late_events[] = array(
							'hook'         => (string) $hook,
							'late_seconds' => $lateness,
						);
						if ( count( $late_events ) >= 20 ) {
							break 2;
						}
					}
				}
			}
		}

		$site_health_issues = array();
		$site_health_errors = 0;
		// Site Health tests use admin-only helpers that aren't loaded in REST/ability calls.
		foreach ( array( 'update.php', 'misc.php', 'file.php', 'plugin.php', 'theme.php', 'class-wp-site-health.php' ) as $inc ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/' . $inc ) ) {
				require_once ABSPATH . 'wp-admin/includes/' . $inc;
			}
		}
		if ( class_exists( 'WP_Site_Health' ) ) {
			$health = null;
			$tests  = array();
			try {
				$health = WP_Site_Health::get_instance();
				$tests  = WP_Site_Health::get_tests();
			} catch ( Throwable $e ) {
				++$site_health_errors;
			}
			$direct = ( is_array( $tests ) && isset( $tests['direct'] ) && is_array( $tests['direct'] ) ) ? $tests['direct'] : array();
			foreach ( $direct as $test_key => $test ) {
				if ( empty( $test['test'] ) ) {
					continue;
				}
				// One broken test must not hide the others.
				try {
					$res = null;
					if ( is_string( $test['test'] ) && $health && method_exists( $health, 'get_test_' . $test['test'] ) ) {
						$res = $health->{'get_test_' . $test['test']}();
					} elseif ( is_callable( $test['test'] ) ) {
						$res = call_user_func( $test['test'] );
					}
					if ( is_array( $res ) && isset( $res['status'] ) && in_array( $res['status'], array( 'recommended', 'critical' ), true ) ) {
						$site_health_issues[] = array(
							'test'   => (string) $test_key,
							'status' => (string) $res['status'],
							'label'  => wp_strip_all_tags( (string) ( $res['label'] ?? '' ) ),
						);
					}
				} catch ( Throwable $e ) {
					++$site_health_errors;
				}
				Brownie_Guard::touch_inflight();
			}
		}

		return Brownie_Core::ok(
			array(
				'wp_version'          => $wp_version,
				'core_update'         => $core_update_ver,
				'php_version'         => PHP_VERSION,
				'db_version'          => $wpdb->db_version(),
				'memory_limit'        => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' ),
				'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'theme'               => array(
					'name'           => $theme->get( 'Name' ),
					'version'        => $theme->get( 'Version' ),
					'update_version' => $theme_update,
				),
				'plugins_total'       => count( $all_plugins ),
				'plugins_active'      => count( $active_list ),
				'active_plugins'      => $active_list,
				'late_cron_events'    => $late_events,
				'site_health_issues'  => $site_health_issues,
				'site_health_skipped' => $site_health_errors,
			)
		);
	}

	// v2: D-SEO-12 sitemap-robots-check tool.
	public static function sitemap_robots_check( array $args, array $context ): array {
		unset( $args, $context );

		$robots_url = home_url( '/robots.txt' );
		$r_resp     = wp_remote_get( $robots_url, array( 'timeout' => 10, 'redirection' => 3 ) );
		$robots     = array(
			'url'          => $robots_url,
			'http_code'    => 0,
			'size'         => 0,
			'sitemaps'     => array(),
			'disallow_all' => false,
			'error'        => '',
		);

		if ( is_wp_error( $r_resp ) ) {
			$robots['error'] = $r_resp->get_error_message();
		} else {
			$r_body              = (string) wp_remote_retrieve_body( $r_resp );
			$robots['http_code'] = (int) wp_remote_retrieve_response_code( $r_resp );
			$robots['size']      = strlen( $r_body );
			if ( preg_match_all( '/^Sitemap:\s*(.+)$/im', $r_body, $sm_matches ) ) {
				$robots['sitemaps'] = array_values( array_map( 'trim', $sm_matches[1] ) );
			}
			// Check Disallow: / inside User-agent: * section.
			$in_star = false;
			foreach ( preg_split( '/\r?\n/', $r_body ) as $line ) {
				$line = trim( preg_replace( '/#.*$/', '', $line ) );
				if ( '' === $line ) {
					continue;
				}
				if ( preg_match( '/^User-agent:\s*(.+)$/i', $line, $m ) ) {
					$in_star = ( '*' === trim( $m[1] ) );
				} elseif ( $in_star && preg_match( '/^Disallow:\s*(.*)$/i', $line, $m ) ) {
					if ( '/' === trim( $m[1] ) ) {
						$robots['disallow_all'] = true;
					}
				}
			}
		}

		// Detect active sitemap URL.
		$sitemap_url    = home_url( '/wp-sitemap.xml' );
		$sitemap_source = 'core';
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'sitemap' ) ) {
			$sitemap_url    = home_url( '/sitemap_index.xml' );
			$sitemap_source = 'rankmath';
		} elseif ( defined( 'WPSEO_VERSION' ) && class_exists( 'WPSEO_Options' ) && WPSEO_Options::get( 'enable_xml_sitemap' ) ) {
			$sitemap_url    = home_url( '/sitemap_index.xml' );
			$sitemap_source = 'yoast';
		}

		$s_resp  = wp_remote_get(
			$sitemap_url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => 2 * 1024 * 1024,
			)
		);
		$sitemap = array(
			'url'           => $sitemap_url,
			'source'        => $sitemap_source,
			'http_code'     => 0,
			'sitemap_count' => 0,
			'url_count'     => 0,
			'error'         => '',
		);

		if ( is_wp_error( $s_resp ) ) {
			$sitemap['error'] = $s_resp->get_error_message();
		} else {
			$s_body                   = substr( (string) wp_remote_retrieve_body( $s_resp ), 0, 2 * 1024 * 1024 );
			$sitemap['http_code']     = (int) wp_remote_retrieve_response_code( $s_resp );
			$sitemap['sitemap_count'] = (int) preg_match_all( '/<sitemap\b/i', $s_body );
			$sitemap['url_count']     = (int) preg_match_all( '/<url\b/i', $s_body );
		}

		return Brownie_Core::ok(
			array(
				'search_engines_blocked' => ( '0' === (string) get_option( 'blog_public' ) ),
				'disallow_all'           => $robots['disallow_all'],
				'robots'                 => $robots,
				'sitemap'                => $sitemap,
			)
		);
	}

	// v2: D-INFO-05 security-check tool.
	public static function security_check( array $args, array $context ): array {
		unset( $args, $context );
		global $wpdb;

		$flags  = array();
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'user_login' ),
			)
		);
		$admin_logins = array();
		foreach ( $admins as $u ) {
			$admin_logins[] = (string) $u->user_login;
		}
		if ( count( $admin_logins ) > 3 ) {
			$flags[] = array(
				'id'       => 'many_admins',
				'severity' => 'medium',
				'title'    => sprintf( __( '%d administrator accounts exist', 'brownie' ), count( $admin_logins ) ),
				'details'  => implode( ', ', $admin_logins ),
				'fix'      => __( 'Review administrator users and downgrade accounts that do not need full admin access.', 'brownie' ),
			);
		}
		if ( get_user_by( 'login', 'admin' ) ) {
			$flags[] = array(
				'id'       => 'username_admin',
				'severity' => 'high',
				'title'    => __( 'A user named "admin" exists', 'brownie' ),
				'details'  => 'admin',
				'fix'      => __( 'Create a new administrator with a unique username and remove or replace the "admin" account.', 'brownie' ),
			);
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$flags[] = array(
				'id'       => 'wp_debug',
				'severity' => 'medium',
				'title'    => __( 'WP_DEBUG is turned on', 'brownie' ),
				'details'  => 'WP_DEBUG = true',
				'fix'      => __( 'Turn off WP_DEBUG in wp-config.php on a live site once troubleshooting is finished.', 'brownie' ),
			);
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			$flags[] = array(
				'id'       => 'wp_debug_display',
				'severity' => 'high',
				'title'    => __( 'PHP errors are shown on screen (WP_DEBUG_DISPLAY)', 'brownie' ),
				'details'  => 'WP_DEBUG_DISPLAY is enabled',
				'fix'      => __( 'Set define( "WP_DEBUG_DISPLAY", false ); in wp-config.php so visitors never see PHP errors.', 'brownie' ),
			);
		}
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$flags[] = array(
				'id'       => 'file_edit_allowed',
				'severity' => 'medium',
				'title'    => __( 'Theme/Plugin file editor is enabled', 'brownie' ),
				'details'  => 'DISALLOW_FILE_EDIT is not true',
				'fix'      => __( 'Add define( "DISALLOW_FILE_EDIT", true ); to wp-config.php to prevent code edits from wp-admin.', 'brownie' ),
			);
		}
		if ( ! is_ssl() || 0 !== strpos( home_url(), 'https://' ) ) {
			$flags[] = array(
				'id'       => 'not_https',
				'severity' => 'high',
				'title'    => __( 'Site is not using HTTPS', 'brownie' ),
				'details'  => home_url(),
				'fix'      => __( 'Install an SSL certificate and update WordPress/Site URLs to https://.', 'brownie' ),
			);
		}
		if ( get_option( 'users_can_register' ) && 'subscriber' !== get_option( 'default_role' ) ) {
			$flags[] = array(
				'id'       => 'open_registration_elevated',
				'severity' => 'high',
				'title'    => __( 'Anyone can register with an elevated default role', 'brownie' ),
				'details'  => 'default_role = ' . (string) get_option( 'default_role' ),
				'fix'      => __( 'In Settings -> General, disable Membership registration or set the New User Default Role to Subscriber.', 'brownie' ),
			);
		}
		if ( apply_filters( 'xmlrpc_enabled', true ) ) {
			$flags[] = array(
				'id'       => 'xmlrpc_enabled',
				'severity' => 'low',
				'title'    => __( 'XML-RPC is enabled', 'brownie' ),
				'details'  => 'xmlrpc_enabled = true',
				'fix'      => __( 'If you do not use Jetpack or the WordPress mobile app, block xmlrpc.php or disable it via a security plugin.', 'brownie' ),
			);
		}
		if ( 'wp_' === $wpdb->prefix ) {
			$flags[] = array(
				'id'       => 'default_table_prefix',
				'severity' => 'low',
				'title'    => __( 'Database uses the default wp_ table prefix', 'brownie' ),
				'details'  => 'prefix = wp_',
				'fix'      => __( 'Low priority: using a custom table prefix adds minor defense-in-depth.', 'brownie' ),
			);
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$inactive_count = max( 0, count( $all_plugins ) - count( $active_plugins ) );
		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$core_updates   = get_site_transient( 'update_core' );

		$pending_plugins = ( is_object( $plugin_updates ) && ! empty( $plugin_updates->response ) && is_array( $plugin_updates->response ) ) ? count( $plugin_updates->response ) : 0;
		$pending_themes  = ( is_object( $theme_updates ) && ! empty( $theme_updates->response ) && is_array( $theme_updates->response ) ) ? count( $theme_updates->response ) : 0;
		$pending_core    = false;
		if ( is_object( $core_updates ) && ! empty( $core_updates->updates ) ) {
			foreach ( (array) $core_updates->updates as $u ) {
				if ( isset( $u->response ) && 'upgrade' === $u->response ) {
					$pending_core = true;
					break;
				}
			}
		}
		if ( $pending_core || $pending_plugins > 0 || $pending_themes > 0 ) {
			$flags[] = array(
				'id'       => 'pending_updates',
				'severity' => $pending_core ? 'high' : 'medium',
				'title'    => __( 'Updates are waiting to be installed', 'brownie' ),
				'details'  => sprintf( 'Core: %s, Plugins: %d, Themes: %d', $pending_core ? 'yes' : 'no', $pending_plugins, $pending_themes ),
				'fix'      => __( 'Back up the site and install pending WordPress, plugin and theme updates.', 'brownie' ),
			);
		}
		if ( $inactive_count > 0 ) {
			$flags[] = array(
				'id'       => 'inactive_plugins',
				'severity' => 'low',
				'title'    => sprintf( __( '%d inactive plugin(s) installed', 'brownie' ), $inactive_count ),
				'details'  => (string) $inactive_count,
				'fix'      => __( 'Delete plugins you no longer use to reduce attack surface.', 'brownie' ),
			);
		}

		return Brownie_Core::ok(
			array(
				'admins_count'     => count( $admin_logins ),
				'admin_logins'     => $admin_logins,
				'inactive_plugins' => $inactive_count,
				'flags'            => $flags,
			)
		);
	}

	// v2: D-INFO-06 php-errors tool.
	public static function php_errors( array $args, array $context ): array {
		unset( $context );
		$limit = (int) ( $args['limit'] ?? 20 );
		$types = (string) ( $args['types'] ?? 'all' );

		$candidates = array();
		if ( defined( 'WP_DEBUG_LOG' ) ) {
			if ( is_string( WP_DEBUG_LOG ) && '' !== trim( WP_DEBUG_LOG ) ) {
				$candidates[] = WP_DEBUG_LOG;
			} elseif ( true === WP_DEBUG_LOG ) {
				$candidates[] = WP_CONTENT_DIR . '/debug.log';
			}
		}
		$ini_log = (string) ini_get( 'error_log' );
		if ( '' !== $ini_log ) {
			$candidates[] = $ini_log;
		}

		$abs_real     = realpath( ABSPATH );
		$content_real = realpath( WP_CONTENT_DIR );
		$ini_real     = '' !== $ini_log ? realpath( $ini_log ) : false;

		$log_file = '';
		foreach ( $candidates as $cand ) {
			$real = realpath( $cand );
			if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) ) {
				continue;
			}
			$under_abs     = $abs_real && 0 === strpos( $real, $abs_real );
			$under_content = $content_real && 0 === strpos( $real, $content_real );
			$is_ini        = $ini_real && $real === $ini_real;
			if ( $under_abs || $under_content || $is_ini ) {
				$log_file = $real;
				break;
			}
		}

		if ( '' === $log_file ) {
			return Brownie_Core::ok(
				array(
					'found'   => false,
					'entries' => array(),
					'hint'    => __( 'No readable PHP error log found. To enable logging, add define( "WP_DEBUG", true ); define( "WP_DEBUG_LOG", true ); define( "WP_DEBUG_DISPLAY", false ); to wp-config.php.', 'brownie' ),
				)
			);
		}

		$size      = (int) filesize( $log_file );
		$max_bytes = 262144; // 256 KB
		$chunk     = '';
		$fh        = fopen( $log_file, 'rb' );
		if ( $fh ) {
			if ( $size > $max_bytes ) {
				fseek( $fh, -$max_bytes, SEEK_END );
			}
			$chunk = (string) fread( $fh, $max_bytes );
			fclose( $fh );
		}

		$abs_norm     = str_replace( '\\', '/', ABSPATH );
		$content_norm = str_replace( '\\', '/', WP_CONTENT_DIR );
		$redact       = static function ( string $s ) use ( $abs_norm, $content_norm ): string {
			$s = str_replace( '\\', '/', $s );
			$s = str_replace( $abs_norm, '', $s );
			$s = str_replace( $content_norm, 'wp-content', $s );
			$s = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $s );
			$s = preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', (string) $s );
			$s = preg_replace( '/\b(?:[0-9a-f]{1,4}:){3,7}[0-9a-f]{1,4}\b/i', '[ip]', (string) $s );
			return trim( (string) $s );
		};

		$grouped = array();
		foreach ( preg_split( '/\r?\n/', $chunk ) as $line ) {
			if ( ! preg_match( '/^\[([^\]]+)\]\s+PHP\s+(Fatal error|Parse error|Warning|Notice|Deprecated):\s*(.+)$/i', $line, $m ) ) {
				continue;
			}
			$raw_type = strtolower( $m[2] );
			$cat      = 'other';
			if ( false !== strpos( $raw_type, 'fatal' ) || false !== strpos( $raw_type, 'parse' ) ) {
				$cat = 'fatal';
			} elseif ( 'warning' === $raw_type ) {
				$cat = 'warning';
			} elseif ( 'notice' === $raw_type ) {
				$cat = 'notice';
			} elseif ( 'deprecated' === $raw_type ) {
				$cat = 'deprecated';
			}

			if ( 'all' !== $types && $cat !== $types ) {
				continue;
			}

			$msg = $redact( $m[3] );
			$key = $cat . '|' . $msg;
			$ts  = strtotime( $m[1] );
			$iso = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : $m[1];

			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array(
					'type'      => $cat,
					'message'   => substr( $msg, 0, 400 ),
					'count'     => 1,
					'last_seen' => $iso,
					'last_ts'   => $ts ? $ts : 0,
				);
			} else {
				++$grouped[ $key ]['count'];
				if ( ( $ts ? $ts : 0 ) >= $grouped[ $key ]['last_ts'] ) {
					$grouped[ $key ]['last_seen'] = $iso;
					$grouped[ $key ]['last_ts']   = $ts ? $ts : 0;
				}
			}
		}

		$list = array_values( $grouped );
		usort(
			$list,
			static function ( $a, $b ): int {
				return $b['last_ts'] <=> $a['last_ts'];
			}
		);
		$list = array_slice( $list, 0, $limit );
		foreach ( $list as &$item ) {
			unset( $item['last_ts'] );
		}
		unset( $item );

		return Brownie_Core::ok(
			array(
				'found'       => true,
				// v2-fix: outside the WordPress folder, show only the file name (hides hosting account paths).
				'file'        => ( $abs_real && 0 === strpos( $log_file, $abs_real ) ) ? $redact( $log_file ) : basename( $log_file ),
				'total_types' => count( $grouped ),
				'entries'     => $list,
			)
		);
	}

	public static function seo_get( array $args, array $context ): array {
		unset( $context );
		$post_id = (int) $args['post_id'];
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return Brownie_Core::error( 'not_found', __( 'Post not found.', 'brownie' ) );
		}

		$fields = Brownie_Adapters::get_all_seo_fields( $post_id );
		$len    = static function ( string $s ): int {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
		};

		return Brownie_Core::ok(
			array(
				'post_id'    => $post_id,
				'post_title' => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
				'url'        => get_permalink( $post_id ),
				'seo_plugin' => $fields['seo_plugin'],
				'notice'     => ( 'none' === $fields['seo_plugin'] ) ? __( 'No SEO plugin detected; showing WordPress title and excerpt.', 'brownie' ) : '',
				'fields'     => array(
					'title'         => $fields['title'],
					'description'   => $fields['description'],
					'focus_keyword' => $fields['focus_keyword'],
					'canonical'     => $fields['canonical'],
					// v2: Include robots and social_image.
					'robots'        => $fields['robots'],
					'social_image'  => $fields['social_image'],
				),
				'lengths'    => array(
					'title'         => $len( $fields['title'] ),
					'description'   => $len( $fields['description'] ),
					'focus_keyword' => $len( $fields['focus_keyword'] ),
					'canonical'     => $len( $fields['canonical'] ),
				),
			)
		);
	}

	public static function seo_list( array $args, array $context ): array {
		unset( $context );
		$post_type   = $args['post_type'] ?? 'page';
		$status      = $args['status'] ?? 'publish';
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = (int) ( $args['per_page'] ?? 25 );
		$only_issues = ! empty( $args['only_issues'] );
		$plugin      = Brownie_Adapters::detect_seo_plugin();

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'seo_plugin'  => $plugin,
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$len = static function ( string $s ): int {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
		};

		$all_items    = array();
		$scan_limited = false;
		$query        = null;
		$posts_iter   = array();

		if ( $only_issues ) {
			// v2.2.2: Scan in batches of 200 (meta primed per batch) instead of loading every post at once; stop at 5,000.
			$scan_cap = (int) apply_filters( 'brownie_scan_cap', 5000 );
			$scanned  = 0;
			for ( $batch = 1; ; $batch++ ) {
				$ids = get_posts(
					array(
						'post_type'      => $post_type,
						'post_status'    => $status,
						'orderby'        => 'ID',
						'order'          => 'ASC',
						'posts_per_page' => 200,
						'paged'          => $batch,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
				if ( empty( $ids ) ) {
					break;
				}
				update_meta_cache( 'post', $ids );
				foreach ( $ids as $bid ) {
					$posts_iter[] = (int) $bid;
				}
				$scanned += count( $ids );
				if ( count( $ids ) < 200 ) {
					break;
				}
				if ( $scanned >= $scan_cap ) {
					$scan_limited = true;
					break;
				}
			}
		} else {
			$query      = new WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => $status,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => $per_page,
					'paged'          => $page,
				)
			);
			$posts_iter = $query->posts;
		}

		foreach ( $posts_iter as $p ) {
			$p = get_post( $p );
			if ( ! $p ) {
				continue;
			}
			$seo    = Brownie_Adapters::get_all_seo_fields( (int) $p->ID );
			$t_len  = $len( $seo['title'] );
			$d_len  = $len( $seo['description'] );
			$issues = array();

			if ( 0 === $t_len ) {
				$issues[] = 'missing_title';
			} elseif ( $t_len > 60 ) {
				$issues[] = 'title_too_long';
			}
			if ( 0 === $d_len ) {
				$issues[] = 'missing_description';
			} elseif ( $d_len > 160 ) {
				$issues[] = 'description_too_long';
			}
			if ( '' === $seo['focus_keyword'] ) {
				$issues[] = 'missing_keyword';
			}
			// v2: Flag noindexed pages in SEO list (D-SEO-07).
			if ( 'noindex' === $seo['robots'] ) {
				$issues[] = 'noindex';
			}

			if ( $only_issues && empty( $issues ) ) {
				continue;
			}

			$all_items[] = array(
				'id'            => (int) $p->ID,
				'title'         => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'           => get_permalink( $p ),
				'seo_title'     => $seo['title'],
				'description'   => $seo['description'],
				'focus_keyword' => $seo['focus_keyword'],
				'canonical'     => $seo['canonical'],
				'robots'        => $seo['robots'],
				'social_image'  => $seo['social_image'],
				'lengths'       => array(
					'title'       => $t_len,
					'description' => $d_len,
				),
				'issues'        => $issues,
			);
		}

		if ( $only_issues ) {
			$total       = count( $all_items );
			$total_pages = (int) ceil( $total / max( 1, $per_page ) );
			$items       = array_slice( $all_items, ( $page - 1 ) * $per_page, $per_page );
		} else {
			$items       = $all_items;
			$total       = (int) $query->found_posts;
			$total_pages = (int) $query->max_num_pages;
		}

		return Brownie_Core::ok(
			array(
				'seo_plugin'  => $plugin,
				'notice'      => ( 'none' === $plugin ) ? __( 'No SEO plugin detected.', 'brownie' ) : ( $scan_limited ? __( 'Large site: only the first 5,000 items were scanned for issues.', 'brownie' ) : '' ),
				'scan_limited' => $scan_limited,
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'total_pages' => $total_pages,
			)
		);
	}

	public static function heading_check( array $args, array $context ): array {
		unset( $context );
		$post_type   = $args['post_type'] ?? 'page';
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = min( 20, (int) ( $args['per_page'] ?? 10 ) );
		$only_issues = ! empty( $args['only_issues'] );

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$source = ( isset( $args['source'] ) && 'content' === $args['source'] ) ? 'content' : 'live';

		$items = array();
		foreach ( $query->posts as $p ) {
			$content_rendered = self::render_post_html_and_headings( (int) $p->ID );
			$content_h1s      = array();
			foreach ( ( $content_rendered['headings'] ?? array() ) as $h ) {
				if ( 'h1' === $h['level'] ) {
					$content_h1s[] = $h['text'];
				}
			}
			$h1_content = count( $content_h1s );

			// v2: B3 Return both h1_live (null if not fetched/failed) and h1_content.
			$h1_live  = null;
			$live_h1s = array();
			$used     = 'content';

			if ( 'live' === $source ) {
				$permalink = get_permalink( $p );
				$response  = $permalink ? wp_remote_get(
					add_query_arg( 'brownie_check', time(), $permalink ),
					array(
						'timeout'     => 10,
						'redirection' => 3,
					)
				) : null;
				if ( $response && ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$live_parsed = self::parse_html( (string) wp_remote_retrieve_body( $response ) );
					foreach ( ( $live_parsed['headings'] ?? array() ) as $h ) {
						if ( 'h1' === $h['level'] ) {
							$live_h1s[] = $h['text'];
						}
					}
					$h1_live = count( $live_h1s );
					$used    = 'live';
				}
			}

			Brownie_Guard::touch_inflight();

			$effective_count = ( null !== $h1_live ) ? $h1_live : $h1_content;
			$effective_texts = ( null !== $h1_live ) ? $live_h1s : $content_h1s;
			$issue           = '';
			if ( 0 === $effective_count ) {
				$issue = 'missing_h1';
			} elseif ( $effective_count > 1 ) {
				$issue = 'multiple_h1';
			}

			if ( $only_issues && '' === $issue ) {
				continue;
			}

			$items[] = array(
				'id'         => (int) $p->ID,
				'title'      => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'url'        => get_permalink( $p ),
				'h1_live'    => $h1_live,
				'h1_content' => $h1_content,
				'h1_count'   => $effective_count,
				'h1_texts'   => $effective_texts,
				'issue'      => $issue,
				'checked'    => $used,
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	public static function images_list( array $args, array $context ): array {
		unset( $context );
		$page        = (int) ( $args['page'] ?? 1 );
		$per_page    = (int) ( $args['per_page'] ?? 50 );
		$missing_alt = ! empty( $args['missing_alt'] );
		$search      = isset( $args['search'] ) ? (string) $args['search'] : '';
		$ids         = isset( $args['ids'] ) && is_array( $args['ids'] ) ? array_map( 'intval', $args['ids'] ) : array();

		$q_args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( '' !== $search ) {
			$q_args['s'] = $search;
		}
		if ( ! empty( $ids ) ) {
			$q_args['post__in'] = $ids;
		}
		if ( $missing_alt ) {
			$q_args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_attachment_image_alt',
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		$query = new WP_Query( $q_args );
		$items = array();

		foreach ( $query->posts as $att ) {
			$url     = wp_get_attachment_url( $att->ID );
			$file    = get_attached_file( $att->ID );
			$alt     = (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true );
			$parent  = (int) $att->post_parent;
			$items[] = array(
				'id'           => (int) $att->ID,
				'url'          => $url ? $url : '',
				'file_name'    => $file ? basename( $file ) : '',
				'title'        => (string) $att->post_title,
				'alt'          => $alt,
				'caption'      => (string) $att->post_excerpt,
				'parent_id'    => $parent,
				'parent_title' => $parent > 0 ? html_entity_decode( get_the_title( $parent ), ENT_QUOTES, 'UTF-8' ) : '',
			);
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	// v2: Helper to extract href links from HTML.
	private static function extract_links_from_html( string $html ): array {
		$links = array();
		if ( '' === trim( $html ) ) {
			return $links;
		}
		if ( class_exists( 'DOMDocument' ) ) {
			$prev_err = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_err );

			if ( $loaded ) {
				$xpath = new DOMXPath( $dom );
				foreach ( $xpath->query( '//a[@href]' ) as $a ) {
					$href   = trim( (string) $a->getAttribute( 'href' ) );
					$anchor = trim( preg_replace( '/\s+/u', ' ', (string) $a->textContent ) );
					if ( '' !== $href ) {
						$links[] = array(
							'href'   => $href,
							'anchor' => $anchor,
						);
					}
				}
				return $links;
			}
		}
		if ( preg_match_all( '/<a\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$links[] = array(
					'href'   => trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ),
					'anchor' => trim( wp_strip_all_tags( $m[2] ) ),
				);
			}
		}
		return $links;
	}

	// v2: D-SEO-09 broken-links tool.
	public static function broken_links( array $args, array $context ): array {
		unset( $context );
		$post_type        = $args['post_type'] ?? 'page';
		$page             = (int) ( $args['page'] ?? 1 );
		$per_page         = min( 20, (int) ( $args['per_page'] ?? 10 ) );
		$include_external = ! empty( $args['include_external'] );

		if ( ! post_type_exists( $post_type ) ) {
			return Brownie_Core::ok(
				array(
					'items'       => array(),
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => 0,
					'total_pages' => 0,
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$home_host     = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$home_scheme   = (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$external_used = 0;
		$internal_http = 0; // v2-fix: cap slow internal HTTP checks per call.
		$capped        = false;
		$broken        = array();

		$check_http = static function ( string $url ): array {
			$tkey   = 'brownie_lnk_' . md5( $url );
			$cached = get_transient( $tkey );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			// v2.2.2: wp_safe_remote_* refuses localhost/private-network targets, also after redirects.
			$resp = wp_safe_remote_head(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 3,
				)
			);
			$code = ! is_wp_error( $resp ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
			if ( is_wp_error( $resp ) || in_array( $code, array( 403, 405, 501 ), true ) ) {
				$resp = wp_safe_remote_get(
					$url,
					array(
						'timeout'             => 5,
						'redirection'         => 3,
						'limit_response_size' => 16384,
					)
				);
			}
			if ( is_wp_error( $resp ) ) {
				$res = array(
					'ok'     => false,
					'status' => 0,
					'reason' => $resp->get_error_message(),
				);
			} else {
				$code = (int) wp_remote_retrieve_response_code( $resp );
				$res  = array(
					'ok'     => ( $code > 0 && $code < 400 ),
					'status' => $code,
					'reason' => $code >= 400 ? sprintf( 'HTTP %d', $code ) : '',
				);
			}
			set_transient( $tkey, $res, HOUR_IN_SECONDS );
			return $res;
		};

		foreach ( $query->posts as $p ) {
			$rendered = self::render_post_html_and_headings( (int) $p->ID );
			$links    = self::extract_links_from_html( (string) ( $rendered['html'] ?? '' ) );
			$p_title  = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );

			foreach ( $links as $lnk ) {
				$href = $lnk['href'];
				if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '//' ) ) {
					$href = $home_scheme . ':' . $href;
				} elseif ( 0 === strpos( $href, '/' ) ) {
					$href = home_url( $href );
				} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
					$base = trailingslashit( (string) get_permalink( $p ) );
					$href = $base . ltrim( $href, './' );
				}

				$host        = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				$is_external = ( '' !== $host && $host !== $home_host );

				if ( $is_external ) {
					if ( ! $include_external || $external_used >= 30 ) {
						continue;
					}
					++$external_used;
					$check = $check_http( $href );
					if ( ! $check['ok'] ) {
						$broken[] = array(
							'post_id'    => (int) $p->ID,
							'post_title' => $p_title,
							'url'        => $href,
							'anchor'     => $lnk['anchor'],
							'status'     => $check['status'],
							'reason'     => $check['reason'],
							'external'   => true,
						);
					}
				} else {
					$target_id = (int) url_to_postid( $href );
					if ( $target_id > 0 ) {
						$tp = get_post( $target_id );
						if ( $tp && 'publish' === $tp->post_status ) {
							continue;
						}
					}
					$path = (string) wp_parse_url( $href, PHP_URL_PATH );
					if ( preg_match( '#\.(jpg|jpeg|png|gif|webp|svg|pdf|zip|css|js)$#i', $path ) ) {
						continue;
					}
					if ( false === get_transient( 'brownie_lnk_' . md5( $href ) ) ) {
						if ( $internal_http >= 40 ) {
							$capped = true;
							continue;
						}
						++$internal_http;
					}
					$check = $check_http( $href );
					if ( ! $check['ok'] ) {
						$broken[] = array(
							'post_id'    => (int) $p->ID,
							'post_title' => $p_title,
							'url'        => $href,
							'anchor'     => $lnk['anchor'],
							'status'     => $check['status'],
							'reason'     => $check['reason'],
							'external'   => false,
						);
					}
				}
			}
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'items'            => $broken,
				'pages_checked'    => count( $query->posts ),
				'external_checked' => $external_used,
				'internal_checked' => $internal_http,
				'note'             => $capped ? __( 'Stopped after 40 new internal link checks; run the same page again to check the rest (results are cached for 1 hour).', 'brownie' ) : '',
				'page'             => $page,
				'per_page'         => $per_page,
				'total'            => (int) $query->found_posts,
				'total_pages'      => (int) $query->max_num_pages,
			)
		);
	}

	// v2: D-SEO-10 orphan-pages tool.
	public static function orphan_pages( array $args, array $context ): array {
		unset( $context );
		$refresh = ! empty( $args['refresh'] );
		$cached  = $refresh ? false : get_transient( 'brownie_orphan_graph' );

		if ( is_array( $cached ) ) {
			return Brownie_Core::ok( $cached + array( 'cached' => true ) );
		}

		$allowed_types = Brownie_Adapters::allowed_post_types();
		$posts         = get_posts(
			array(
				'post_type'      => $allowed_types,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$limit_hit = ( count( $posts ) >= 300 );
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$incoming  = array();
		$url_map   = array();

		foreach ( $posts as $p ) {
			$incoming[ (int) $p->ID ] = 0;
			$perm                     = untrailingslashit( (string) get_permalink( $p ) );
			if ( '' !== $perm ) {
				$url_map[ $perm ] = (int) $p->ID;
			}
		}

		$started   = microtime( true ); // v2-fix: time budget.
		$timed_out = false;
		foreach ( $posts as $p ) {
			if ( microtime( true ) - $started > 40 ) {
				$timed_out = true;
				break;
			}
			$src_id   = (int) $p->ID;
			$rendered = self::render_post_html_and_headings( $src_id );
			$links    = self::extract_links_from_html( (string) ( $rendered['html'] ?? '' ) );
			foreach ( $links as $lnk ) {
				$href = $lnk['href'];
				if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '/' ) ) {
					$href = home_url( $href );
				}
				$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				if ( '' !== $host && $host !== $home_host ) {
					continue;
				}
				$clean_url = untrailingslashit( (string) strtok( $href, '#?' ) );
				$target_id = $url_map[ $clean_url ] ?? (int) url_to_postid( $href );
				if ( $target_id > 0 && $target_id !== $src_id && isset( $incoming[ $target_id ] ) ) {
					++$incoming[ $target_id ];
				}
			}
			Brownie_Guard::touch_inflight();
		}

		// Include nav menu items as incoming links.
		$menus = wp_get_nav_menus();
		if ( is_array( $menus ) ) {
			foreach ( $menus as $menu ) {
				$menu_items = wp_get_nav_menu_items( $menu->term_id );
				if ( ! is_array( $menu_items ) ) {
					continue;
				}
				foreach ( $menu_items as $mi ) {
					$target_id = 0;
					if ( ! empty( $mi->object_id ) && 'post_type' === ( $mi->type ?? '' ) ) {
						$target_id = (int) $mi->object_id;
					} elseif ( ! empty( $mi->url ) ) {
						$clean_url = untrailingslashit( (string) strtok( $mi->url, '#?' ) );
						$target_id = $url_map[ $clean_url ] ?? (int) url_to_postid( $mi->url );
					}
					if ( $target_id > 0 && isset( $incoming[ $target_id ] ) ) {
						++$incoming[ $target_id ];
					}
				}
			}
		}

		$front_id = (int) get_option( 'page_on_front' );
		$posts_id = (int) get_option( 'page_for_posts' );
		$orphans  = array();

		foreach ( $posts as $p ) {
			$pid = (int) $p->ID;
			if ( $pid === $front_id || $pid === $posts_id ) {
				continue;
			}
			if ( 0 === ( $incoming[ $pid ] ?? 0 ) ) {
				$orphans[] = array(
					'id'        => $pid,
					'title'     => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
					'url'       => get_permalink( $p ),
					'post_type' => $p->post_type,
				);
			}
		}

		$result = array(
			'items'     => $orphans,
			'total'     => count( $orphans ),
			'scanned'   => count( $posts ),
			'limit_hit' => $limit_hit,
			'cached'    => false,
		);
		if ( $timed_out ) {
			// v2-fix: an unfinished scan would report false orphans, so say so and don't cache it.
			$result['incomplete'] = true;
			$result['note']       = __( 'Scan stopped after 40 seconds, so some links were not counted and some pages may be wrongly listed. Try again later or on a faster moment.', 'brownie' );
			return Brownie_Core::ok( $result );
		}
		set_transient( 'brownie_orphan_graph', $result, HOUR_IN_SECONDS );

		return Brownie_Core::ok( $result );
	}

	// v2: D-SEO-11 oversized-images tool.
	public static function oversized_images( array $args, array $context ): array {
		unset( $context );
		$min_kb   = (int) ( $args['min_kb'] ?? 300 );
		$max_px   = (int) ( $args['max_px'] ?? 2560 );
		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );

		// v2.2.2: Load image IDs in batches of 500 (meta primed per batch), capped at 10,000 images.
		$scan_cap     = (int) apply_filters( 'brownie_image_scan_cap', 10000 );
		$scan_limited = false;
		$att_ids      = array();
		for ( $batch = 1; ; $batch++ ) {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post_status'    => 'inherit',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => 500,
					'paged'          => $batch,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( empty( $ids ) ) {
				break;
			}
			update_meta_cache( 'post', $ids );
			foreach ( $ids as $bid ) {
				$att_ids[] = (int) $bid;
			}
			if ( count( $ids ) < 500 ) {
				break;
			}
			if ( count( $att_ids ) >= $scan_cap ) {
				$scan_limited = true;
				break;
			}
		}

		$matches = array();
		foreach ( $att_ids as $att_id ) {
			$att_id = (int) $att_id;
			$meta   = wp_get_attachment_metadata( $att_id );
			$file   = get_attached_file( $att_id );
			$bytes  = 0;
			if ( is_array( $meta ) && ! empty( $meta['filesize'] ) ) {
				$bytes = (int) $meta['filesize'];
			} elseif ( $file && file_exists( $file ) ) {
				$bytes = (int) filesize( $file );
			}
			$kb     = (int) round( $bytes / 1024 );
			$width  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;

			if ( $kb > $min_kb || $width > $max_px || $height > $max_px ) {
				$att       = get_post( $att_id );
				$parent_id = $att ? (int) $att->post_parent : 0;
				$matches[] = array(
					'id'           => $att_id,
					'url'          => wp_get_attachment_url( $att_id ) ? wp_get_attachment_url( $att_id ) : '',
					'file_name'    => $file ? basename( $file ) : '',
					'bytes'        => $bytes,
					'kb'           => $kb,
					'width'        => $width,
					'height'       => $height,
					'dimensions'   => ( $width > 0 && $height > 0 ) ? ( $width . 'x' . $height ) : '',
					'parent_id'    => $parent_id,
					'parent_title' => $parent_id > 0 ? html_entity_decode( get_the_title( $parent_id ), ENT_QUOTES, 'UTF-8' ) : '',
				);
			}
		}

		usort(
			$matches,
			static function ( $a, $b ): int {
				return $b['bytes'] <=> $a['bytes'];
			}
		);

		$total       = count( $matches );
		$total_pages = (int) ceil( $total / $per_page );
		$slice       = array_slice( $matches, ( $page - 1 ) * $per_page, $per_page );
		foreach ( $slice as &$item ) {
			unset( $item['bytes'] );
		}
		unset( $item );

		return Brownie_Core::ok(
			array(
				'items'       => $slice,
				'scan_limited' => $scan_limited,
				'min_kb'      => $min_kb,
				'max_px'      => $max_px,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'total_pages' => $total_pages,
			)
		);
	}

	// v2: D-MAINT-02 unused-images tool.
	public static function unused_images( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);

		$site_icon   = (int) get_option( 'site_icon' );
		$custom_logo = (int) get_theme_mod( 'custom_logo' );
		$items       = array();

		foreach ( $query->posts as $att ) {
			$att_id = (int) $att->ID;
			if ( $att_id === $site_icon || $att_id === $custom_logo ) {
				continue;
			}

			// 1. Featured image.
			$is_thumb = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1",
					(string) $att_id
				)
			);
			if ( $is_thumb ) {
				continue;
			}

			// 2. WooCommerce product gallery.
			$in_gallery = $wpdb->get_var(
				$wpdb->prepare(
					// v2.3.0: Portable match of an ID inside a comma list (FIND_IN_SET is MySQL-only; SQLite/Playground lack it).
					"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND ( meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 1",
					(string) $att_id,
					$wpdb->esc_like( (string) $att_id ) . ',%',
					'%,' . $wpdb->esc_like( (string) $att_id ),
					'%,' . $wpdb->esc_like( (string) $att_id ) . ',%'
				)
			);
			if ( $in_gallery ) {
				continue;
			}

			$file      = get_attached_file( $att_id );
			$file_name = $file ? basename( $file ) : '';
			$base_name = '' !== $file_name ? preg_replace( '/(-scaled|-\d+x\d+)?(\.[^.]+)$/i', '$2', $file_name ) : '';

			// 3. Referenced in post_content by wp-image-{id} or filename.
			$wp_img_like = '%' . $wpdb->esc_like( 'wp-image-' . $att_id ) . '%';
			if ( '' !== $base_name ) {
				$name_no_ext = pathinfo( $base_name, PATHINFO_FILENAME );
				$file_like   = '%' . $wpdb->esc_like( $name_no_ext ) . '%';
				$in_content  = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_type != 'revision' AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
						$wp_img_like,
						$file_like
					)
				);
			} else {
				$in_content = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->posts} WHERE post_status != 'trash' AND post_type != 'revision' AND post_content LIKE %s LIMIT 1",
						$wp_img_like
					)
				);
			}
			if ( $in_content ) {
				continue;
			}

			// 4. Referenced in _elementor_data.
			$el_id_like1 = '%' . $wpdb->esc_like( '"id":' . $att_id ) . '%';
			$el_id_like2 = '%' . $wpdb->esc_like( '"id": ' . $att_id ) . '%';
			if ( '' !== $base_name ) {
				$name_no_ext  = pathinfo( $base_name, PATHINFO_FILENAME );
				$file_like    = '%' . $wpdb->esc_like( $name_no_ext ) . '%';
				$in_elementor = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1",
						$el_id_like1,
						$el_id_like2,
						$file_like
					)
				);
			} else {
				$in_elementor = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1",
						$el_id_like1,
						$el_id_like2
					)
				);
			}
			if ( $in_elementor ) {
				continue;
			}

			$url     = wp_get_attachment_url( $att_id );
			$items[] = array(
				'id'        => $att_id,
				'url'       => $url ? $url : '',
				'file_name' => $file_name,
				'title'     => (string) $att->post_title,
				'uploaded'  => $att->post_date_gmt,
				'note'      => __( 'Probably unused — check before deleting.', 'brownie' ),
			);
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'scanned'     => count( $query->posts ),
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'note'        => __( 'Probably unused — check before deleting. Brownie never deletes media files.', 'brownie' ),
			)
		);
	}

	public static function redirects_list( array $args, array $context ): array {
		unset( $context );
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$status   = (string) ( $args['status'] ?? 'all' );
		$res      = Brownie_Adapters::list_redirects( $page, $per_page, $status );

		return Brownie_Core::ok(
			array(
				'items'       => $res['items'],
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $res['total'],
				'total_pages' => (int) ceil( $res['total'] / $per_page ),
			)
		);
	}

	// v2: D-REDIR-04 not-found-list tool.
	public static function not_found_list( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$offset   = ( $page - 1 ) * $per_page;

		$rm_table    = $wpdb->prefix . 'rank_math_404_logs';
		$brownie_404 = brownie_table_404();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$has_rm   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rm_table ) ) === $rm_table );
		$rm_count = 0;
		if ( $has_rm ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rm_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$rm_table}`" );
		}

		if ( $has_rm && $rm_count > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT uri, times_accessed, accessed, referer FROM `{$rm_table}` ORDER BY times_accessed DESC, accessed DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
			$items = array();
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$items[] = array(
						'uri'       => (string) ( $r['uri'] ?? '' ),
						'hits'      => (int) ( $r['times_accessed'] ?? 0 ),
						'last_seen' => (string) ( $r['accessed'] ?? '' ),
						'referer'   => (string) ( $r['referer'] ?? '' ),
					);
				}
			}
			return Brownie_Core::ok(
				array(
					'source'      => 'rankmath',
					'items'       => $items,
					'page'        => $page,
					'per_page'    => $per_page,
					'total'       => $rm_count,
					'total_pages' => (int) ceil( $rm_count / $per_page ),
					'hint'        => '',
				)
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$b_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$brownie_404}`" );
		$items   = array();
		if ( $b_count > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT uri, hits, last_seen, referer FROM `{$brownie_404}` ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$items[] = array(
						'uri'       => (string) ( $r['uri'] ?? '' ),
						'hits'      => (int) ( $r['hits'] ?? 0 ),
						'last_seen' => (string) ( $r['last_seen'] ?? '' ),
						'referer'   => (string) ( $r['referer'] ?? '' ),
					);
				}
			}
		}

		$source = $has_rm ? 'rankmath' : 'brownie';
		if ( $b_count > 0 ) {
			$source = 'brownie';
		}

		return Brownie_Core::ok(
			array(
				'source'      => $source,
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $b_count,
				'total_pages' => (int) ceil( $b_count / $per_page ),
				'hint'        => ( 0 === $b_count ) ? __( "Turn on Rank Math 404 Monitor or Brownie's 404 log in Settings -> General.", 'brownie' ) : '',
			)
		);
	}

	// v2: D-CONTENT-02 business-info-get tool.
	public static function business_info_get( array $args, array $context ): array {
		unset( $args, $context );
		return Brownie_Core::ok(
			array(
				'fields' => Brownie_Adapters::get_business_info(),
			)
		);
	}

	// v2: D-REPORT-02 report-data tool.
	public static function report_data( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$month = isset( $args['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $args['month'] )
			? (string) $args['month']
			: ( new DateTimeImmutable( 'first day of last month', $tz ) )->format( 'Y-m' );

		try {
			$start_local = new DateTimeImmutable( $month . '-01 00:00:00', $tz );
		} catch ( Throwable $e ) {
			return Brownie_Core::error( 'invalid_input', __( 'Month must be in YYYY-MM format.', 'brownie' ) );
		}
		$end_local = $start_local->modify( 'first day of next month' );
		$start_utc = $start_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$end_utc   = $end_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

		$log_table  = brownie_table_log();
		$jobs_table = brownie_table_jobs();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by_tool_status = $wpdb->get_results( $wpdb->prepare( "SELECT tool, status, COUNT(*) AS cnt FROM `{$log_table}` WHERE created_at >= %s AND created_at < %s GROUP BY tool, status", $start_utc, $end_utc ), ARRAY_A );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM `{$log_table}` WHERE object_type = 'post' AND status = 'applied' AND tool != 'undo' AND created_at >= %s AND created_at < %s LIMIT 50", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$seo_filled = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'seo-update' AND status = 'applied' AND old_value = '' AND new_value != '' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$alts_added = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'images-update' AND field = 'alt' AND status = 'applied' AND old_value = '' AND new_value != '' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirects_created = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'redirect-create' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirects_switched = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'redirect-set-status' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$undos = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$log_table}` WHERE tool = 'undo' AND status = 'applied' AND created_at >= %s AND created_at < %s", $start_utc, $end_utc ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs_rows = $wpdb->get_results( $wpdb->prepare( "SELECT job_id, ai_name, label, status, change_count, watchdog, created_at FROM `{$jobs_table}` WHERE created_at >= %s AND created_at < %s ORDER BY id DESC LIMIT 100", $start_utc, $end_utc ), ARRAY_A );

		$pages_touched = array();
		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $pid ) {
				$pid             = (int) $pid;
				$pages_touched[] = array(
					'id'    => $pid,
					'title' => get_post( $pid ) ? html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) : ( '#' . $pid ),
				);
			}
		}

		$jobs_summary = array();
		if ( is_array( $jobs_rows ) ) {
			foreach ( $jobs_rows as $jr ) {
				$wd_status = 'none';
				if ( ! empty( $jr['watchdog'] ) ) {
					$wd = json_decode( $jr['watchdog'], true );
					if ( is_array( $wd ) ) {
						$wd_status = ! empty( $wd['passed'] ) ? 'passed' : ( ! empty( $wd['inconclusive'] ) ? 'inconclusive' : 'failed' );
					}
				}
				$jobs_summary[] = array(
					'job_id'       => $jr['job_id'],
					'label'        => $jr['label'],
					'ai_name'      => $jr['ai_name'],
					'status'       => $jr['status'],
					'change_count' => (int) $jr['change_count'],
					'watchdog'     => $wd_status,
					'created_at'   => $jr['created_at'],
				);
			}
		}

		$guard     = brownie_get_guard();
		$incidents = array();
		foreach ( $guard['incidents'] as $inc ) {
			$t = (string) ( $inc['time'] ?? '' );
			if ( $t >= $start_utc && $t < $end_utc ) {
				$incidents[] = array(
					'type'    => (string) ( $inc['type'] ?? '' ),
					'tool'    => (string) ( $inc['tool'] ?? '' ),
					'message' => (string) ( $inc['message'] ?? '' ),
					'time'    => $t,
				);
			}
		}

		// Current snapshot: SEO issue counts, missing alt count, Site Health issue count.
		$seo_issue_counts = array();
		foreach ( Brownie_Adapters::allowed_post_types() as $pt ) {
			if ( ! post_type_exists( $pt ) ) {
				continue;
			}
			$res                     = self::seo_list(
				array(
					'post_type'   => $pt,
					'status'      => 'publish',
					'page'        => 1,
					'per_page'    => 1,
					'only_issues' => true,
				),
				array()
			);
			$seo_issue_counts[ $pt ] = ! empty( $res['ok'] ) ? (int) ( $res['data']['total'] ?? 0 ) : 0;
		}

		$missing_alt_q = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_wp_attachment_image_alt',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_wp_attachment_image_alt',
						'value'   => '',
						'compare' => '=',
					),
				),
			)
		);

		$health_res         = self::health_report( array(), array() );
		$site_health_issues = ! empty( $health_res['ok'] ) ? count( $health_res['data']['site_health_issues'] ?? array() ) : 0;

		return Brownie_Core::ok(
			array(
				'month'              => $month,
				'changes_by_tool'    => is_array( $by_tool_status ) ? $by_tool_status : array(),
				'pages_touched_cnt'  => count( $pages_touched ),
				'pages_touched'      => $pages_touched,
				'seo_fields_filled'  => $seo_filled,
				'alts_added'         => $alts_added,
				'redirects_created'  => $redirects_created,
				'redirects_switched' => $redirects_switched,
				'undos'              => $undos,
				'jobs'               => $jobs_summary,
				'incidents'          => $incidents,
				'snapshot'           => array(
					'site_health_issues' => $site_health_issues,
					'seo_issues_by_type' => $seo_issue_counts,
					'images_missing_alt' => (int) $missing_alt_q->found_posts,
				),
			)
		);
	}

	public static function log_list( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$page     = (int) ( $args['page'] ?? 1 );
		$per_page = (int) ( $args['per_page'] ?? 50 );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = brownie_table_log();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['job_id'] ) ) {
			$where[]  = 'job_id = %s';
			$params[] = (string) $args['job_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		if ( ! empty( $args['tool'] ) ) {
			$where[]  = 'tool = %s';
			$params[] = (string) $args['tool'];
		}

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$rows_sql  = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total      = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			$row_params = array_merge( $params, array( $per_page, $offset ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $row_params ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ), ARRAY_A );
		}

		$cut = static function ( string $val ): string {
			if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
				return mb_strlen( $val, 'UTF-8' ) > 200 ? mb_substr( $val, 0, 200, 'UTF-8' ) . '...' : $val;
			}
			return strlen( $val ) > 200 ? substr( $val, 0, 200 ) . '...' : $val;
		};

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$items[] = array(
					'id'          => (int) $r['id'],
					'job_id'      => $r['job_id'],
					'tool'        => $r['tool'],
					'object_type' => $r['object_type'],
					'object_id'   => (int) $r['object_id'],
					'field'       => $r['field'],
					'old_value'   => $cut( (string) $r['old_value'] ),
					'new_value'   => $cut( (string) $r['new_value'] ),
					'ai_name'     => $r['ai_name'],
					'status'      => $r['status'],
					'created_at'  => $r['created_at'],
				);
			}
		}

		return Brownie_Core::ok(
			array(
				'items'       => $items,
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}
}

/* ===================== SECTION 08: WRITE TOOLS + JOB TOOLS ===================== */

class Brownie_Write_Tools {

	public static function job_start( array $args, array $context ): array {
		$label   = (string) $args['label'];
		$ai_name = ! empty( $args['ai_name'] ) ? (string) $args['ai_name'] : $context['ai_name'];
		$job_id  = Brownie_Core::create_job( $label, $ai_name, (int) $context['user_id'] );

		return Brownie_Core::ok(
			array(
				'job_id'  => $job_id,
				'label'   => $label,
				'ai_name' => $ai_name,
				'status'  => 'open',
			)
		);
	}

	public static function job_finish( array $args, array $context ): array {
		unset( $context );
		global $wpdb;

		$job_id = (string) $args['job_id'];
		$job    = Brownie_Core::get_job( $job_id );
		if ( ! $job ) {
			return Brownie_Core::error( 'not_found', __( 'Job not found.', 'brownie' ) );
		}
		if ( 'open' !== $job['status'] ) {
			return Brownie_Core::error( 'invalid_job', sprintf( __( 'Job is already %s.', 'brownie' ), $job['status'] ) );
		}

		$log_table = brownie_table_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS cnt FROM `{$log_table}` WHERE job_id = %s GROUP BY status", $job_id ), ARRAY_A );

		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$counts[ $r['status'] ] = (int) $r['cnt'];
			}
		}

		$watchdog = Brownie_Guard::run_watchdog( $job_id );
		if ( ! empty( $watchdog['passed'] ) || ! empty( $watchdog['inconclusive'] ) ) {
			Brownie_Core::mark_job_finished( $job_id, $watchdog, 'finished' );
		}

		$updated_job = Brownie_Core::get_job( $job_id );

		return Brownie_Core::ok(
			array(
				'job_id'   => $job_id,
				'status'   => $updated_job ? $updated_job['status'] : 'finished',
				'counts'   => $counts,
				'watchdog' => $watchdog,
			)
		);
	}

	public static function seo_update( array $args, array $context ): array {
		$plugin = Brownie_Adapters::detect_seo_plugin();
		if ( 'none' === $plugin ) {
			return Brownie_Core::error( 'no_seo_plugin', __( 'No supported SEO plugin (Rank Math or Yoast SEO) is active.', 'brownie' ) );
		}

		$post_id = (int) $args['post_id'];
		if ( ! get_post( $post_id ) ) {
			return Brownie_Core::error( 'not_found', __( 'Post not found.', 'brownie' ) );
		}

		// v2: Support robots and social_image alongside existing SEO fields.
		$allowed_fields = array( 'title', 'description', 'focus_keyword', 'canonical', 'robots', 'social_image' );
		$expected_old   = isset( $args['expected_old'] ) && is_array( $args['expected_old'] ) ? $args['expected_old'] : array();
		$changes        = array();

		// v2-fix: check the social image first, so a bad image can't leave the other fields half-saved.
		$resolved_social = null;
		if ( array_key_exists( 'social_image', $args ) ) {
			$resolved_social = Brownie_Adapters::resolve_social_image( (string) $args['social_image'], true );
			if ( is_wp_error( $resolved_social ) ) {
				return Brownie_Core::error( $resolved_social->get_error_code(), $resolved_social->get_error_message() );
			}
		}

		foreach ( $allowed_fields as $field ) {
			if ( ! array_key_exists( $field, $args ) ) {
				continue;
			}
			$has_expected = array_key_exists( $field, $expected_old );
			$exp_val      = $has_expected ? (string) $expected_old[ $field ] : '';

			if ( 'social_image' === $field ) {
				$resolved      = $resolved_social;
				$sanitized_new = $resolved['url'];
				$img_id        = (int) $resolved['id'];
				if ( $has_expected && '' !== trim( $exp_val ) && ctype_digit( trim( $exp_val ) ) ) {
					$exp_res = Brownie_Adapters::resolve_social_image( $exp_val, false );
					if ( ! is_wp_error( $exp_res ) ) {
						$exp_val = $exp_res['url'];
					}
				}
				$changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $post_id,
						'field'        => 'social_image',
						'new_value'    => $sanitized_new,
						'requested'    => $sanitized_new,
						'has_expected' => $has_expected,
						'expected_old' => $exp_val,
						'reader'       => static function () use ( $post_id ): string {
							return Brownie_Adapters::get_seo_field( $post_id, 'social_image' );
						},
						'writer'       => static function ( string $val ) use ( $post_id, $img_id, $sanitized_new ): void {
							// v2-fix: when restoring the old URL, look its ID up again (null) instead of using the new image's ID.
							$use_id = ( '' === $val ) ? 0 : ( $val === $sanitized_new ? $img_id : null );
							Brownie_Adapters::set_seo_field( $post_id, 'social_image', $val, $use_id );
						},
					)
				);
				continue;
			}

			$sanitized_new = Brownie_Adapters::sanitize_seo_value( $field, (string) $args[ $field ] );
			$changes[]     = Brownie_Core::apply_field_change(
				array(
					'context'      => $context,
					'object_type'  => 'post',
					'object_id'    => $post_id,
					'field'        => $field,
					'new_value'    => $sanitized_new,
					'requested'    => trim( (string) $args[ $field ] ),
					'has_expected' => $has_expected,
					'expected_old' => $exp_val,
					'reader'       => static function () use ( $post_id, $field ): string {
						return Brownie_Adapters::get_seo_field( $post_id, $field );
					},
					'writer'       => static function ( string $val ) use ( $post_id, $field ): void {
						Brownie_Adapters::set_seo_field( $post_id, $field, $val );
					},
				)
			);
		}

		if ( empty( $changes ) ) {
			return Brownie_Core::error( 'invalid_input', __( 'Provide at least one SEO field to update.', 'brownie' ) );
		}

		return Brownie_Core::ok(
			array(
				'post_id'    => $post_id,
				'seo_plugin' => $plugin,
				'dry_run'    => ! empty( $context['dry_run'] ),
				'changes'    => $changes,
			)
		);
	}

	public static function images_update( array $args, array $context ): array {
		$items   = $args['images'];
		$results = array();

		foreach ( $items as $item ) {
			$att_id = (int) $item['id'];
			$post   = get_post( $att_id );
			if ( ! $post || 'attachment' !== $post->post_type || 0 !== strpos( (string) $post->post_mime_type, 'image/' ) ) {
				$results[] = array(
					'id'      => $att_id,
					'error'   => 'not_found',
					'message' => __( 'Image attachment not found.', 'brownie' ),
					'changes' => array(),
				);
				continue;
			}
			if ( ! current_user_can( 'edit_post', $att_id ) ) {
				$results[] = array(
					'id'      => $att_id,
					'error'   => 'forbidden',
					'message' => __( 'You do not have permission to edit this image.', 'brownie' ),
					'changes' => array(),
				);
				continue;
			}

			$expected_old = isset( $item['expected_old'] ) && is_array( $item['expected_old'] ) ? $item['expected_old'] : array();
			$att_changes  = array();

			foreach ( array( 'alt', 'title', 'caption' ) as $field ) {
				if ( ! array_key_exists( $field, $item ) ) {
					continue;
				}
				$requested     = trim( (string) $item[ $field ] );
				$prepared      = Brownie_Adapters::prepare_attachment_value( $att_id, $field, $requested );
				$att_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'attachment',
						'object_id'    => $att_id,
						'field'        => $field,
						'new_value'    => $prepared,
						'requested'    => $requested,
						'has_expected' => array_key_exists( $field, $expected_old ),
						'expected_old' => (string) ( $expected_old[ $field ] ?? '' ),
						'reader'       => static function () use ( $att_id, $field ): string {
							return Brownie_Adapters::read_attachment_field( $att_id, $field );
						},
						'writer'       => static function ( string $val ) use ( $att_id, $field ): void {
							Brownie_Adapters::write_attachment_field( $att_id, $field, $val );
						},
					)
				);
			}

			$results[] = array(
				'id'      => $att_id,
				'changes' => $att_changes,
			);
		}

		return Brownie_Core::ok(
			array(
				'dry_run' => ! empty( $context['dry_run'] ),
				'results' => $results,
			)
		);
	}

	public static function redirect_create( array $args, array $context ): array {
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$source      = Brownie_Adapters::normalize_redirect_source( (string) $args['source'] );
		$destination = (string) $args['destination'];
		if ( '' === $source ) {
			return Brownie_Core::error( 'invalid_input', __( 'The source path is empty after cleaning. Send a path like "old-page/".', 'brownie' ) );
		}
		$type       = (int) ( $args['type'] ?? 301 );
		$comparison = (string) ( $args['comparison'] ?? 'exact' );

		if ( 'exact' === $comparison && Brownie_Adapters::has_exact_active_duplicate( $source ) ) {
			return Brownie_Core::error( 'duplicate_redirect', __( 'An active exact redirect already exists for this source.', 'brownie' ) );
		}

		if ( ! empty( $context['dry_run'] ) ) {
			$change_id = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'redirect',
					'object_id'   => 0,
					'field'       => 'status',
					'old_value'   => 'inactive',
					'new_value'   => 'active',
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'dry_run',
					'message'     => sprintf( 'Dry run create redirect %s -> %s (%d)', $source, $destination, $type ),
				)
			);
			return Brownie_Core::ok(
				array(
					'dry_run'     => true,
					'source'      => $source,
					'destination' => $destination,
					'type'        => $type,
					'comparison'  => $comparison,
					'change_id'   => $change_id,
				)
			);
		}

		$created = Brownie_Adapters::create_redirect( $source, $destination, $type, $comparison );
		if ( is_wp_error( $created ) ) {
			return Brownie_Core::error( $created->get_error_code(), $created->get_error_message() );
		}

		$redirect_id = (int) $created;
		$change_id   = Brownie_Core::insert_log(
			array(
				'job_id'      => $context['job_id'],
				'tool'        => $context['tool'],
				'object_type' => 'redirect',
				'object_id'   => $redirect_id,
				'field'       => 'status',
				'old_value'   => 'inactive',
				'new_value'   => 'active',
				'ai_name'     => $context['ai_name'],
				'user_id'     => $context['user_id'],
				'status'      => 'applied',
				'message'     => sprintf( '%s -> %s (%d)', $source, $destination, $type ),
			)
		);

		if ( '' !== $context['job_id'] ) {
			global $wpdb;
			$jobs_table = brownie_table_jobs();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
		}

		return Brownie_Core::ok(
			array(
				'id'          => $redirect_id,
				'source'      => $source,
				'destination' => $destination,
				'type'        => $type,
				'comparison'  => $comparison,
				'status'      => 'active',
				'change_id'   => $change_id,
			)
		);
	}

	public static function redirect_set_status( array $args, array $context ): array {
		if ( ! Brownie_Adapters::redirects_available() ) {
			return Brownie_Core::error( 'redirects_unavailable', __( 'Rank Math redirections are not available on this site.', 'brownie' ) );
		}

		$id     = (int) $args['id'];
		$status = (string) $args['status'];
		$row    = Brownie_Adapters::get_redirect( $id );
		if ( ! $row ) {
			return Brownie_Core::error( 'not_found', __( 'Redirect not found.', 'brownie' ) );
		}

		$change = Brownie_Core::apply_field_change(
			array(
				'context'      => $context,
				'object_type'  => 'redirect',
				'object_id'    => $id,
				'field'        => 'status',
				'new_value'    => $status,
				'has_expected' => false,
				'expected_old' => '',
				'reader'       => static function () use ( $id ): string {
					$r = Brownie_Adapters::get_redirect( $id );
					return $r ? (string) ( $r['status'] ?? '' ) : '';
				},
				'writer'       => static function ( string $val ) use ( $id ): void {
					Brownie_Adapters::set_redirect_status( $id, $val );
				},
			)
		);

		return Brownie_Core::ok(
			array(
				'id'      => $id,
				'dry_run' => ! empty( $context['dry_run'] ),
				'change'  => $change,
			)
		);
	}

	// v2: D-CONTENT-01 find-replace tool.
	public static function find_replace( array $args, array $context ): array {
		$find           = (string) $args['find'];
		$replace        = (string) ( $args['replace'] ?? '' );
		$case_sensitive = array_key_exists( 'case_sensitive', $args ) ? (bool) $args['case_sensitive'] : true;
		$max_posts      = min( 50, max( 1, (int) ( $args['max_posts'] ?? 20 ) ) );

		$find_len = function_exists( 'mb_strlen' ) ? mb_strlen( $find, 'UTF-8' ) : strlen( $find );
		if ( $find_len < 3 ) {
			return Brownie_Core::error( 'invalid_input', __( 'Search text ("find") must be at least 3 characters.', 'brownie' ) );
		}

		// v2-fix: the replacement goes into page text unfiltered, so HTML needs the unfiltered_html capability.
		if ( preg_match( '/[<>]/', $replace ) && ! current_user_can( 'unfiltered_html' ) ) {
			return Brownie_Core::error( 'forbidden', __( 'The replacement contains < or >. Only users allowed to post unfiltered HTML can insert HTML.', 'brownie' ) );
		}

		$allowed_types = Brownie_Adapters::allowed_post_types();
		$post_types    = ! empty( $args['post_types'] ) && is_array( $args['post_types'] )
			? array_values( array_intersect( $args['post_types'], $allowed_types ) )
			: $allowed_types;
		if ( empty( $post_types ) ) {
			return Brownie_Core::error( 'wrong_post_type', __( 'No allowed post types selected.', 'brownie' ) );
		}

		$q_args = array(
			'post_type'      => $post_types,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $max_posts,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);
		if ( ! empty( $args['post_ids'] ) && is_array( $args['post_ids'] ) ) {
			$q_args['post__in'] = array_map( 'intval', $args['post_ids'] );
		}

		$query                = new WP_Query( $q_args );
		$plans                = array();
		$total_matches        = 0;
		$planned_field_writes = 0;

		foreach ( $query->posts as $p ) {
			$pid = (int) $p->ID;
			if ( ! Brownie_Adapters::is_allowed_post_type( $p->post_type ) || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			$c_count  = 0;
			$new_cont = Brownie_Adapters::replace_in_plain_text( (string) $p->post_content, $find, $replace, $case_sensitive, $c_count );
			$snippets = $c_count > 0 ? Brownie_Adapters::extract_snippets( (string) $p->post_content, $find, $case_sensitive, 3 ) : array();

			$el_count = 0;
			$new_el   = '';
			$old_el   = '';
			if ( Brownie_Adapters::is_elementor_page( $pid ) ) {
				$old_el = (string) get_post_meta( $pid, '_elementor_data', true );
				if ( '' !== $old_el ) {
					$decoded = json_decode( $old_el, true );
					if ( is_array( $decoded ) ) {
						$el_snips = array();
						$walked   = Brownie_Adapters::walk_replace_strings( $decoded, $find, $replace, $case_sensitive, $el_count, $el_snips );
						if ( $el_count > 0 ) {
							$new_el = (string) wp_json_encode( $walked );
							if ( count( $snippets ) < 3 ) {
								$snippets = array_slice( array_merge( $snippets, $el_snips ), 0, 3 );
							}
						}
					}
				}
			}

			if ( $c_count > 0 || $el_count > 0 ) {
				$total_matches += ( $c_count + $el_count );
				if ( $c_count > 0 ) {
					++$planned_field_writes;
				}
				if ( $el_count > 0 ) {
					++$planned_field_writes;
				}
				$plans[] = array(
					'post'            => $p,
					'content_matches' => $c_count,
					'new_content'     => $new_cont,
					'el_matches'      => $el_count,
					'new_el'          => $new_el,
					'snippets'        => $snippets,
					'old_content'     => (string) $p->post_content, // v2-fix: old-value guard.
					'old_el'          => $old_el,
				);
			}
			Brownie_Guard::touch_inflight();
		}

		if ( array_key_exists( 'expected_count', $args ) && (int) $args['expected_count'] !== $total_matches ) {
			$cid = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'post',
					'object_id'   => 0,
					'field'       => 'find_replace',
					'old_value'   => (string) $total_matches,
					'new_value'   => (string) (int) $args['expected_count'],
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => 'skipped_old_mismatch',
					'message'     => sprintf( 'Expected %d match(es), found %d.', (int) $args['expected_count'], $total_matches ),
				)
			);
			return Brownie_Core::ok(
				array(
					'dry_run'        => ! empty( $context['dry_run'] ),
					'skipped'        => true,
					'status'         => 'skipped_old_mismatch',
					'expected_count' => (int) $args['expected_count'],
					'actual_count'   => $total_matches,
					'change_id'      => $cid,
				)
			);
		}

		if ( empty( $context['dry_run'] ) && $planned_field_writes > 1 ) {
			$rate_check = Brownie_Core::check_rate_limit( $planned_field_writes );
			if ( is_wp_error( $rate_check ) ) {
				return Brownie_Core::error( 'rate_limited', $rate_check->get_error_message() );
			}
		}

		$results = array();
		foreach ( $plans as $plan ) {
			$p     = $plan['post'];
			$pid   = (int) $p->ID;
			$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );

			if ( ! empty( $context['dry_run'] ) ) {
				$results[] = array(
					'id'                => $pid,
					'title'             => $title,
					'content_matches'   => $plan['content_matches'],
					'elementor_matches' => $plan['el_matches'],
					'snippets'          => $plan['snippets'],
					'status'            => 'dry_run',
				);
				continue;
			}

			$field_changes = array();
			if ( $plan['content_matches'] > 0 ) {
				$new_c           = $plan['new_content'];
				$field_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $pid,
						'field'        => 'content',
						'new_value'    => $new_c,
						'has_expected' => true, // v2-fix: skip if the page changed since it was read.
						'expected_old' => $plan['old_content'],
						'reader'       => static function () use ( $pid ): string {
							$post = get_post( $pid );
							return $post ? (string) $post->post_content : '';
						},
						'writer'       => static function ( string $val ) use ( $pid ): void {
							Brownie_Adapters::write_post_content( $pid, $val ); // v2-fix: exact write.
						},
					)
				);
			}
			if ( $plan['el_matches'] > 0 ) {
				$new_e           = $plan['new_el'];
				$field_changes[] = Brownie_Core::apply_field_change(
					array(
						'context'      => $context,
						'object_type'  => 'post',
						'object_id'    => $pid,
						'field'        => 'elementor_data',
						'new_value'    => $new_e,
						'has_expected' => true, // v2-fix: skip if the page changed since it was read.
						'expected_old' => $plan['old_el'],
						'reader'       => static function () use ( $pid ): string {
							return (string) get_post_meta( $pid, '_elementor_data', true );
						},
						'writer'       => static function ( string $val ) use ( $pid ): void {
							update_post_meta( $pid, '_elementor_data', wp_slash( $val ) );
							Brownie_Adapters::clear_elementor_post_css( $pid );
							clean_post_cache( $pid );
						},
					)
				);
			}

			$compact = array();
			foreach ( $field_changes as $fc ) {
				$compact[] = array(
					'field'     => $fc['field'],
					'status'    => $fc['status'],
					'change_id' => $fc['change_id'],
				);
			}
			$results[] = array(
				'id'                => $pid,
				'title'             => $title,
				'content_matches'   => $plan['content_matches'],
				'elementor_matches' => $plan['el_matches'],
				'changes'           => $compact,
			);
			Brownie_Guard::touch_inflight();
		}

		return Brownie_Core::ok(
			array(
				'dry_run'       => ! empty( $context['dry_run'] ),
				'total_matches' => $total_matches,
				'posts_matched' => count( $plans ),
				'results'       => $results,
			)
		);
	}

	// v2: D-CONTENT-02 business-info-update tool.
	public static function business_info_update( array $args, array $context ): array {
		$expected_old = isset( $args['expected_old'] ) && is_array( $args['expected_old'] ) ? $args['expected_old'] : array();
		$changes      = array();

		// v2-fix: refuse an invalid email or URL before anything is saved (instead of quietly saving it empty).
		foreach ( Brownie_Adapters::business_fields() as $field ) {
			if ( array_key_exists( $field, $args ) && '' !== trim( (string) $args[ $field ] ) && '' === Brownie_Adapters::sanitize_business_field( $field, (string) $args[ $field ] ) ) {
				return Brownie_Core::error( 'invalid_input', sprintf( __( 'Field "%s" is not a valid value. Nothing was saved.', 'brownie' ), $field ) );
			}
		}

		foreach ( Brownie_Adapters::business_fields() as $field ) {
			if ( ! array_key_exists( $field, $args ) ) {
				continue;
			}
			$requested = trim( (string) $args[ $field ] );
			$clean     = Brownie_Adapters::sanitize_business_field( $field, (string) $args[ $field ] );
			$changes[] = Brownie_Core::apply_field_change(
				array(
					'context'      => $context,
					'object_type'  => 'option',
					'object_id'    => 0,
					'field'        => $field,
					'new_value'    => $clean,
					'requested'    => $requested,
					'has_expected' => array_key_exists( $field, $expected_old ),
					'expected_old' => (string) ( $expected_old[ $field ] ?? '' ),
					'reader'       => static function () use ( $field ): string {
						return Brownie_Adapters::get_business_field( $field );
					},
					'writer'       => static function ( string $val ) use ( $field ): void {
						Brownie_Adapters::set_business_field( $field, $val );
					},
				)
			);
		}

		if ( empty( $changes ) ) {
			return Brownie_Core::error( 'invalid_input', __( 'Provide at least one business info field to update.', 'brownie' ) );
		}

		return Brownie_Core::ok(
			array(
				'dry_run' => ! empty( $context['dry_run'] ),
				'changes' => $changes,
			)
		);
	}

	// v2: D-MAINT-01 cache-clear tool.
	public static function cache_clear( array $args, array $context ): array {
		// v2-fix: a dry run may list targets without confirm; a real clear needs confirm.
		if ( empty( $args['confirm'] ) && empty( $context['dry_run'] ) ) {
			return Brownie_Core::error( 'confirm_required', __( 'Set confirm to true to clear caches.', 'brownie' ) );
		}

		$detected = Brownie_Adapters::detect_caches();
		$req      = isset( $args['targets'] ) && is_array( $args['targets'] ) ? $args['targets'] : array( 'all-detected' );
		$targets  = in_array( 'all-detected', $req, true )
			? $detected
			: array_values( array_intersect( $req, $detected ) );

		if ( ! empty( $context['dry_run'] ) ) {
			return Brownie_Core::ok(
				array(
					'dry_run'  => true,
					'detected' => $detected,
					'targets'  => $targets,
				)
			);
		}

		$cleared = array();
		foreach ( $targets as $target ) {
			$ok        = Brownie_Adapters::clear_cache_target( $target );
			$change_id = Brownie_Core::insert_log(
				array(
					'job_id'      => $context['job_id'],
					'tool'        => $context['tool'],
					'object_type' => 'cache',
					'object_id'   => 0,
					'field'       => $target,
					'old_value'   => '',
					'new_value'   => $ok ? 'cleared' : 'failed',
					'ai_name'     => $context['ai_name'],
					'user_id'     => $context['user_id'],
					'status'      => $ok ? 'applied' : 'failed',
					'message'     => __( 'cannot be undone (nothing to restore)', 'brownie' ),
				)
			);
			if ( $ok && '' !== $context['job_id'] ) {
				global $wpdb;
				$jobs_table = brownie_table_jobs();
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( "UPDATE `{$jobs_table}` SET change_count = change_count + 1 WHERE job_id = %s", $context['job_id'] ) );
			}
			$cleared[] = array(
				'target'    => $target,
				'status'    => $ok ? 'applied' : 'failed',
				'change_id' => $change_id,
			);
		}

		return Brownie_Core::ok(
			array(
				'dry_run'  => false,
				'detected' => $detected,
				'cleared'  => $cleared,
			)
		);
	}

	public static function undo_change( array $args, array $context ): array {
		return Brownie_Core::undo_change( (int) $args['change_id'], $context['ai_name'], (int) $context['user_id'] );
	}

	public static function undo_job( array $args, array $context ): array {
		return Brownie_Core::undo_job( (string) $args['job_id'], $context['ai_name'], (int) $context['user_id'] );
	}
}

/* ===================== SECTION 09: DIRECT DOOR (REST API) ===================== */

// v2.1.0: Site-side pairing, Brownie-only Application Password scope, and usage accounting.
class Brownie_App_Connections {
	private const PAIR_OPTION_PREFIX  = 'brownie_pairing_';
	private const CLAIM_OPTION_PREFIX = 'brownie_pair_claim_';
	private const PAIRING_TTL_SECONDS = 60; // v2.1.3: one named value controls the on-site pairing window.

	// v2.1.3: Trust a forwarded client IP only after an administrator explicitly selects that header.
	public static function request_ip(): string {
		$settings   = brownie_get_settings();
		$header     = $settings['trusted_proxy_header'] ?? 'none';
		$server_key = 'x_forwarded_for' === $header ? 'HTTP_X_FORWARDED_FOR' : ( 'cf_connecting_ip' === $header ? 'HTTP_CF_CONNECTING_IP' : '' );
		if ( '' !== $server_key && isset( $_SERVER[ $server_key ] ) && is_string( $_SERVER[ $server_key ] ) ) {
			foreach ( explode( ',', $_SERVER[ $server_key ] ) as $candidate ) {
				$candidate = trim( $candidate );
				if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return $candidate;
				}
			}
		}
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? trim( $_SERVER['REMOTE_ADDR'] ) : '';
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : 'unknown';
	}

	// v2.1.3: Store metadata only; callers never pass credentials or request bodies to this logger.
	private static function record_access( string $uuid, string $event, string $method, string $route, string $device = '' ): void {
		global $wpdb;
		$wpdb->insert(
			brownie_table_ai_access(),
			array(
				'password_uuid' => $uuid,
				'event'         => sanitize_key( $event ),
				'method'        => substr( sanitize_text_field( $method ), 0, 10 ),
				'route'         => substr( sanitize_text_field( $route ), 0, 120 ),
				'device'        => substr( sanitize_text_field( $device ), 0, 48 ),
				'client_ip'     => self::request_ip(),
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	// v2.1.3: A code remains valid through 59 seconds and is expired at 60 seconds.
	public static function pairing_code_is_expired( int $expires_at, ?int $now = null ): bool {
		return $expires_at <= ( null === $now ? time() : $now );
	}

	public static function pairing_hash( string $code ): string {
		return hash_hmac( 'sha256', $code, wp_salt( 'auth' ) );
	}

	public static function make_pairing_key( int $user_id ): array {
		$code   = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$hash   = self::pairing_hash( $code );
		$now    = time();
		$record = array(
			'created'    => $now,
			'expires'    => $now + self::PAIRING_TTL_SECONDS,
			'created_by' => $user_id,
			'site_url'   => untrailingslashit( site_url( '/' ) ),
		);

		if ( ! add_option( self::PAIR_OPTION_PREFIX . $hash, $record, '', false ) ) {
			throw new RuntimeException( 'Could not create a unique pairing code.' );
		}

		$payload = wp_json_encode(
			array(
				'v'            => 1,
				'site_url'     => $record['site_url'],
				'pairing_code' => $code,
			)
		);
		if ( ! is_string( $payload ) || '' === $payload ) {
			delete_option( self::PAIR_OPTION_PREFIX . $hash );
			throw new RuntimeException( 'Could not encode the pairing key.' );
		}

		$key = 'brownie1:' . rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' );
		return array(
			'key'     => $key,
			'hash'    => $hash,
			'expires' => $record['expires'],
		);
	}

	public static function delete_pairing_options(): void {
		global $wpdb;
		$like  = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( is_array( $names ) ) {
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}
		$like  = $wpdb->esc_like( self::CLAIM_OPTION_PREFIX ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( is_array( $names ) ) {
			foreach ( $names as $name ) {
				delete_option( $name );
			}
		}
	}

	public static function delete_expired_pairings(): void {
		global $wpdb;
		$like = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		if ( ! is_array( $rows ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			$record = maybe_unserialize( $row->option_value );
			if ( ! is_array( $record ) || empty( $record['expires'] ) || (int) $record['expires'] <= time() ) {
				delete_option( $row->option_name );
				$hash = substr( (string) $row->option_name, strlen( self::PAIR_OPTION_PREFIX ) );
				delete_option( self::CLAIM_OPTION_PREFIX . $hash );
			}
		}
	}

	private static function rate_key( string $kind, string $ip ): string {
		return 'brownie_pair_rate_' . $kind . '_' . hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	private static function rate_limited( string $kind, string $ip, int $limit, int $window ): bool {
		$key   = self::rate_key( $kind, $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, $window );
		return false;
	}

	public static function handle_pair( WP_REST_Request $request ): WP_REST_Response {
		if ( ! is_ssl() ) {
			return self::pair_error( 403 );
		}
		$ip = self::request_ip(); // v2.1.3: use the same configured IP source for rate limits and audit history.
		if ( self::rate_limited( 'attempt', $ip, 5, 15 * MINUTE_IN_SECONDS ) ) {
			return self::pair_error( 429 );
		}

		$body = $request->get_json_params();
		$code = is_array( $body ) && isset( $body['pairing_code'] ) && is_string( $body['pairing_code'] ) ? $body['pairing_code'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $code ) ) {
			return self::pair_error( 401 ); // v2.1.3: identical error for missing, malformed, unknown, expired, or used codes.
		}

		$hash        = self::pairing_hash( $code );
		$option      = self::PAIR_OPTION_PREFIX . $hash;
		$claim       = self::CLAIM_OPTION_PREFIX . $hash;
		$pair_record = get_option( $option, false );
		if ( ! is_array( $pair_record ) || empty( $pair_record['expires'] ) || self::pairing_code_is_expired( (int) $pair_record['expires'] ) ) {
			delete_option( $option );
			return self::pair_error( 401 ); // v2.1.3.
		}

		// add_option is a unique database insert, so only one concurrent request can claim this code.
		if ( ! add_option( $claim, time(), '', false ) ) {
			return self::pair_error( 401 ); // v2.1.3.
		}
		// v2.1.3: Recheck after the atomic claim so a code cannot cross its expiry during redemption.
		if ( self::pairing_code_is_expired( (int) $pair_record['expires'] ) ) {
			delete_option( $claim );
			delete_option( $option );
			return self::pair_error( 401 );
		}

		$user = get_user_by( 'login', 'brownie-ai' );
		if ( ! $user || ! in_array( 'editor', (array) $user->roles, true ) || in_array( 'administrator', (array) $user->roles, true ) ) {
			delete_option( $claim );
			return self::pair_error( 409 );
		}
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			delete_option( $claim );
			return self::pair_error( 409 );
		}
		if ( self::rate_limited( 'success', $ip, 5, HOUR_IN_SECONDS ) ) {
			delete_option( $claim );
			return self::pair_error( 429 );
		}

		$device = isset( $body['device'] ) && is_string( $body['device'] ) ? sanitize_text_field( $body['device'] ) : '';
		$device = trim( function_exists( 'mb_substr' ) ? mb_substr( $device, 0, 48 ) : substr( $device, 0, 48 ) );
		if ( '' === $device ) {
			$device = __( 'DSH device', 'brownie' );
		}
		// v2.1.3: Reject values that look like a pairing key or long secret before they enter labels/history.
		if ( preg_match( '/brownie1:|[A-Za-z0-9_-]{32,}/i', $device ) ) {
			$device = __( 'DSH device', 'brownie' );
		}
		$name    = sprintf( 'Brownie for DSH - %s - %s', $device, wp_date( 'Y-m-d' ) );
		$created = WP_Application_Passwords::create_new_application_password(
			(int) $user->ID,
			array(
				'name'   => $name,
				'app_id' => BROWNIE_DSH_APP_ID,
			)
		);
		if ( is_wp_error( $created ) || ! is_array( $created ) || empty( $created[0] ) || empty( $created[1]['uuid'] ) ) {
			delete_option( $claim );
			return self::pair_error( 500 );
		}

		$uuid             = (string) $created[1]['uuid'];
		$devices          = get_option( 'brownie_dsh_devices', array() );
		$devices          = is_array( $devices ) ? $devices : array();
		$devices[ $uuid ] = array(
			'user_id'    => (int) $user->ID,
			'device'     => $device,
			'created'    => time(),
			'pairing_ip' => $ip, // v2.1.3: admin-only audit metadata.
		);
		update_option( 'brownie_dsh_devices', $devices, false );
		self::record_access( $uuid, 'pairing_redeemed', 'POST', '/brownie/v1/pair', $device ); // v2.1.3.
		delete_option( $option );
		delete_option( $claim );
		global $wpdb;
		$wpdb->insert(
			brownie_table_log(),
			array(
				'job_id'      => '',
				'tool'        => 'app-connect',
				'object_type' => 'application',
				'object_id'   => 0,
				'field'       => 'app',
				'old_value'   => '',
				'new_value'   => '', // v2.1.3: no credential or pairing value is copied into the change log.
				'ai_name'     => '',
				'user_id'     => (int) $user->ID,
				'status'      => 'connected',
				'message'     => __( 'Brownie for DSH pairing completed. See Connected AIs for connection details.', 'brownie' ), // v2.1.3.
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'undone_at'   => null,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		$response = new WP_REST_Response(
			array(
				'ok'    => true,
				'data'  => array(
					'site_name' => get_bloginfo( 'name' ),
					'site_url'  => untrailingslashit( site_url( '/' ) ),
					'username'  => $user->user_login,
					'password'  => (string) $created[0],
				),
				'error' => null,
			),
			201
		);
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex' ); // v2.1.3.
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}

	private static function pair_error( int $status = 400 ): WP_REST_Response {
		// v2.1.3: Invalid-code cases deliberately share the same status and body.
		$response = new WP_REST_Response(
			array(
				'ok'    => false,
				'data'  => null,
				'error' => array(
					'code'    => 'pairing_failed',
					'message' => __( 'Brownie could not complete pairing. Check the code and try again.', 'brownie' ),
				),
			),
			$status
		);
		return $response;
	}

	// v2.1.3: Ensure no-store/noindex headers are present even on pre-callback route errors.
	public static function protect_pair_response( $response, WP_REST_Server $server, WP_REST_Request $request ) {
		unset( $server );
		if ( '/brownie/v1/pair' !== (string) $request->get_route() ) {
			return $response;
		}
		if ( is_wp_error( $response ) ) {
			$response = rest_convert_error_to_response( $response );
		} elseif ( ! $response instanceof WP_REST_Response ) {
			$response = rest_ensure_response( $response );
		}
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'X-Robots-Tag', 'noindex' );
		}
		return $response;
	}

	private static function is_brownie_password( array $item ): bool {
		return ( $item['app_id'] ?? '' ) === BROWNIE_DSH_APP_ID || 'Brownie AI' === ( $item['name'] ?? '' );
	}

	public static function on_password_created( int $user_id, array $item, string $plain_password, array $args ): void {
		unset( $plain_password, $args );
		if ( ! self::is_brownie_password( $item ) || empty( $item['uuid'] ) ) {
			return;
		}
		$devices                             = get_option( 'brownie_dsh_devices', array() );
		$devices                             = is_array( $devices ) ? $devices : array();
		$devices[ (string) $item['uuid'] ]   = array(
			'user_id' => $user_id,
			'device'  => __( 'Not recorded', 'brownie' ),
			'created' => time(),
		);
		update_option( 'brownie_dsh_devices', $devices, false );
	}

	public static function on_password_deleted( int $user_id, array $item ): void {
		unset( $user_id );
		if ( ! self::is_brownie_password( $item ) || empty( $item['uuid'] ) ) {
			return;
		}
		global $wpdb;
		$uuid  = (string) $item['uuid'];
		$usage = brownie_table_ai_usage();
		$names = brownie_table_ai_names();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete( $usage, array( 'password_uuid' => $uuid ), array( '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete( $names, array( 'password_uuid' => $uuid ), array( '%s' ) );
		$devices = get_option( 'brownie_dsh_devices', array() );
		if ( is_array( $devices ) && isset( $devices[ $uuid ] ) ) {
			unset( $devices[ $uuid ] );
			update_option( 'brownie_dsh_devices', $devices, false );
		}
	}

	public static function guard_and_track_request( $result, WP_REST_Server $server, WP_REST_Request $request ) {
		unset( $server );
		if ( ! function_exists( 'rest_get_authenticated_app_password' ) ) {
			return $result;
		}
		$uuid = rest_get_authenticated_app_password();
		if ( ! is_string( $uuid ) || '' === $uuid || ! class_exists( 'WP_Application_Passwords' ) ) {
			return $result;
		}
		$user_id = get_current_user_id();
		$item    = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! is_array( $item ) || ! self::is_brownie_password( $item ) ) {
			return $result;
		}

		$route   = (string) $request->get_route();
		$devices = get_option( 'brownie_dsh_devices', array() ); // v2.1.3.
		$device  = is_array( $devices ) && isset( $devices[ $uuid ]['device'] ) ? (string) $devices[ $uuid ]['device'] : '';
		self::record_access( $uuid, 'request', (string) $request->get_method(), $route, $device ); // v2.1.3.
		if ( ! preg_match( '#^/brownie/v1(?:/|$)#', $route ) ) {
			return new WP_Error( 'brownie_app_password_scope', __( 'This Application Password can only access Brownie routes.', 'brownie' ), array( 'status' => 403 ) );
		}
		if ( '/brownie/v1/pair' !== $route ) {
			self::record_usage( $uuid, (string) $request->get_header( 'x_brownie_ai' ) );
		}
		return $result;
	}

	private static function record_usage( string $uuid, string $reported_name ): void {
		global $wpdb;
		$usage = brownie_table_ai_usage();
		$day   = wp_date( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$usage}` (password_uuid, usage_day, calls) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE calls = calls + 1", $uuid, $day ) );

		$name = sanitize_text_field( $reported_name );
		$name = trim( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 ) );
		if ( '' === $name ) {
			return;
		}
		$names = brownie_table_ai_names();
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$names}` (password_uuid, ai_name, first_seen, last_seen) VALUES (%s, %s, %s, %s) ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)", $uuid, $name, $now, $now ) );
	}

	public static function get_connected_passwords(): array {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return array();
		}
		$connections = array();
		$users       = get_users( array( 'fields' => 'ID', 'number' => -1 ) );
		foreach ( $users as $user_id ) {
			$user = get_userdata( (int) $user_id );
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
				if ( ! self::is_brownie_password( $item ) ) {
					continue;
				}
				$connections[] = array( 'user' => $user, 'item' => $item );
			}
		}
		return $connections;
	}

	public static function get_active_pairings(): array {
		global $wpdb;
		$like   = $wpdb->esc_like( self::PAIR_OPTION_PREFIX ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$active = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$record = maybe_unserialize( $row->option_value );
				if ( is_array( $record ) && ! empty( $record['expires'] ) && (int) $record['expires'] > time() ) {
					$active[] = array(
						'hash'   => substr( (string) $row->option_name, strlen( self::PAIR_OPTION_PREFIX ) ),
						'record' => $record,
					);
				}
			}
		}
		return $active;
	}

	public static function cancel_pairing( string $hash ): bool {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
			return false;
		}
		$removed = delete_option( self::PAIR_OPTION_PREFIX . $hash );
		delete_option( self::CLAIM_OPTION_PREFIX . $hash );
		return $removed;
	}

	public static function revoke_connected_password( int $user_id, string $uuid ) {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'WP_Application_Passwords' ) || ! preg_match( '/^[a-f0-9-]{36}$/i', $uuid ) ) {
			return new WP_Error( 'brownie_revoke_denied', __( 'This Brownie connection could not be revoked.', 'brownie' ) );
		}

		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! is_array( $item ) || ! self::is_brownie_password( $item ) ) {
			return new WP_Error( 'brownie_connection_not_found', __( 'This Brownie connection could not be found.', 'brownie' ) );
		}

		return WP_Application_Passwords::delete_application_password( $user_id, $uuid );
	}

	public static function usage_for( string $uuid ): array {
		global $wpdb;
		$table       = brownie_table_ai_usage();
		$today       = wp_date( 'Y-m-d' );
		$tz          = wp_timezone();
		$start       = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-6 days' )->format( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$today_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT calls FROM `{$table}` WHERE password_uuid = %s AND usage_day = %s", $uuid, $today ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$week_count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(calls), 0) FROM `{$table}` WHERE password_uuid = %s AND usage_day >= %s AND usage_day <= %s", $uuid, $start, $today ) );
		$names_table = brownie_table_ai_names();
		$cutoff      = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$reported    = $wpdb->get_col( $wpdb->prepare( "SELECT ai_name FROM `{$names_table}` WHERE password_uuid = %s AND last_seen >= %s ORDER BY last_seen DESC LIMIT 10", $uuid, $cutoff ) );
		return array( 'today' => $today_count, 'week' => $week_count, 'reported_names' => is_array( $reported ) ? $reported : array() );
	}

	// v2.1.3: Prefer Brownie's configured proxy-aware record; core last_ip is a migration fallback.
	private static function last_ip_for( string $uuid, string $fallback = '' ): string {
		global $wpdb;
		$table = brownie_table_ai_access();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ip = $wpdb->get_var( $wpdb->prepare( "SELECT client_ip FROM `{$table}` WHERE password_uuid = %s AND client_ip != '' ORDER BY id DESC LIMIT 1", $uuid ) );
		return is_string( $ip ) && '' !== $ip ? $ip : $fallback;
	}

	// v2.1.3: The dashboard displays a bounded list of metadata-only access events.
	private static function recent_access_history( int $limit = 100 ): array {
		global $wpdb;
		$table = brownie_table_ai_access();
		$limit = max( 1, min( 250, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT password_uuid, event, method, route, device, client_ip, created_at FROM `{$table}` ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	* v2.3.0: The four small numbers of the Connected AIs panel (also shown on Home for admins).
	*/
	public static function render_overview_cards(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$connections = self::get_connected_passwords();
		$pairings    = self::get_active_pairings();
		$usage_table = brownie_table_ai_usage();
		$today       = wp_date( 'Y-m-d' );
		$tz          = wp_timezone();
		$start       = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-6 days' )->format( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(calls), 0) FROM `{$usage_table}` WHERE usage_day = %s", $today ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_week  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(calls), 0) FROM `{$usage_table}` WHERE usage_day >= %s AND usage_day <= %s", $start, $today ) );
		?>
		<div class="brownie-cards">
			<div class="brownie-card"><h3><?php esc_html_e( 'Connections', 'brownie' ); ?></h3><strong><?php echo esc_html( (string) count( $connections ) ); ?></strong></div>
			<div class="brownie-card"><h3><?php esc_html_e( 'Calls today', 'brownie' ); ?></h3><strong><?php echo esc_html( (string) $total_today ); ?></strong></div>
			<div class="brownie-card"><h3><?php esc_html_e( 'Calls in the last 7 days', 'brownie' ); ?></h3><strong><?php echo esc_html( (string) $total_week ); ?></strong></div>
			<div class="brownie-card"><h3><?php esc_html_e( 'Unused pairing codes', 'brownie' ); ?></h3><strong><?php echo esc_html( (string) count( $pairings ) ); ?></strong></div>
		</div>
		<?php
	}

	public static function render_connected_ais_panel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$connections = self::get_connected_passwords();
		$pairings    = self::get_active_pairings();
		?>
		<div class="brownie-box" id="brownie-connected-ais">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Connected AIs', 'brownie' ); ?></h3>
			<!-- v2.1.3: Explain the default proxy-IP limitation directly beside the dashboard IP fields. -->
			<?php if ( 'none' === ( brownie_get_settings()['trusted_proxy_header'] ?? 'none' ) ) : ?>
				<p class="description"><?php esc_html_e( 'If your site is behind a proxy, this may be the proxy\'s IP.', 'brownie' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-settings&tab=advanced' ) ); ?>"><?php esc_html_e( 'Settings → Advanced', 'brownie' ); ?></a></p>
			<?php endif; ?>
			<?php self::render_overview_cards(); ?>
			<?php if ( empty( $connections ) ) : ?>
				<p><?php esc_html_e( 'No Brownie-created Application Passwords are connected yet.', 'brownie' ); ?></p>
			<?php else : ?>
				<div style="overflow-x:auto;"><table class="widefat striped"><thead><tr>
					<th><?php esc_html_e( 'Name', 'brownie' ); ?></th><th><?php esc_html_e( 'Device', 'brownie' ); ?></th><th><?php esc_html_e( 'Created', 'brownie' ); ?></th><th><?php esc_html_e( 'Last used', 'brownie' ); ?></th><th><?php esc_html_e( 'IP as seen by the site', 'brownie' ); ?></th><th><?php esc_html_e( 'Calls today', 'brownie' ); ?></th><th><?php esc_html_e( 'Calls in 7 days', 'brownie' ); ?></th><th><?php esc_html_e( 'AI names reported by the AI', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th>
				</tr></thead><tbody>
				<?php foreach ( $connections as $connection ) :
					$item      = $connection['item'];
					$uuid      = (string) $item['uuid'];
					$devices   = get_option( 'brownie_dsh_devices', array() );
					$device    = is_array( $devices ) && isset( $devices[ $uuid ]['device'] ) ? (string) $devices[ $uuid ]['device'] : __( 'Not recorded', 'brownie' );
					$counts    = self::usage_for( $uuid );
					$created   = ! empty( $item['created'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $item['created'] ) : '-';
					$last_used = ! empty( $item['last_used'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $item['last_used'] ) : '-';
					?>
					<tr>
						<td><?php echo esc_html( (string) $item['name'] ); ?><br /><small><?php echo esc_html( (string) $connection['user']->user_login ); ?></small></td>
						<td><?php echo esc_html( $device ); ?></td><td><?php echo esc_html( $created ); ?></td><td><?php echo esc_html( $last_used ); ?></td><td><?php echo esc_html( self::last_ip_for( $uuid, (string) ( $item['last_ip'] ?? '' ) ) ?: '-' ); ?></td><td><?php echo esc_html( (string) $counts['today'] ); ?></td><td><?php echo esc_html( (string) $counts['week'] ); ?></td><td><?php echo esc_html( implode( ', ', $counts['reported_names'] ) ?: '-' ); ?></td>
						<td><form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Revoke this Brownie connection? The AI will lose access immediately.', 'brownie' ) ) ); ?>);">
							<?php wp_nonce_field( 'brownie_revoke_connection_' . (int) $connection['user']->ID . '_' . $uuid ); ?>
							<input type="hidden" name="brownie_connect_action" value="revoke_connection" />
							<input type="hidden" name="connection_user_id" value="<?php echo esc_attr( (string) $connection['user']->ID ); ?>" />
							<input type="hidden" name="connection_uuid" value="<?php echo esc_attr( $uuid ); ?>" />
							<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
						</form></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
			<?php if ( ! empty( $pairings ) ) : ?>
				<h4><?php esc_html_e( 'Unused pairing codes', 'brownie' ); ?></h4>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Created', 'brownie' ); ?></th><th><?php esc_html_e( 'Expires', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead><tbody>
				<?php foreach ( $pairings as $pairing ) : $record = $pairing['record']; ?>
					<tr><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $record['created'] ) ); ?></td><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $record['expires'] ) ); ?></td><td><form method="post" style="display:inline;"><?php wp_nonce_field( 'brownie_pair_cancel_' . $pairing['hash'] ); ?><input type="hidden" name="brownie_connect_action" value="cancel_pairing" /><input type="hidden" name="pairing_hash" value="<?php echo esc_attr( $pairing['hash'] ); ?>" /><button type="submit" class="button button-small"><?php esc_html_e( 'Cancel', 'brownie' ); ?></button></form></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
			<h4><?php esc_html_e( 'Recent access history', 'brownie' ); ?></h4>
			<?php $history = self::recent_access_history(); ?>
			<?php if ( empty( $history ) ) : ?>
				<p><?php esc_html_e( 'No access history has been recorded yet.', 'brownie' ); ?></p>
			<?php else : ?>
				<!-- v2.1.3: Pairing redemption and authenticated requests share the same selected-IP function. -->
				<div style="overflow-x:auto;"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Time', 'brownie' ); ?></th><th><?php esc_html_e( 'Event', 'brownie' ); ?></th><th><?php esc_html_e( 'Device', 'brownie' ); ?></th><th><?php esc_html_e( 'IP as seen by the site', 'brownie' ); ?></th><th><?php esc_html_e( 'Request', 'brownie' ); ?></th></tr></thead><tbody>
				<?php foreach ( $history as $event ) : ?>
					<tr><td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (string) $event['created_at'] ) ); ?></td><td><?php echo esc_html( (string) $event['event'] ); ?></td><td><?php echo esc_html( (string) $event['device'] ?: '-' ); ?></td><td><?php echo esc_html( (string) $event['client_ip'] ?: '-' ); ?></td><td><?php echo esc_html( trim( (string) $event['method'] . ' ' . (string) $event['route'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Call counts start with Brownie 2.1.0. AI and device names are supplied by the connecting software and are not verified identities. Recent AI names are kept for up to 90 days.', 'brownie' ); ?></p>
		</div>
		<?php
	}
}

class Brownie_REST {

	public static function register_routes(): void {
		register_rest_route(
			'brownie/v1',
			'/pair',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'Brownie_App_Connections', 'handle_pair' ),
				'permission_callback' => '__return_true',
				// v2.1.3: Validate within the callback so missing and invalid codes share one response.
			)
		);

		register_rest_route(
			'brownie/v1',
			'/ping',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_ping' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);

		register_rest_route(
			'brownie/v1',
			'/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_tools' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);

		register_rest_route(
			'brownie/v1',
			'/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_run' ),
				'permission_callback' => array( __CLASS__, 'permission_check' ),
			)
		);
	}

	public static function permission_check(): bool {
		return is_user_logged_in();
	}

	public static function handle_ping( WP_REST_Request $request ): WP_REST_Response {
		$ai_name = (string) $request->get_header( 'x_brownie_ai' );
		$res     = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => $ai_name ) );
		return self::make_response( $res );
	}

	public static function handle_tools(): WP_REST_Response {
		$tools = Brownie_Registry::get_available_tools();
		$list  = array();

		foreach ( $tools as $tool ) {
			if ( ! current_user_can( $tool['capability'] ) ) {
				continue;
			}
			$list[] = array(
				'id'           => $tool['id'],
				'section'      => $tool['section'],
				'kind'         => $tool['kind'],
				'description'  => $tool['description'],
				'input_schema' => $tool['input_schema'],
			);
		}

		return self::make_response( Brownie_Core::ok( array( 'tools' => $list ) ) );
	}

	public static function handle_run( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		if ( ! is_array( $body ) ) {
			return self::make_response( Brownie_Core::error( 'invalid_input', __( 'Request body must be JSON.', 'brownie' ) ) );
		}

		$tool_id = isset( $body['tool'] ) && is_string( $body['tool'] ) ? trim( $body['tool'] ) : '';
		if ( '' === $tool_id ) {
			return self::make_response( Brownie_Core::error( 'invalid_input', __( 'Missing "tool" parameter.', 'brownie' ) ) );
		}

		$args    = isset( $body['args'] ) && is_array( $body['args'] ) ? $body['args'] : array();
		$context = array(
			'ai_name' => (string) $request->get_header( 'x_brownie_ai' ),
			'job_id'  => isset( $body['job_id'] ) && is_string( $body['job_id'] ) ? $body['job_id'] : '',
			'dry_run' => ! empty( $body['dry_run'] ),
		);

		$res = Brownie_Core::run_tool( $tool_id, $args, $context );
		return self::make_response( $res );
	}

	// v2: Public HTTP status helper shared with MCP door (B1).
	public static function status_for_error( string $code ): int {
		switch ( $code ) {
			case 'tool_unavailable':
			case 'forbidden':
				return 403;
			case 'invalid_job':
			case 'changed_since':
			case 'duplicate_redirect':
			case 'redirect_loop':
			case 'not_undoable':
				return 409;
			case 'rate_limited':
				return 429;
			case 'not_found':
				return 404;
			case 'tool_failed':
			case 'undo_failed':
				return 500;
			default:
				return 422;
		}
	}

	private static function make_response( array $result ): WP_REST_Response {
		$status = 200;
		if ( empty( $result['ok'] ) ) {
			$code   = $result['error']['code'] ?? 'invalid_input';
			$status = self::status_for_error( $code );
		}

		$response = new WP_REST_Response( $result, $status );
		$response->header( 'X-Brownie-Version', BROWNIE_VERSION );
		return $response;
	}
}

/* ===================== SECTION 10: MCP DOOR (WORDPRESS ABILITIES API) ===================== */

class Brownie_MCP {

	public static function init(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'brownie',
			array(
				'label'       => __( 'Brownie', 'brownie' ),
				// v2: Updated tagline (A1).
				'description' => __( "Your AI's little magic helper inside WordPress.", 'brownie' ),
			)
		);
	}

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$available = Brownie_Registry::get_available_tools();

		foreach ( $available as $tool_id => $tool ) {
			$schema = $tool['input_schema'];
			$props  = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();

			if ( 'write' === $tool['kind'] ) {
				if ( ! isset( $props['ai_name'] ) ) {
					$props['ai_name'] = array(
						'type'        => 'string',
						'description' => __( 'Optional name of the AI assistant.', 'brownie' ),
					);
				}
				if ( empty( $tool['manage_job'] ) ) {
					if ( ! isset( $props['job_id'] ) ) {
						$props['job_id'] = array(
							'type'        => 'string',
							'description' => __( 'Optional open Brownie job ID.', 'brownie' ),
						);
					}
					if ( ! isset( $props['dry_run'] ) ) {
						$props['dry_run'] = array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Preview changes without saving.', 'brownie' ),
						);
					}
				}
				$schema['properties'] = $props;
			}

			$capability = $tool['capability'];

			wp_register_ability(
				'brownie/' . $tool_id,
				array(
					'label'               => $tool['label'],
					'description'         => $tool['description'],
					'category'            => 'brownie',
					'input_schema'        => $schema,
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => static function () use ( $capability ): bool {
						return current_user_can( $capability );
					},
					'execute_callback'    => static function ( $input = array() ) use ( $tool_id ) {
						$input   = is_array( $input ) ? $input : array();
						$context = array(
							'ai_name' => isset( $input['ai_name'] ) && is_string( $input['ai_name'] ) ? $input['ai_name'] : 'Unknown AI',
							'job_id'  => isset( $input['job_id'] ) && is_string( $input['job_id'] ) ? $input['job_id'] : '',
							'dry_run' => ! empty( $input['dry_run'] ),
						);
						$result = Brownie_Core::run_tool( $tool_id, $input, $context );
						// v2: B1 Return real WP_Error when run_tool() refuses or fails.
						if ( empty( $result['ok'] ) ) {
							$code    = (string) ( $result['error']['code'] ?? 'tool_failed' );
							$message = (string) ( $result['error']['message'] ?? __( 'Tool execution failed.', 'brownie' ) );
							return new WP_Error(
								$code,
								$message,
								array(
									'status'  => Brownie_REST::status_for_error( $code ),
									'brownie' => $result,
								)
							);
						}
						return $result;
					},
					'meta'                => array(
						'annotations' => array(
							'readonly'    => ( 'read' === $tool['kind'] ),
							'destructive' => ! empty( $tool['destructive'] ),
							'idempotent'  => ! empty( $tool['idempotent'] ),
						),
						'mcp'         => array(
							'public' => true,
						),
						'show_in_rest' => true,
					),
				)
			);
		}
	}
}


/* ===================== SECTION 11A: ADMIN — MENU, SHARED HELPERS, DASHBOARD, RUN A TOOL, CHANGE LOG ===================== */

// v2: Site-local time helper with UTC tooltip (A3).
function brownie_time( string $utc ): string {
	$utc = trim( $utc );
	if ( '' === $utc || '0000-00-00 00:00:00' === $utc ) {
		return '-';
	}
	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$local  = get_date_from_gmt( $utc, $format );
	return '<span title="' . esc_attr( 'UTC ' . $utc ) . '">' . esc_html( $local ) . '</span>';
}

class Brownie_Admin {

	private static ?array $undo_notice  = null;
	private static ?array $selftest     = null;
	private static ?string $form_notice = null;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		// v2.3.0: Old page slugs are redirected before WordPress checks access to the (now unregistered) page.
		// admin_init is too late (the access check in wp-admin/includes/menu.php runs before it), so use admin_menu at priority 0.
		add_action( 'admin_menu', array( __CLASS__, 'redirect_legacy_pages' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		// v2: CSV export handler (D-REPORT-01).
		add_action( 'admin_post_brownie_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	// v2: Top-level menu + submenus with parity capabilities.
	public static function add_menu(): void {
		add_menu_page(
			__( 'Brownie', 'brownie' ),
			__( 'Brownie', 'brownie' ),
			'edit_others_posts',
			'brownie',
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-buddicons-replies',
			65
		);

		// v2.3.0: Six menu items (spec 2.3 section 1). Tabs live inside SEO & Health, Activity log and Connections.
		$submenus = array(
			array( 'brownie', __( 'Home', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_dashboard_page' ) ),
			array( 'brownie-seo', __( 'SEO & Health', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_seo_health_page' ) ),
			array( 'brownie-tools', __( 'Tools', 'brownie' ), 'edit_others_posts', array( 'Brownie_Admin_Screens_D', 'render_tools_page' ) ),
			array( 'brownie-log', __( 'Activity log', 'brownie' ), 'edit_others_posts', array( __CLASS__, 'render_log_page' ) ),
			array( 'brownie-connect', __( 'Connections', 'brownie' ), 'manage_options', array( 'Brownie_Admin_Screens_C', 'render_connections_page' ) ),
			array( 'brownie-settings', __( 'Settings', 'brownie' ), 'manage_options', array( 'Brownie_Admin_Screens_D', 'render_settings_page' ) ),
		);

		foreach ( $submenus as $sm ) {
			add_submenu_page( 'brownie', $sm[1], $sm[1], $sm[2], $sm[0], $sm[3] );
		}
	}

	// v2: Context helper for all manual screen actions (parity rule).
	public static function manual_context( bool $dry_run = false, string $job_id = '' ): array {
		$user  = wp_get_current_user();
		$login = ( $user && $user->exists() ) ? $user->user_login : 'user';
		return array(
			'ai_name' => 'Manual: ' . $login,
			'dry_run' => $dry_run,
			'job_id'  => $job_id,
		);
	}

	// v2: Shared admin header + CSS (A1 tagline).
	public static function render_header( string $title = '' ): void {
		?>
		<style>
			.brownie-tagline { margin: -6px 0 14px 0; color: #646970; font-size: 13px; }
			.brownie-badge { display:inline-block; padding:3px 8px; border-radius:4px; font-weight:600; font-size:12px; }
			.brownie-badge-ok { background:#d1fae5; color:#065f46; }
			.brownie-badge-paused { background:#fef3c7; color:#92400e; }
			.brownie-badge-off { background:#fee2e2; color:#991b1b; }
			.brownie-badge-warn { background:#ffedd5; color:#9a3412; }
			.brownie-badge-read { background:#e0f2fe; color:#075985; }
			.brownie-badge-write { background:#ede9fe; color:#5b21b6; }
			.brownie-cards { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin:16px 0; }
			.brownie-card { background:#fff; border:1px solid #dcdcde; padding:14px; border-radius:4px; }
			.brownie-card h3 { margin:0 0 8px 0; font-size:14px; }
			.brownie-box { background:#fff; border:1px solid #dcdcde; padding:14px; border-radius:4px; margin:14px 0; }
			.brownie-dot-red { display:inline-block; width:8px; height:8px; border-radius:50%; background:#dc2626; margin-left:6px; vertical-align:middle; }
			.brownie-pre { background:#f6f7f7; border:1px solid #dcdcde; padding:10px; overflow:auto; max-height:360px; font-size:12px; }
			.brownie-cnt-ok { color:#065f46; font-size:11px; }
			.brownie-cnt-warn { color:#c2410c; font-weight:600; font-size:11px; }
			.brownie-cnt-bad { color:#b91c1c; font-weight:700; font-size:11px; }
			@media print {
				#adminmenumain, #wpadminbar, #wpfooter, .brownie-no-print, .notice, .nav-tab-wrapper { display:none !important; }
				#wpcontent { margin-left:0 !important; }
			}
		</style>
		<h1><?php esc_html_e( 'Brownie', 'brownie' ); ?></h1>
		<p class="brownie-tagline"><?php esc_html_e( "Your AI's little magic helper inside WordPress.", 'brownie' ); ?><?php echo '' !== $title ? ' — <strong>' . esc_html( $title ) . '</strong>' : ''; ?></p>
		<?php
		if ( null !== self::$form_notice ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( self::$form_notice ) . '</p></div>';
		}
		if ( null !== self::$undo_notice ) {
			if ( ! empty( self::$undo_notice['ok'] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Undo completed successfully.', 'brownie' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( self::$undo_notice['error']['message'] ?? __( 'Undo failed.', 'brownie' ) ) . '</p></div>';
			}
		}
	}

	public static function set_notice( string $msg ): void {
		self::$form_notice = $msg;
	}

	/**
	 * v2.3.0: Read the requested tab and fall back to the default for a missing or unknown value.
	 *
	 * @param string[] $allowed Allowed tab keys.
	 */
	public static function current_tab( array $allowed, string $default ): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return in_array( $tab, $allowed, true ) ? $tab : $default;
	}

	/**
	 * v2.3.0: Shared WordPress tab bar. Each link keeps only page + tab (other filters belong to a tab).
	 *
	 * @param array<string,string> $tabs Tab key => label.
	 */
	public static function render_tabs( string $page_slug, array $tabs, string $current ): void {
		echo '<h2 class="nav-tab-wrapper brownie-no-print" style="margin-bottom:14px;">';
		foreach ( $tabs as $key => $label ) {
			$url   = add_query_arg(
				array(
					'page' => $page_slug,
					'tab'  => $key,
				),
				admin_url( 'admin.php' )
			);
			$class = 'nav-tab' . ( (string) $key === $current ? ' nav-tab-active' : '' );
			echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
	}

	/**
	 * v2.3.0: Shared page wrapper for tabbed pages. The tab body is captured first because tab bodies
	 * process their own forms and may set a notice that render_header() must still print.
	 *
	 * @param array<string,string> $tabs Tab key => label.
	 * @param array<string,callable> $callbacks Tab key => body renderer.
	 */
	public static function render_tabbed_page( string $title, string $page_slug, array $tabs, string $default, array $callbacks ): void {
		$current = self::current_tab( array_keys( $tabs ), $default );
		ob_start();
		call_user_func( $callbacks[ $current ] );
		$body = (string) ob_get_clean();
		echo '<div class="wrap brownie-wrap">';
		self::render_header( $title );
		self::render_tabs( $page_slug, $tabs, $current );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped by the tab body.
		echo '</div>';
	}

	public static function render_seo_health_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		self::render_tabbed_page(
			__( 'SEO & Health', 'brownie' ),
			'brownie-seo',
			array(
				'seo'       => __( 'SEO', 'brownie' ),
				'images'    => __( 'Images', 'brownie' ),
				'redirects' => __( 'Redirects & 404s', 'brownie' ),
				'health'    => __( 'Health checks', 'brownie' ),
				'business'  => __( 'Business info', 'brownie' ),
			),
			'seo',
			array(
				'seo'       => array( 'Brownie_Admin_Screens_B', 'render_seo_page' ),
				'images'    => array( 'Brownie_Admin_Screens_B', 'render_images_page' ),
				'redirects' => array( 'Brownie_Admin_Screens_B', 'render_redirects_page' ),
				'health'    => array( 'Brownie_Admin_Screens_C', 'render_health_page' ),
				'business'  => array( 'Brownie_Admin_Screens_C', 'render_business_page' ),
			)
		);
	}

	/**
	 * v2.3.0: Map an old page slug (and the legacy ?page=brownie&tab=x links) to its new URL.
	 * Every other query argument is kept. Returns '' when the request needs no redirect.
	 *
	 * @param array<string,mixed> $query Unslashed query arguments (usually $_GET).
	 */
	public static function legacy_redirect_url( array $query ): string {
		$page = isset( $query['page'] ) && is_string( $query['page'] ) ? sanitize_key( $query['page'] ) : '';
		$tab  = isset( $query['tab'] ) && is_string( $query['tab'] ) ? sanitize_key( $query['tab'] ) : '';
		$map  = array(
			'brownie-run'       => array( 'brownie-tools', '' ),
			'brownie-images'    => array( 'brownie-seo', 'images' ),
			'brownie-redirects' => array( 'brownie-seo', 'redirects' ),
			'brownie-health'    => array( 'brownie-seo', 'health' ),
			'brownie-reports'   => array( 'brownie-log', 'reports' ),
			'brownie-business'  => array( 'brownie-seo', 'business' ),
		);
		$args = $query;
		if ( isset( $map[ $page ] ) ) {
			$args['page'] = $map[ $page ][0];
			if ( '' !== $map[ $page ][1] ) {
				$args['tab'] = $map[ $page ][1];
			} else {
				unset( $args['tab'] );
			}
			if ( 'brownie-run' === $page && isset( $args['tool'] ) && ! isset( $args['try'] ) ) {
				$args['try'] = $args['tool']; // Kept next to "tool" until the Tools page switches to "try".
			}
		} elseif ( 'brownie' === $page && in_array( $tab, array( 'tools', 'log', 'settings' ), true ) ) {
			// Legacy v1 links: ?page=brownie&tab=tools|log|settings.
			$legacy = array(
				'tools'    => array( 'brownie-tools', '' ),
				'log'      => array( 'brownie-log', 'changes' ),
				'settings' => array( 'brownie-settings', '' ),
			);
			$args['page'] = $legacy[ $tab ][0];
			if ( '' !== $legacy[ $tab ][1] ) {
				$args['tab'] = $legacy[ $tab ][1];
			} else {
				unset( $args['tab'] );
			}
		} else {
			return '';
		}
		return add_query_arg( urlencode_deep( $args ), admin_url( 'admin.php' ) );
	}

	public static function redirect_legacy_pages(): void {
		if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return;
		}
		$url = self::legacy_redirect_url( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $url ) {
			return;
		}
		wp_safe_redirect( $url );
		exit;
	}

	// v2: Shared readable result table + collapsible Raw JSON view.
	/**
	* @param string $after_html Already-escaped HTML printed inside the box before "Raw JSON" (v2.3.0: the "Apply now" form of a preview).
	*/
	public static function render_result_box( array $res, string $heading = '', string $after_html = '' ): void {
		echo '<div class="brownie-box">';
		if ( '' !== $heading ) {
			echo '<h3 style="margin-top:0;">' . esc_html( $heading ) . '</h3>';
		}
		if ( empty( $res['ok'] ) ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html( $res['error']['code'] ?? 'error' ) . ':</strong> ' . esc_html( $res['error']['message'] ?? '' ) . '</p></div>';
		} else {
			$data = $res['data'];
			if ( isset( $data['changes'] ) && is_array( $data['changes'] ) ) {
				self::render_changes_table( $data['changes'] );
			} elseif ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
				$flat = array();
				foreach ( $data['results'] as $r ) {
					if ( ! empty( $r['changes'] ) && is_array( $r['changes'] ) ) {
						foreach ( $r['changes'] as $c ) {
							$c['target_id'] = $r['id'] ?? '';
							$flat[]         = $c;
						}
					} else {
						$flat[] = $r;
					}
				}
				if ( ! empty( $flat ) && isset( $flat[0]['field'] ) ) {
					self::render_changes_table( $flat );
				} else {
					self::render_kv_or_items( $data );
				}
			} elseif ( isset( $data['change'] ) && is_array( $data['change'] ) ) {
				self::render_changes_table( array( $data['change'] ) );
			} else {
				self::render_kv_or_items( $data );
			}
			if ( isset( $data['watchdog'] ) && is_array( $data['watchdog'] ) ) {
				self::render_watchdog_box( $data['watchdog'] );
			}
		}
		if ( '' !== $after_html ) {
			echo $after_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by apply_now_form().
		}
		echo '<details style="margin-top:10px;"><summary style="cursor:pointer;">' . esc_html__( 'Raw JSON', 'brownie' ) . '</summary>';
		echo '<pre class="brownie-pre">' . esc_html( (string) wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
		echo '</details></div>';
	}

	/**
	* v2.3.0: Hidden inputs for nested data (name[a][b]=value), all escaped.
	*
	* @param array<mixed> $data Nested array of scalars.
	*/
	public static function hidden_inputs( array $data, string $prefix = '' ): string {
		$out = '';
		foreach ( $data as $k => $v ) {
			$name = '' === $prefix ? (string) $k : $prefix . '[' . $k . ']';
			if ( is_array( $v ) ) {
				$out .= self::hidden_inputs( $v, $name );
			} else {
				$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_bool( $v ) ? ( $v ? '1' : '0' ) : (string) $v ) . '" />';
			}
		}
		return $out;
	}

	/**
	* v2.3.0: Preview-first. The "Apply now" form shown inside a preview result box. It carries the exact previewed
	* values (hidden fields) with a fresh nonce; the handler re-validates everything server side as before.
	* Returns escaped HTML.
	*
	* @param array<mixed> $hidden Nested hidden fields.
	*/
	public static function apply_now_form( string $nonce_action, string $button_name, array $hidden, string $intro, string $confirm = '' ): string {
		$html  = '<div class="brownie-apply-now" style="margin-top:12px; padding-top:10px; border-top:1px solid #dcdcde;">';
		$html .= '<p style="margin-top:0;">' . esc_html( $intro ) . '</p>';
		$html .= '<form method="post">';
		$html .= wp_nonce_field( $nonce_action, '_wpnonce', false, false );
		$html .= self::hidden_inputs( $hidden );
		$onclick = '' !== $confirm ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '';
		$html   .= '<button type="submit" name="' . esc_attr( $button_name ) . '" value="apply" class="button button-primary"' . $onclick . '>' . esc_html__( 'Apply now', 'brownie' ) . '</button>';
		$html   .= '</form></div>';
		return $html;
	}

	public static function render_changes_table( array $changes ): void {
		if ( empty( $changes ) ) {
			echo '<p>' . esc_html__( 'No field changes.', 'brownie' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr>';
		if ( isset( $changes[0]['target_id'] ) ) {
			echo '<th>' . esc_html__( 'Target', 'brownie' ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Field', 'brownie' ) . '</th><th>' . esc_html__( 'Old', 'brownie' ) . '</th><th>' . esc_html__( 'New', 'brownie' ) . '</th><th>' . esc_html__( 'Status', 'brownie' ) . '</th></tr></thead><tbody>';
		foreach ( $changes as $c ) {
			echo '<tr>';
			if ( isset( $changes[0]['target_id'] ) ) {
				echo '<td>#' . esc_html( (string) ( $c['target_id'] ?? '' ) ) . '</td>';
			}
			echo '<td><code>' . esc_html( (string) ( $c['field'] ?? '' ) ) . '</code></td>';
			echo '<td>' . esc_html( self::short( (string) ( $c['old'] ?? '' ), 120 ) ) . '</td>';
			echo '<td>' . esc_html( self::short( (string) ( $c['new'] ?? '' ), 120 ) ) . '</td>';
			echo '<td><strong>' . esc_html( (string) ( $c['status'] ?? '' ) ) . '</strong></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_kv_or_items( $data ): void {
		if ( ! is_array( $data ) ) {
			echo '<p>' . esc_html( (string) $data ) . '</p>';
			return;
		}
		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			echo '<p><strong>' . esc_html__( 'Items:', 'brownie' ) . '</strong> ' . esc_html( (string) count( $data['items'] ) );
			if ( isset( $data['total'] ) ) {
				echo ' / ' . esc_html( (string) $data['total'] );
			}
			echo '</p>';
			if ( ! empty( $data['items'] ) && is_array( $data['items'][0] ) ) {
				$cols = array_keys( $data['items'][0] );
				echo '<table class="widefat striped"><thead><tr>';
				foreach ( $cols as $col ) {
					echo '<th>' . esc_html( (string) $col ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $data['items'] as $row ) {
					echo '<tr>';
					foreach ( $cols as $col ) {
						$v = $row[ $col ] ?? '';
						if ( is_array( $v ) || is_object( $v ) ) {
							$v = wp_json_encode( $v );
						}
						echo '<td>' . esc_html( self::short( (string) $v, 140 ) ) . '</td>';
					}
					echo '</tr>';
				}
				echo '</tbody></table>';
			}
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $data as $k => $v ) {
			if ( 'watchdog' === $k ) {
				continue;
			}
			if ( is_array( $v ) || is_object( $v ) ) {
				$v = wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} elseif ( is_bool( $v ) ) {
				$v = $v ? 'true' : 'false';
			}
			echo '<tr><th style="width:200px;"><code>' . esc_html( (string) $k ) . '</code></th><td>' . esc_html( self::short( (string) $v, 300 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function render_watchdog_box( array $wd ): void {
		if ( ! empty( $wd['passed'] ) ) {
			echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'Watchdog passed', 'brownie' ) . '</span></p>';
		} elseif ( ! empty( $wd['inconclusive'] ) ) {
			echo '<p><span class="brownie-badge brownie-badge-paused">' . esc_html__( 'Watchdog could not check', 'brownie' ) . '</span> ' . esc_html( implode( '; ', (array) ( $wd['failures'] ?? array() ) ) ) . '</p>';
		} else {
			echo '<p><span class="brownie-badge brownie-badge-off">' . esc_html__( 'Watchdog failed — job undone', 'brownie' ) . '</span> ' . esc_html( implode( '; ', (array) ( $wd['failures'] ?? array() ) ) ) . '</p>';
		}
	}

	public static function handle_actions(): void {
		if ( ! is_admin() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'brownie' ) ) {
			return;
		}

		if ( isset( $_GET['brownie_action'] ) && 'dismiss_incident' === $_GET['brownie_action'] && isset( $_GET['incident_id'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$inc_id = sanitize_text_field( wp_unslash( $_GET['incident_id'] ) );
			check_admin_referer( 'brownie_dismiss_' . $inc_id );
			Brownie_Guard::dismiss_incident( $inc_id );
			wp_safe_redirect( admin_url( 'admin.php?page=brownie' ) );
			exit;
		}

		if ( ! isset( $_POST['brownie_action'] ) ) {
			return;
		}

		$action = sanitize_text_field( wp_unslash( $_POST['brownie_action'] ) );

		if ( 'toggle_pause' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_toggle_pause' );
			$settings           = brownie_get_settings();
			$settings['paused'] = ! $settings['paused'];
			brownie_update_settings( $settings );
			self::$form_notice = $settings['paused']
				? __( 'Brownie has been paused.', 'brownie' )
				: __( 'Brownie has been resumed.', 'brownie' );
		} elseif ( 'enable_tool' === $action && isset( $_POST['tool_id'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$tool_id = sanitize_text_field( wp_unslash( $_POST['tool_id'] ) );
			check_admin_referer( 'brownie_enable_tool_' . $tool_id );
			Brownie_Guard::enable_tool( $tool_id );
			self::$form_notice = sprintf( __( 'Tool "%s" has been turned back on.', 'brownie' ), $tool_id );
		} elseif ( 'run_selftest' === $action ) {
			// v2.3.0: The self-test makes loopback requests and runs tools, so it is an admin action.
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_selftest' );
			self::$selftest = self::execute_selftest();
		} elseif ( 'save_tools' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_save_tools' );
			$settings = brownie_get_settings();
			$posted   = isset( $_POST['tools'] ) && is_array( $_POST['tools'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tools'] ) ) : array();
			foreach ( Brownie_Registry::get_tool_ids() as $tid ) {
				$settings['tools'][ $tid ] = isset( $posted[ $tid ] );
			}
			brownie_update_settings( $settings );
			self::$form_notice = __( 'Tool switches saved.', 'brownie' );
		} elseif ( 'save_settings' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			check_admin_referer( 'brownie_save_settings' );
			// v2.3.0: Each Settings tab is its own form. Only the fields of the posted group are changed,
			// so a checkbox that lives on another tab is never reset by a missing POST key.
			$group    = isset( $_POST['settings_group'] ) ? sanitize_key( wp_unslash( $_POST['settings_group'] ) ) : '';
			$settings = brownie_get_settings();
			if ( 'general' === $group ) {
				$email_raw = isset( $_POST['alert_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['alert_email'] ) ) ) : '';
				if ( '' !== $email_raw && ! is_email( $email_raw ) ) {
					self::$form_notice = __( 'Invalid alert email address. Settings were not saved.', 'brownie' );
					return;
				}
				$settings['alert_email']        = $email_raw;
				$settings['log_404']            = ! empty( $_POST['log_404'] );
				$settings['auto_purge']         = ! empty( $_POST['auto_purge'] );
				$settings['editors_php_errors'] = ! empty( $_POST['editors_php_errors'] );
			} elseif ( 'safety' === $group ) {
				$settings['rate_per_minute'] = max( 1, min( 1000, (int) ( $_POST['rate_per_minute'] ?? 120 ) ) );
				$settings['rate_per_hour']   = max( 1, min( 50000, (int) ( $_POST['rate_per_hour'] ?? 1000 ) ) );
				$settings['retention_days']  = max( 1, min( 3650, (int) ( $_POST['retention_days'] ?? 90 ) ) );
			} elseif ( 'advanced' === $group ) {
				$settings['remove_data_on_uninstall'] = ! empty( $_POST['remove_data_on_uninstall'] );
				// v2.1.3: Explicit opt-in is required before trusting a proxy header.
				$proxy_header                     = isset( $_POST['trusted_proxy_header'] ) ? sanitize_key( wp_unslash( $_POST['trusted_proxy_header'] ) ) : 'none';
				$settings['trusted_proxy_header'] = in_array( $proxy_header, array( 'none', 'x_forwarded_for', 'cf_connecting_ip' ), true ) ? $proxy_header : 'none';
			} else {
				self::$form_notice = __( 'Unknown settings section. Nothing was saved.', 'brownie' );
				return;
			}
			brownie_update_settings( $settings );
			self::$form_notice = __( 'Settings saved.', 'brownie' );
		} elseif ( 'approve_extension' === $action && isset( $_POST['plugin'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$plugin = trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) ) );
			check_admin_referer( 'brownie_approve_ext_' . $plugin );
			if ( Brownie_Registry::is_allowlist_locked() ) {
				self::$form_notice = __( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php.', 'brownie' );
			} else {
				$registered = Brownie_Registry::get_registered_extensions();
				if ( isset( $registered[ $plugin ] ) ) {
					$settings                       = brownie_get_settings();
					$settings['approved_plugins'][] = $plugin;
					$settings['approved_plugins']   = array_values( array_unique( $settings['approved_plugins'] ) );
					brownie_update_settings( $settings );
					brownie_update_settings( brownie_get_settings() );
					self::$form_notice = sprintf(
						/* translators: %s: extension name */
						__( 'Approved extension "%s". All of its tools start OFF; switch on the ones you want in Brownie -> Tools.', 'brownie' ),
						$registered[ $plugin ]['name']
					);
				} else {
					self::$form_notice = __( 'Extension is not currently registered.', 'brownie' );
				}
			}
		} elseif ( 'revoke_extension' === $action && isset( $_POST['plugin'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
			}
			$plugin = trim( wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) ) );
			check_admin_referer( 'brownie_revoke_ext_' . $plugin );
			// v2.2.2: Warn before revoking when the plugin still has changes that could be undone.
			$undoable = Brownie_Registry::is_allowlist_locked() ? 0 : Brownie_Registry::count_undoable_extension_changes( $plugin );
			if ( Brownie_Registry::is_allowlist_locked() ) {
				self::$form_notice = __( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php.', 'brownie' );
			} elseif ( $undoable > 0 && empty( $_POST['confirm_revoke'] ) ) {
				set_transient(
					'brownie_revoke_confirm_' . get_current_user_id(),
					array(
						'plugin' => $plugin,
						'count'  => $undoable,
					),
					10 * MINUTE_IN_SECONDS
				);
				self::$form_notice = sprintf(
					/* translators: %d: number of changes */
					_n( 'Not revoked yet: this plugin made %d change that can still be undone. After revoking, Brownie can no longer undo it. Undo it first in the Activity log, or confirm below (Brownie -> Connections -> Companion plugins).', 'Not revoked yet: this plugin made %d changes that can still be undone. After revoking, Brownie can no longer undo them. Undo them first in the Activity log, or confirm below (Brownie -> Connections -> Companion plugins).', $undoable, 'brownie' ),
					$undoable
				);
			} else {
				delete_transient( 'brownie_revoke_confirm_' . get_current_user_id() );
				$settings                     = brownie_get_settings();
				$registered                   = Brownie_Registry::get_registered_extensions();
				$settings['approved_plugins'] = array_values(
					array_filter(
						$settings['approved_plugins'],
						static function ( $p ) use ( $plugin ): bool {
							return $p !== $plugin;
						}
					)
				);
				if ( isset( $registered[ $plugin ]['tools'] ) && is_array( $registered[ $plugin ]['tools'] ) ) {
					foreach ( array_keys( $registered[ $plugin ]['tools'] ) as $tid ) {
						unset( $settings['tools'][ $tid ] );
					}
				}
				brownie_update_settings( $settings );
				// v2.2.1: Also drop switches of tools that are no longer loaded (e.g. the plugin is inactive), so a re-approval starts with everything OFF.
				$known    = Brownie_Registry::get_tool_ids();
				$settings = get_option( 'brownie_settings', array() );
				if ( is_array( $settings ) && isset( $settings['tools'] ) && is_array( $settings['tools'] ) ) {
					foreach ( array_keys( $settings['tools'] ) as $tid ) {
						if ( ! in_array( $tid, $known, true ) ) {
							unset( $settings['tools'][ $tid ] );
						}
					}
					brownie_update_settings( $settings );
				}
				self::$form_notice = sprintf(
					/* translators: %s: plugin basename */
					__( 'Revoked approval for "%s".', 'brownie' ),
					$plugin
				);
			}
		} elseif ( 'undo_change' === $action && isset( $_POST['change_id'] ) ) {
			$change_id         = (int) $_POST['change_id'];
			check_admin_referer( 'brownie_undo_change_' . $change_id );
			self::$undo_notice = Brownie_Core::run_tool( 'undo-change', array( 'change_id' => $change_id ), self::manual_context() );
			// v2-fix: an admin must be able to undo even while Brownie is paused (as in v1).
			if ( 'tool_unavailable' === ( self::$undo_notice['error']['code'] ?? '' ) && current_user_can( 'manage_options' ) ) {
				self::$undo_notice = Brownie_Core::undo_change( $change_id, self::manual_context()['ai_name'], get_current_user_id() );
			}
		} elseif ( 'undo_job' === $action && isset( $_POST['job_id'] ) ) {
			$job_id            = sanitize_text_field( wp_unslash( $_POST['job_id'] ) );
			check_admin_referer( 'brownie_undo_job_' . $job_id );
			self::$undo_notice = Brownie_Core::run_tool( 'undo-job', array( 'job_id' => $job_id ), self::manual_context() );
			// v2-fix: an admin must be able to undo even while Brownie is paused (as in v1).
			if ( 'tool_unavailable' === ( self::$undo_notice['error']['code'] ?? '' ) && current_user_can( 'manage_options' ) ) {
				self::$undo_notice = Brownie_Core::undo_job( $job_id, self::manual_context()['ai_name'], get_current_user_id() );
			}
		}
	}

	// v2: D-REPORT-01 Change log CSV export with formula injection protection.
	public static function handle_export_csv(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'brownie' ) );
		}
		check_admin_referer( 'brownie_export_csv' );
		global $wpdb;

		$f_job    = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$f_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$f_tool   = isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '';
		$f_ai     = isset( $_GET['ai_name'] ) ? sanitize_text_field( wp_unslash( $_GET['ai_name'] ) ) : '';
		$f_month  = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';

		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $f_job ) {
			$where[]  = 'job_id = %s';
			$params[] = $f_job;
		}
		if ( '' !== $f_status ) {
			$where[]  = 'status = %s';
			$params[] = $f_status;
		}
		if ( '' !== $f_tool ) {
			$where[]  = 'tool = %s';
			$params[] = $f_tool;
		}
		if ( '' !== $f_ai ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_ai;
		}
		if ( '' !== $f_month ) {
			$tz          = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$start_local = new DateTimeImmutable( $f_month . '-01 00:00:00', $tz );
			$end_local   = $start_local->modify( 'first day of next month' );
			$where[]     = 'created_at >= %s';
			$params[]    = $start_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$where[]     = 'created_at < %s';
			$params[]    = $end_local->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}

		$table     = brownie_table_log();
		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT 50000";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = ! empty( $params ) ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );

		$safe_cell = static function ( $val ): string {
			$s = (string) $val;
			if ( '' !== $s && in_array( $s[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $s;
			}
			return $s;
		};

		$filename = 'brownie-log-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			// UTF-8 BOM for Excel.
			fwrite( $out, "\xEF\xBB\xBF" );
			fputcsv( $out, array( 'id', 'time', 'job', 'tool', 'object', 'field', 'old', 'new', 'AI', 'user', 'status', 'message' ) );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$local_time = get_date_from_gmt( (string) $r['created_at'], 'Y-m-d H:i:s' );
					$u          = (int) $r['user_id'] > 0 ? get_userdata( (int) $r['user_id'] ) : false;
					$user_login = $u ? $u->user_login : (string) $r['user_id'];
					fputcsv(
						$out,
						array(
							$safe_cell( $r['id'] ),
							$safe_cell( $local_time ),
							$safe_cell( $r['job_id'] ),
							$safe_cell( $r['tool'] ),
							$safe_cell( $r['object_type'] . '#' . $r['object_id'] ),
							$safe_cell( $r['field'] ),
							$safe_cell( $r['old_value'] ),
							$safe_cell( $r['new_value'] ),
							$safe_cell( $r['ai_name'] ),
							$safe_cell( $user_login ),
							$safe_cell( $r['status'] ),
							$safe_cell( (string) ( $r['message'] ?? '' ) ),
						)
					);
				}
			}
			fclose( $out );
		}
		exit;
	}

	// v2.3.0: Self-test results of this request (shown on Settings -> Advanced), or null when it was not run.
	public static function get_selftest(): ?array {
		return self::$selftest;
	}

	private static function execute_selftest(): array {
		$results = array();

		$ping      = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => 'SelfTest' ) );
		$results[] = array(
			'step'    => 'ping',
			'ok'      => ! empty( $ping['ok'] ),
			'message' => ! empty( $ping['ok'] ) ? __( 'Connected and responded.', 'brownie' ) : ( $ping['error']['message'] ?? '' ),
		);

		$profile   = Brownie_Core::run_tool( 'site-profile', array(), array( 'ai_name' => 'SelfTest' ) );
		$results[] = array(
			'step'    => 'site-profile',
			'ok'      => ! empty( $profile['ok'] ),
			'message' => ! empty( $profile['ok'] ) ? sprintf( 'WP %s / PHP %s', $profile['data']['wp_version'] ?? '', $profile['data']['php_version'] ?? '' ) : ( $profile['error']['message'] ?? '' ),
		);

		$seo_list  = Brownie_Core::run_tool( 'seo-list', array( 'per_page' => 1 ), array( 'ai_name' => 'SelfTest' ) );
		$first_id  = ! empty( $seo_list['data']['items'][0]['id'] ) ? (int) $seo_list['data']['items'][0]['id'] : 0;
		$results[] = array(
			'step'    => 'seo-list (1 row)',
			'ok'      => ! empty( $seo_list['ok'] ),
			'message' => ! empty( $seo_list['ok'] ) ? sprintf( __( 'Returned %d item(s).', 'brownie' ), count( $seo_list['data']['items'] ?? array() ) ) : ( $seo_list['error']['message'] ?? '' ),
		);

		if ( 'none' === Brownie_Adapters::detect_seo_plugin() ) {
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => true,
				'message' => __( 'Skipped: no SEO plugin (Rank Math or Yoast) on this site.', 'brownie' ),
			);
		} elseif ( $first_id > 0 ) {
			$dry       = Brownie_Core::run_tool(
				'seo-update',
				array(
					'post_id' => $first_id,
					'title'   => get_the_title( $first_id ),
				),
				array(
					'ai_name' => 'SelfTest',
					'dry_run' => true,
				)
			);
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => ! empty( $dry['ok'] ),
				'message' => ! empty( $dry['ok'] )
					? sprintf( __( 'Dry run succeeded on post #%d.', 'brownie' ), $first_id )
					: ( $dry['error']['message'] ?? '' ),
			);
		} else {
			$results[] = array(
				'step'    => 'seo-update (dry run)',
				'ok'      => false,
				'message' => __( 'No published page found to test.', 'brownie' ),
			);
		}

		// v2: B2 Watchdog loopback check.
		$net_err   = false;
		$wd_reason = Brownie_Guard::check_url( home_url( '/' ), true, $net_err );
		$results[] = array(
			'step'    => 'watchdog loopback',
			'ok'      => ( '' === $wd_reason ),
			'message' => ( '' === $wd_reason )
				? __( 'Home page loopback check passed.', 'brownie' )
				: sprintf(
					/* translators: %s: failure reason */
					__( '%s — This host may block the site from checking itself; the watchdog will report "could not check" instead of undoing.', 'brownie' ),
					$wd_reason
				),
		);

		return $results;
	}

	// v2.3.0: Home. Status, first-run hint, Needs attention, Connected AIs at a glance (admins), Last 5 jobs.
	public static function render_dashboard_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		global $wpdb;

		$can_manage = current_user_can( 'manage_options' );
		$settings   = brownie_get_settings();
		$guard      = brownie_get_guard();
		$disabled   = defined( 'BROWNIE_DISABLE' ) && BROWNIE_DISABLE;
		$jobs_table = brownie_table_jobs();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs = $wpdb->get_results( "SELECT * FROM `{$jobs_table}` ORDER BY id DESC LIMIT 5", ARRAY_A );

		$open_incidents = array_filter(
			$guard['incidents'],
			static function ( $inc ) {
				return empty( $inc['dismissed'] );
			}
		);
		// Jobs from the last 7 days whose watchdog failed (even when the incident was dismissed), unless an open incident already names the job.
		$incident_jobs = array();
		foreach ( $open_incidents as $inc ) {
			if ( ! empty( $inc['job_id'] ) ) {
				$incident_jobs[] = (string) $inc['job_id'];
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$failed_jobs = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$jobs_table}` WHERE status = %s AND created_at >= %s ORDER BY id DESC LIMIT 20", 'watchdog_failed', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ), ARRAY_A );
		$failed_jobs = is_array( $failed_jobs ) ? array_values(
			array_filter(
				$failed_jobs,
				static function ( $j ) use ( $incident_jobs ) {
					return ! in_array( (string) $j['job_id'], $incident_jobs, true );
				}
			)
		) : array();
		$has_attention = ! empty( $open_incidents ) || ! empty( $guard['disabled'] ) || ! empty( $failed_jobs );
		$no_ai         = empty( Brownie_App_Connections::get_connected_passwords() );
		?>
		<div class="wrap brownie-wrap">
			<?php self::render_header( __( 'Home', 'brownie' ) ); ?>

			<div class="brownie-box brownie-status-card" style="display:flex; align-items:center; gap:18px; flex-wrap:wrap;">
				<div>
					<h3 style="margin:0 0 8px 0;"><?php esc_html_e( 'Status', 'brownie' ); ?></h3>
					<?php if ( $disabled ) : ?>
						<span class="brownie-badge brownie-badge-off"><?php esc_html_e( 'Turned off by BROWNIE_DISABLE', 'brownie' ); ?></span>
					<?php elseif ( $settings['paused'] ) : ?>
						<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Paused', 'brownie' ); ?></span>
					<?php else : ?>
						<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Working', 'brownie' ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( $can_manage ) : ?>
					<form method="post" style="margin-left:auto;">
						<?php wp_nonce_field( 'brownie_toggle_pause' ); ?>
						<input type="hidden" name="brownie_action" value="toggle_pause" />
						<button type="submit" class="button <?php echo $settings['paused'] ? 'button-primary' : 'button-secondary'; ?> button-hero">
							<?php echo $settings['paused'] ? esc_html__( 'Resume Brownie', 'brownie' ) : esc_html__( 'Pause Brownie', 'brownie' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( $no_ai ) : ?>
				<?php if ( $can_manage ) : ?>
					<div class="brownie-box brownie-first-run">
						<h3 style="margin-top:0;"><?php esc_html_e( 'Connect your first AI', 'brownie' ); ?></h3>
						<p><a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=ai' ) ); ?>"><?php esc_html_e( 'Connect your first AI', 'brownie' ); ?></a></p>
						<p class="description brownie-no-ai-line"><?php echo esc_html__( "No AI is connected yet. You can still use Brownie's tools yourself in", 'brownie' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>"><?php echo esc_html__( 'Tools →', 'brownie' ); ?></a></p>
					</div>
				<?php else : ?>
					<p class="description brownie-no-ai-line"><?php echo esc_html__( "No AI is connected yet. You can still use Brownie's tools yourself in", 'brownie' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>"><?php echo esc_html__( 'Tools →', 'brownie' ); ?></a></p>
				<?php endif; ?>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Needs attention', 'brownie' ); ?></h3>
			<?php if ( ! $has_attention ) : ?>
				<p class="brownie-all-clear"><span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Nothing needs attention.', 'brownie' ); ?></span></p>
			<?php else : ?>
				<table class="widefat striped" style="margin-bottom:20px;">
					<thead><tr><th><?php esc_html_e( 'Time', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Message', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $guard['disabled'] as $tid => $info ) : ?>
						<tr>
							<td><?php echo brownie_time( (string) ( $info['time'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $info['reason'] ?? '' ); ?> (<code><?php echo esc_html( $tid ); ?></code>)</td>
							<td><?php echo esc_html( $info['message'] ?? '' ); ?></td>
							<td>
								<?php if ( $can_manage ) : ?>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'brownie_enable_tool_' . $tid ); ?>
										<input type="hidden" name="brownie_action" value="enable_tool" />
										<input type="hidden" name="tool_id" value="<?php echo esc_attr( $tid ); ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Turn back on', 'brownie' ); ?></button>
									</form>
								<?php else : ?>
									-
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $open_incidents as $inc ) : ?>
						<?php
						$dismiss_url = wp_nonce_url(
							add_query_arg(
								array(
									'page'           => 'brownie',
									'brownie_action' => 'dismiss_incident',
									'incident_id'    => $inc['id'],
								),
								admin_url( 'admin.php' )
							),
							'brownie_dismiss_' . $inc['id']
						);
						?>
						<tr>
							<td><?php echo brownie_time( (string) ( $inc['time'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( $inc['type'] ?? '' ); ?></td>
							<td><?php echo esc_html( $inc['message'] ?? '' ); ?></td>
							<td>
								<?php if ( $can_manage ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'brownie' ); ?></a>
								<?php else : ?>
									-
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $failed_jobs as $fj ) : ?>
						<tr>
							<td><?php echo brownie_time( (string) $fj['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td>watchdog_failed</td>
							<td>
								<?php
								echo esc_html( sprintf( /* translators: %s: job label */ __( 'The watchdog failed for job "%s" in the last 7 days and the job was undone.', 'brownie' ), (string) $fj['label'] ) );
								?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( (string) $fj['job_id'] ) ) ); ?>"><code><?php echo esc_html( (string) $fj['job_id'] ); ?></code></a>
							</td>
							<td>-</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<h3><?php esc_html_e( 'Connected AIs', 'brownie' ); ?></h3>
				<?php Brownie_App_Connections::render_overview_cards(); ?>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=ai' ) ); ?>"><?php esc_html_e( 'Manage connections', 'brownie' ); ?></a></p>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Last 5 Jobs', 'brownie' ); ?></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Job ID', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'AI', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Label', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Changes', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Watchdog', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Created', 'brownie' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $jobs ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No jobs recorded yet.', 'brownie' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $jobs as $j ) : ?>
						<?php
						$wd_text = '-';
						if ( ! empty( $j['watchdog'] ) ) {
							$wd = json_decode( $j['watchdog'], true );
							if ( is_array( $wd ) ) {
								if ( ! empty( $wd['passed'] ) ) {
									$wd_text = __( 'Passed', 'brownie' );
								} elseif ( ! empty( $wd['inconclusive'] ) ) {
									$wd_text = __( 'Could not check', 'brownie' );
								} else {
									$wd_text = __( 'Failed', 'brownie' );
								}
							}
						}
						?>
						<tr>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $j['job_id'] ) ) ); ?>"><code><?php echo esc_html( $j['job_id'] ); ?></code></a></td>
							<td><?php echo esc_html( $j['ai_name'] ); ?></td>
							<td><?php echo esc_html( $j['label'] ); ?></td>
							<td><?php echo esc_html( $j['status'] ); ?></td>
							<td><?php echo esc_html( (string) $j['change_count'] ); ?></td>
							<td><?php echo esc_html( $wd_text ); ?></td>
							<td><?php echo brownie_time( (string) $j['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes' ) ); ?>"><?php esc_html_e( 'See all activity', 'brownie' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * v2.3.0: Why a tool cannot be used right now, in plain words ('' when it can).
	 */
	public static function tool_unavailable_reason( string $tool_id ): string {
		$check = Brownie_Registry::check_availability( $tool_id );
		if ( ! empty( $check['available'] ) ) {
			return '';
		}
		switch ( $check['reason'] ?? '' ) {
			case 'paused':
				return __( 'Brownie is paused', 'brownie' );
			case 'switched_off':
				return __( 'Switched off by admin', 'brownie' );
			case 'guard_disabled':
				return __( 'Turned off by self-protection', 'brownie' );
		}
		return (string) ( $check['message'] ?? __( 'Not available', 'brownie' ) );
	}

	/**
	 * v2.3.0: How the "Try it" form of a tool behaves: read, job (one click + confirm), preview (preview-first) or nopreview (companion write tool).
	 */
	public static function tool_try_mode( array $tool ): string {
		if ( 'write' !== ( $tool['kind'] ?? '' ) ) {
			return 'read';
		}
		if ( ! empty( $tool['manage_job'] ) ) {
			return 'job';
		}
		if ( ! empty( $tool['external'] ) && empty( $tool['supports_dry_run'] ) ) {
			return 'nopreview';
		}
		return 'preview';
	}

	/**
	 * v2.3.0: Handle a posted "Try it" form (Run / Preview / Apply / Apply now). Returns null when nothing was posted.
	 *
	 * @param array<string,array> $runnable Tools the current user may run (id => tool).
	 * @return array{tool:string,res:array,mode:string,raw:array,send_empty:array,job_id:string}|null
	 */
	public static function handle_try_post( array $runnable ): ?array {
		if ( ! isset( $_POST['brownie_run_submit'] ) ) {
			return null;
		}
		$tool_id = isset( $_POST['tool'] ) ? sanitize_text_field( wp_unslash( $_POST['tool'] ) ) : '';
		if ( '' === $tool_id ) {
			return null;
		}
		check_admin_referer( 'brownie_run_tool_' . $tool_id );
		$out = array(
			'tool'       => $tool_id,
			'res'        => null,
			'mode'       => sanitize_key( wp_unslash( $_POST['brownie_run_submit'] ) ),
			'raw'        => isset( $_POST['arg'] ) && is_array( $_POST['arg'] ) ? wp_unslash( $_POST['arg'] ) : array(),
			'send_empty' => isset( $_POST['send_empty'] ) && is_array( $_POST['send_empty'] ) ? wp_unslash( $_POST['send_empty'] ) : array(),
			'job_id'     => isset( $_POST['brownie_job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['brownie_job_id'] ) ) : '',
		);
		if ( ! isset( $runnable[ $tool_id ] ) ) {
			$out['res'] = Brownie_Core::error( 'forbidden', __( 'You do not have permission to run this tool.', 'brownie' ) );
			return $out;
		}
		$args = self::extract_schema_args( $runnable[ $tool_id ]['input_schema'], $out['raw'], $out['send_empty'] );
		if ( is_wp_error( $args ) ) {
			$out['res'] = Brownie_Core::error( 'invalid_input', $args->get_error_message() );
		} else {
			$out['res'] = Brownie_Core::run_tool( $tool_id, $args, self::manual_context( 'preview' === $out['mode'], $out['job_id'] ) );
		}
		return $out;
	}

	/**
	 * v2.3.0: "Try it" form of one tool (the old "Run a tool" form, now inline on the Tools page).
	 * Read tools: Run. Write tools: Preview only; "Apply now" appears in the result box. Job tools: one click + confirm.
	 * Companion write tools without preview: Apply + confirm.
	 *
	 * @param array<string,mixed> $posted Result of handle_try_post() when it belongs to this tool, else array().
	 */
	public static function render_try_form( array $tool, array $posted = array() ): void {
		$mode       = self::tool_try_mode( $tool );
		$raw        = $posted['raw'] ?? array();
		$send_empty = $posted['send_empty'] ?? array();
		$job_id     = $posted['job_id'] ?? '';
		$props      = isset( $tool['input_schema']['properties'] ) ? (array) $tool['input_schema']['properties'] : array();
		$required   = isset( $tool['input_schema']['required'] ) && is_array( $tool['input_schema']['required'] ) ? $tool['input_schema']['required'] : array();
		$additional = ! empty( $tool['input_schema']['additionalProperties'] );
		$tid        = (string) $tool['id'];
		?>
		<div class="brownie-try" id="brownie-try-<?php echo esc_attr( $tid ); ?>" style="margin-top:12px; padding:12px; background:#fff; border:1px solid #c3c4c7; border-radius:4px;">
			<h4 style="margin-top:0;">
				<?php echo esc_html( $tool['label'] ); ?>
				<span class="brownie-badge <?php echo 'read' === $tool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>"><?php echo esc_html( $tool['kind'] ); ?></span>
			</h4>
			<p><?php echo esc_html( $tool['description'] ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'brownie_run_tool_' . $tid ); ?>
				<input type="hidden" name="tool" value="<?php echo esc_attr( $tid ); ?>" />
				<?php if ( empty( $props ) && ! $additional ) : ?>
					<p class="description"><?php esc_html_e( 'This tool takes no inputs.', 'brownie' ); ?></p>
				<?php elseif ( ! empty( $props ) ) : ?>
					<table class="form-table">
						<?php foreach ( $props as $key => $prop ) : ?>
							<?php self::render_schema_field( (string) $key, (array) $prop, in_array( $key, $required, true ), $raw ); ?>
						<?php endforeach; ?>
					</table>
				<?php endif; ?>

				<?php
				$empty_opts = self::schema_send_empty_fields( $props, $required );
				$has_more   = ( 'preview' === $mode || 'nopreview' === $mode ) || $additional || ! empty( $empty_opts );
				?>
				<?php if ( $has_more ) : ?>
					<details class="brownie-more-options" style="margin:8px 0;">
						<summary style="cursor:pointer;"><?php esc_html_e( 'More options', 'brownie' ); ?></summary>
						<div style="padding:8px 0;">
							<?php if ( 'preview' === $mode || 'nopreview' === $mode ) : ?>
								<p>
									<label for="brownie_job_id_<?php echo esc_attr( $tid ); ?>"><strong><?php esc_html_e( 'Optional Job ID:', 'brownie' ); ?></strong></label>
									<input type="text" id="brownie_job_id_<?php echo esc_attr( $tid ); ?>" name="brownie_job_id" value="<?php echo esc_attr( $job_id ); ?>" placeholder="job_..." />
								</p>
							<?php endif; ?>
							<?php foreach ( $empty_opts as $eo ) : ?>
								<label style="display:block; font-size:12px; margin-bottom:3px;">
									<input type="checkbox" name="<?php echo esc_attr( $eo['name'] ); ?>" value="1" />
									<?php
									/* translators: %s: input name */
									echo esc_html( sprintf( __( 'Send empty: %s', 'brownie' ), $eo['label'] ) );
									?>
								</label>
							<?php endforeach; ?>
							<?php if ( $additional ) : ?>
								<?php $extra_json = isset( $raw['__additional_json'] ) ? (string) $raw['__additional_json'] : '{}'; ?>
								<p>
									<label for="arg___additional_json_<?php echo esc_attr( $tid ); ?>"><strong><code><?php esc_html_e( 'Additional JSON', 'brownie' ); ?></code></strong></label><br />
									<textarea id="arg___additional_json_<?php echo esc_attr( $tid ); ?>" name="arg[__additional_json]" rows="4" class="large-text code"><?php echo esc_textarea( $extra_json ); ?></textarea>
									<span class="description"><?php esc_html_e( 'Optional JSON object for additional key/value parameters.', 'brownie' ); ?></span>
								</p>
							<?php endif; ?>
						</div>
					</details>
				<?php endif; ?>

				<p>
					<?php if ( 'read' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="run" class="button button-primary"><?php esc_html_e( 'Run', 'brownie' ); ?></button>
					<?php elseif ( 'job' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="apply" class="button button-primary" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Apply this write tool?', 'brownie' ) ) ); ?>);"><?php esc_html_e( 'Run', 'brownie' ); ?></button>
					<?php elseif ( 'nopreview' === $mode ) : ?>
						<button type="submit" name="brownie_run_submit" value="apply" class="button button-primary" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( "This tool can't show a preview. Apply anyway?", 'brownie' ) ) ); ?>);"><?php esc_html_e( 'Apply', 'brownie' ); ?></button>
					<?php else : ?>
						<button type="submit" name="brownie_run_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					<?php endif; ?>
				</p>
			</form>

			<?php
			if ( ! empty( $posted ) && is_array( $posted['res'] ?? null ) ) {
				$apply_html = '';
				if ( 'preview' === $mode && 'preview' === ( $posted['mode'] ?? '' ) && ! empty( $posted['res']['ok'] ) ) {
					// v2.3.0: Preview-first. "Apply now" carries the previewed arguments and a fresh nonce.
					$apply_html = self::apply_now_form(
						'brownie_run_tool_' . $tid,
						'brownie_run_submit',
						array(
							'tool'           => $tid,
							'arg'            => $raw,
							'send_empty'     => $send_empty,
							'brownie_job_id' => $job_id,
						),
						__( 'Apply exactly what was previewed above.', 'brownie' ),
						__( 'Apply this write tool?', 'brownie' )
					);
				}
				self::render_result_box( $posted['res'], __( 'Tool Output', 'brownie' ), $apply_html );
			}
			?>
		</div>
		<?php
	}

	/**
	 * v2.3.0: The "Send empty" checkboxes (they live in "More options"). Mirrors the fields render_schema_field() used to decorate.
	 *
	 * @return array<int,array{name:string,label:string}>
	 */
	private static function schema_send_empty_fields( array $props, array $required ): array {
		$out = array();
		foreach ( $props as $key => $prop ) {
			$prop = (array) $prop;
			$type = $prop['type'] ?? 'string';
			if ( 'boolean' === $type || ( isset( $prop['enum'] ) && is_array( $prop['enum'] ) ) || 'integer' === $type || 'number' === $type || 'array' === $type ) {
				continue;
			}
			if ( 'object' === $type ) {
				$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
				if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) {
					continue;
				}
				foreach ( array_keys( $subprops ) as $sk ) {
					$out[] = array(
						'name'  => 'send_empty[' . $key . '][' . $sk . ']',
						'label' => $key . '.' . $sk,
					);
				}
				continue;
			}
			if ( ! in_array( $key, $required, true ) ) {
				$out[] = array(
					'name'  => 'send_empty[' . $key . ']',
					'label' => (string) $key,
				);
			}
		}
		return $out;
	}

	private static function render_schema_field( string $key, array $prop, bool $is_required, array $posted ): void {
		$type     = $prop['type'] ?? 'string';
		$val      = $posted[ $key ] ?? ( $prop['default'] ?? '' );
		$req_mark = $is_required ? ' <span style="color:#dc2626;">*</span>' : '';
		$desc     = isset( $prop['description'] ) ? (string) $prop['description'] : '';
		?>
		<tr>
			<th scope="row"><label for="arg_<?php echo esc_attr( $key ); ?>"><code><?php echo esc_html( $key ); ?></code><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label></th>
			<td>
				<?php if ( 'boolean' === $type ) : ?>
					<input type="checkbox" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $val ) ); ?> />
				<?php elseif ( isset( $prop['enum'] ) && is_array( $prop['enum'] ) ) : ?>
					<select id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]">
						<?php if ( ! $is_required ) : ?>
							<option value=""><?php esc_html_e( '-- select --', 'brownie' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $prop['enum'] as $opt ) : ?>
							<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $val, (string) $opt ); ?>><?php echo esc_html( (string) $opt ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'integer' === $type || 'number' === $type ) : ?>
					<input type="number" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $val ); ?>"
						<?php echo isset( $prop['minimum'] ) ? 'min="' . esc_attr( (string) $prop['minimum'] ) . '"' : ''; ?>
						<?php echo isset( $prop['maximum'] ) ? 'max="' . esc_attr( (string) $prop['maximum'] ) . '"' : ''; ?> />
				<?php elseif ( 'object' === $type ) : ?>
					<?php
					$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
					if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) :
						$json_obj = is_string( $val ) ? $val : wp_json_encode( is_array( $val ) ? $val : (object) array(), JSON_PRETTY_PRINT );
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="4" class="large-text code"><?php echo esc_textarea( (string) $json_obj ); ?></textarea>
						<p class="description"><?php esc_html_e( 'JSON object.', 'brownie' ); ?></p>
					<?php else : ?>
						<fieldset style="border:1px solid #dcdcde; padding:10px; border-radius:4px;">
							<?php
							$subvals = is_array( $val ) ? $val : array();
							foreach ( $subprops as $sk => $sp ) :
								$sv = $subvals[ $sk ] ?? '';
								?>
								<div style="margin-bottom:6px;">
									<label style="display:inline-block; min-width:130px;"><code><?php echo esc_html( $sk ); ?></code></label>
									<?php if ( isset( $sp['enum'] ) && is_array( $sp['enum'] ) ) : ?>
										<select name="arg[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $sk ); ?>]">
											<option value="">--</option>
											<?php foreach ( $sp['enum'] as $opt ) : ?>
												<option value="<?php echo esc_attr( (string) $opt ); ?>" <?php selected( (string) $sv, (string) $opt ); ?>><?php echo esc_html( (string) $opt ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php else : ?>
										<input type="text" class="regular-text" name="arg[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $sk ); ?>]" value="<?php echo esc_attr( (string) $sv ); ?>" />
									<?php endif; ?>
									
								</div>
							<?php endforeach; ?>
						</fieldset>
					<?php endif; ?>
				<?php elseif ( 'array' === $type ) : ?>
					<?php
					$items_schema = isset( $prop['items'] ) && is_array( $prop['items'] ) ? $prop['items'] : array();
					$item_type    = $items_schema['type'] ?? 'string';
					if ( 'object' === $item_type ) :
						$ex_props = isset( $items_schema['properties'] ) ? (array) $items_schema['properties'] : array();
						$ex_item  = array();
						foreach ( $ex_props as $ek => $ep ) {
							$ex_item[ $ek ] = ( 'integer' === ( $ep['type'] ?? '' ) ) ? 1 : '';
						}
						$json_val = is_string( $val ) ? $val : wp_json_encode( array( $ex_item ), JSON_PRETTY_PRINT );
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="5" class="large-text code"><?php echo esc_textarea( (string) $json_val ); ?></textarea>
						<p class="description"><?php esc_html_e( 'JSON array of objects.', 'brownie' ); ?></p>
					<?php elseif ( isset( $items_schema['enum'] ) && is_array( $items_schema['enum'] ) ) : ?>
						<?php
						$sel_arr = is_array( $val ) ? $val : array();
						foreach ( $items_schema['enum'] as $opt ) :
							?>
							<label style="margin-right:12px;">
								<input type="checkbox" name="arg[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( (string) $opt ); ?>" <?php checked( in_array( (string) $opt, $sel_arr, true ) ); ?> />
								<?php echo esc_html( (string) $opt ); ?>
							</label>
						<?php endforeach; ?>
					<?php else : ?>
						<?php $csv_val = is_array( $val ) ? implode( ', ', $val ) : (string) $val; ?>
						<input type="text" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" class="regular-text" value="<?php echo esc_attr( $csv_val ); ?>" placeholder="<?php esc_attr_e( 'Comma-separated list', 'brownie' ); ?>" />
					<?php endif; ?>
				<?php else : ?>
					<?php
					$long_fields = array( 'description', 'caption', 'find', 'replace', 'content', 'hours', 'message' );
					if ( in_array( $key, $long_fields, true ) ) :
						?>
						<textarea id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" rows="3" class="large-text"><?php echo esc_textarea( (string) $val ); ?></textarea>
					<?php else : ?>
						<input type="text" id="arg_<?php echo esc_attr( $key ); ?>" name="arg[<?php echo esc_attr( $key ); ?>]" class="regular-text" value="<?php echo esc_attr( (string) $val ); ?>" />
					<?php endif; ?>
					
				<?php endif; ?>
				<?php if ( '' !== $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function extract_schema_args( array $schema, array $raw, array $send_empty ) {
		$props    = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
		$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$out      = array();

		foreach ( $props as $key => $prop ) {
			$type   = $prop['type'] ?? 'string';
			$is_req = in_array( $key, $required, true );

			if ( 'boolean' === $type ) {
				$out[ $key ] = ! empty( $raw[ $key ] );
				continue;
			}
			if ( 'object' === $type ) {
				$subprops = isset( $prop['properties'] ) ? (array) $prop['properties'] : array();
				if ( empty( $subprops ) && ! empty( $prop['additionalProperties'] ) ) {
					$json_str = isset( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
					if ( '' !== $json_str ) {
						$decoded = json_decode( $json_str, true );
						if ( ! is_array( $decoded ) ) {
							return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must contain valid JSON.', 'brownie' ), $key ) );
						}
						$out[ $key ] = $decoded;
					}
					continue;
				}
				$subraw   = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
				$subempty = isset( $send_empty[ $key ] ) && is_array( $send_empty[ $key ] ) ? $send_empty[ $key ] : array();
				$obj      = array();
				foreach ( $subraw as $sk => $sv ) {
					if ( '' !== (string) $sv || ! empty( $subempty[ $sk ] ) ) {
						$obj[ $sk ] = (string) $sv;
					}
				}
				if ( ! empty( $obj ) ) {
					$out[ $key ] = $obj;
				}
				continue;
			}
			if ( 'array' === $type ) {
				$items_schema = isset( $prop['items'] ) && is_array( $prop['items'] ) ? $prop['items'] : array();
				$item_type    = $items_schema['type'] ?? 'string';
				$val          = $raw[ $key ] ?? '';
				if ( 'object' === $item_type ) {
					$decoded = json_decode( (string) $val, true );
					if ( ! is_array( $decoded ) ) {
						return new WP_Error( 'invalid_input', sprintf( __( 'Field "%s" must contain valid JSON.', 'brownie' ), $key ) );
					}
					$out[ $key ] = $decoded;
				} elseif ( is_array( $val ) ) {
					$out[ $key ] = array_values( $val );
				} elseif ( '' !== trim( (string) $val ) ) {
					$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) $val ) ), 'strlen' ) );
					if ( 'integer' === $item_type ) {
						$parts = array_map( 'intval', $parts );
					}
					$out[ $key ] = $parts;
				}
				continue;
			}
			$val = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
			if ( '' !== $val || $is_req || ! empty( $send_empty[ $key ] ) ) {
				$out[ $key ] = $val;
			}
		}

		if ( ! empty( $schema['additionalProperties'] ) && isset( $raw['__additional_json'] ) ) {
			$extra_str = trim( (string) $raw['__additional_json'] );
			if ( '' !== $extra_str && '{}' !== $extra_str ) {
				$decoded = json_decode( $extra_str, true );
				if ( ! is_array( $decoded ) ) {
					return new WP_Error( 'invalid_input', __( 'Additional JSON must be a valid JSON object.', 'brownie' ) );
				}
				foreach ( $decoded as $dk => $dv ) {
					if ( ! array_key_exists( $dk, $out ) ) {
						$out[ $dk ] = $dv;
					}
				}
			}
		}

		return $out;
	}

	// v2: Change log with Job view summary box (A4), site-local time (A3), and CSV download (D-REPORT-01).
	public static function render_log_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		self::render_tabbed_page(
			__( 'Activity log', 'brownie' ),
			'brownie-log',
			array(
				'changes' => __( 'Changes', 'brownie' ),
				'reports' => __( 'Reports', 'brownie' ),
			),
			'changes',
			array(
				'changes' => array( __CLASS__, 'render_changes_tab' ),
				'reports' => array( 'Brownie_Admin_Screens_C', 'render_reports_page' ),
			)
		);
	}

	// v2.3.0: Body of the "Changes" tab (the old Change log page).
	public static function render_changes_tab(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		global $wpdb;

		$page     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 50;
		$offset   = ( $page - 1 ) * $per_page;

		$f_job    = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$f_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$f_tool   = isset( $_GET['tool'] ) ? sanitize_text_field( wp_unslash( $_GET['tool'] ) ) : '';
		$f_ai     = isset( $_GET['ai_name'] ) ? sanitize_text_field( wp_unslash( $_GET['ai_name'] ) ) : '';

		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $f_job ) {
			$where[]  = 'job_id = %s';
			$params[] = $f_job;
		}
		if ( '' !== $f_status ) {
			$where[]  = 'status = %s';
			$params[] = $f_status;
		}
		if ( '' !== $f_tool ) {
			$where[]  = 'tool = %s';
			$params[] = $f_tool;
		}
		if ( '' !== $f_ai ) {
			$where[]  = 'ai_name = %s';
			$params[] = $f_ai;
		}

		$table     = brownie_table_log();
		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$rows_sql  = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ), ARRAY_A );
		}

		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$csv_url     = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'brownie_export_csv',
					'job_id'  => $f_job,
					'status'  => $f_status,
					'tool'    => $f_tool,
					'ai_name' => $f_ai,
				),
				admin_url( 'admin-post.php' )
			),
			'brownie_export_csv'
		);

		$job_box = null;
		if ( '' !== $f_job ) {
			$job_box = Brownie_Core::get_job( $f_job );
		}
		?>
		<div class="brownie-tab-body">
			<form method="get" style="margin:14px 0;">
				<input type="hidden" name="page" value="brownie-log" />
				<input type="hidden" name="tab" value="changes" />
				<input type="text" name="job_id" value="<?php echo esc_attr( $f_job ); ?>" placeholder="<?php esc_attr_e( 'Job ID', 'brownie' ); ?>" />
				<input type="text" name="tool" value="<?php echo esc_attr( $f_tool ); ?>" placeholder="<?php esc_attr_e( 'Tool', 'brownie' ); ?>" />
				<input type="text" name="ai_name" value="<?php echo esc_attr( $f_ai ); ?>" placeholder="<?php esc_attr_e( 'AI Name', 'brownie' ); ?>" />
				<select name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'brownie' ); ?></option>
					<?php foreach ( array( 'applied', 'dry_run', 'skipped_old_mismatch', 'failed', 'undone' ) as $st ) : ?>
						<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $f_status, $st ); ?>><?php echo esc_html( $st ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes' ) ); ?>"><?php esc_html_e( 'Reset', 'brownie' ); ?></a>
				<a class="button button-secondary" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download CSV', 'brownie' ); ?></a>
			</form>

			<?php if ( is_array( $job_box ) ) : ?>
				<?php
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$job_counts_rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS cnt FROM `{$table}` WHERE job_id = %s AND tool != 'undo' GROUP BY status", $f_job ), ARRAY_A );
				$job_counts      = array();
				$has_applied     = false;
				if ( is_array( $job_counts_rows ) ) {
					foreach ( $job_counts_rows as $jc ) {
						$job_counts[] = $jc['status'] . ': ' . (int) $jc['cnt'];
						if ( 'applied' === $jc['status'] && (int) $jc['cnt'] > 0 ) {
							$has_applied = true;
						}
					}
				}
				$wd = ! empty( $job_box['watchdog'] ) ? json_decode( (string) $job_box['watchdog'], true ) : null;
				?>
				<div class="brownie-box">
					<h3 style="margin-top:0;"><?php echo esc_html__( 'Job:', 'brownie' ) . ' ' . esc_html( $job_box['label'] ); ?> (<code><?php echo esc_html( $job_box['job_id'] ); ?></code>)</h3>
					<p>
						<strong><?php esc_html_e( 'AI:', 'brownie' ); ?></strong> <?php echo esc_html( $job_box['ai_name'] ); ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Status:', 'brownie' ); ?></strong> <?php echo esc_html( $job_box['status'] ); ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Created:', 'brownie' ); ?></strong> <?php echo brownie_time( (string) $job_box['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> &nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Finished:', 'brownie' ); ?></strong> <?php echo brownie_time( (string) ( $job_box['finished_at'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</p>
					<p><strong><?php esc_html_e( 'Counts:', 'brownie' ); ?></strong> <?php echo esc_html( ! empty( $job_counts ) ? implode( ', ', $job_counts ) : '-' ); ?></p>
					<?php if ( is_array( $wd ) ) : ?>
						<?php self::render_watchdog_box( $wd ); ?>
					<?php endif; ?>
					<?php if ( $has_applied ) : ?>
						<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Undo the whole job in reverse order?', 'brownie' ) ); ?>');">
							<?php wp_nonce_field( 'brownie_undo_job_' . $f_job ); ?>
							<input type="hidden" name="brownie_action" value="undo_job" />
							<input type="hidden" name="job_id" value="<?php echo esc_attr( $f_job ); ?>" />
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Undo whole job', 'brownie' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Job', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Tool', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Object', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Field', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Old Value', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'New Value', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'AI', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Time', 'brownie' ); ?></th>
						<th><?php esc_html_e( 'Undo', 'brownie' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="11"><?php esc_html_e( 'No log entries found.', 'brownie' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $r['id'] ); ?></td>
							<td>
								<?php if ( '' !== $r['job_id'] ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $r['job_id'] ) ) ); ?>"><code><?php echo esc_html( $r['job_id'] ); ?></code></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $r['tool'] ); ?></td>
							<td><?php echo esc_html( $r['object_type'] . '#' . $r['object_id'] ); ?></td>
							<td><?php echo esc_html( $r['field'] ); ?></td>
							<td><?php echo esc_html( self::short( (string) $r['old_value'] ) ); ?></td>
							<td><?php echo esc_html( self::short( (string) $r['new_value'] ) ); ?></td>
							<td><?php echo esc_html( $r['ai_name'] ); ?></td>
							<td><?php echo esc_html( $r['status'] ); ?></td>
							<td><?php echo brownie_time( (string) $r['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td>
								<?php if ( 'applied' === $r['status'] && 'undo' !== $r['tool'] && 'cache' !== $r['object_type'] ) : ?>
									<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Undo this change?', 'brownie' ) ); ?>');">
										<?php wp_nonce_field( 'brownie_undo_change_' . (int) $r['id'] ); ?>
										<input type="hidden" name="brownie_action" value="undo_change" />
										<input type="hidden" name="change_id" value="<?php echo esc_attr( (string) $r['id'] ); ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Undo', 'brownie' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $page,
								'total'   => $total_pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Multibyte-safe cut (plain substr can split a character and esc_html would then print nothing). */
	public static function short( string $val, int $len = 120 ): string {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $val, 'UTF-8' ) > $len ? mb_substr( $val, 0, $len, 'UTF-8' ) . '…' : $val;
		}
		return strlen( $val ) > $len ? wp_html_excerpt( $val, $len, '…' ) : $val;
	}
}

/* ===================== SECTION 11B: ADMIN — SEO, IMAGES, REDIRECTS SCREENS ===================== */

// v2: Parity admin screens for SEO, Images, and Redirects (C2, C3, C4).
class Brownie_Admin_Screens_B {

	public static function render_seo_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$allowed_types = Brownie_Adapters::allowed_post_types();
		$post_type     = isset( $_REQUEST['post_type'] ) && in_array( $_REQUEST['post_type'], $allowed_types, true ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : 'page';
		$only_issues   = ! empty( $_REQUEST['only_issues'] );
		$paged         = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;

		$save_summary = null;
		$heading_res  = null;

		if ( isset( $_POST['brownie_seo_submit'] ) ) {
			check_admin_referer( 'brownie_seo_save' );
			$mode    = sanitize_key( wp_unslash( $_POST['brownie_seo_submit'] ) );
			$dry_run = ( 'preview' === $mode );
			$rows    = isset( $_POST['seo'] ) && is_array( $_POST['seo'] ) ? wp_unslash( $_POST['seo'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();

			$changed_calls = array();
			foreach ( $rows as $pid => $fields ) {
				$pid = (int) $pid;
				if ( $pid <= 0 || ! is_array( $fields ) ) {
					continue;
				}
				$old_row = isset( $olds[ $pid ] ) && is_array( $olds[ $pid ] ) ? $olds[ $pid ] : array();
				$args    = array( 'post_id' => $pid );
				$exp     = array();
				$dirty   = false;
				foreach ( array( 'title', 'description', 'focus_keyword', 'robots', 'social_image' ) as $f ) {
					$nv = isset( $fields[ $f ] ) ? (string) $fields[ $f ] : '';
					$ov = isset( $old_row[ $f ] ) ? (string) $old_row[ $f ] : '';
					if ( $nv !== $ov ) {
						$args[ $f ] = $nv;
						$exp[ $f ]  = $ov;
						$dirty      = true;
					}
				}
				if ( $dirty ) {
					$args['expected_old'] = $exp;
					$changed_calls[]      = $args;
				}
			}

			if ( empty( $changed_calls ) ) {
				Brownie_Admin::set_notice( __( 'No SEO fields were modified.', 'brownie' ) );
			} elseif ( $dry_run ) {
				$preview_rows = array();
				foreach ( $changed_calls as $call_args ) {
					$res = Brownie_Core::run_tool( 'seo-update', $call_args, Brownie_Admin::manual_context( true ) );
					if ( ! empty( $res['ok'] ) && ! empty( $res['data']['changes'] ) ) {
						foreach ( $res['data']['changes'] as $c ) {
							$c['target_id'] = $call_args['post_id'];
							$preview_rows[] = $c;
						}
					} else {
						$preview_rows[] = array(
							'target_id' => $call_args['post_id'],
							'field'     => 'error',
							'old'       => '',
							'new'       => $res['error']['message'] ?? '',
							'status'    => 'error',
						);
					}
				}
				// v2.3.0: Preview-first. The "Apply now" form below the preview carries exactly these rows.
				$apply_hidden = array();
				foreach ( $changed_calls as $call_args ) {
					foreach ( $call_args as $f => $v ) {
						if ( 'post_id' === $f || 'expected_old' === $f ) {
							continue;
						}
						$apply_hidden['seo'][ $call_args['post_id'] ][ $f ]          = $v;
						$apply_hidden['expected_old'][ $call_args['post_id'] ][ $f ] = $call_args['expected_old'][ $f ] ?? '';
					}
				}
				$save_summary = array(
					'dry_run'      => true,
					'changes'      => $preview_rows,
					'apply_hidden' => $apply_hidden,
					'apply_count'  => count( $changed_calls ),
				);
			} else {
				$job_res = Brownie_Core::run_tool( 'job-start', array( 'label' => 'Manual SEO edit' ), Brownie_Admin::manual_context() );
				if ( empty( $job_res['ok'] ) ) {
					Brownie_Admin::set_notice( $job_res['error']['message'] ?? __( 'Failed to start job.', 'brownie' ) );
				} else {
					$job_id       = (string) $job_res['data']['job_id'];
					$applied_rows = array();
					foreach ( $changed_calls as $call_args ) {
						$res = Brownie_Core::run_tool( 'seo-update', $call_args, Brownie_Admin::manual_context( false, $job_id ) );
						if ( ! empty( $res['ok'] ) && ! empty( $res['data']['changes'] ) ) {
							foreach ( $res['data']['changes'] as $c ) {
								$c['target_id'] = $call_args['post_id'];
								$applied_rows[] = $c;
							}
						} else {
							$applied_rows[] = array(
								'target_id' => $call_args['post_id'],
								'field'     => 'error',
								'old'       => '',
								'new'       => $res['error']['message'] ?? '',
								'status'    => 'error',
							);
						}
					}
					$fin          = Brownie_Core::run_tool( 'job-finish', array( 'job_id' => $job_id ), Brownie_Admin::manual_context() );
					$save_summary = array(
						'dry_run'  => false,
						'job_id'   => $job_id,
						'changes'  => $applied_rows,
						'watchdog' => $fin['data']['watchdog'] ?? null,
					);
				}
			}
		}

		if ( isset( $_POST['brownie_heading_check'] ) ) {
			check_admin_referer( 'brownie_heading_check' );
			$heading_res = Brownie_Core::run_tool(
				'heading-check',
				array(
					'post_type' => $post_type,
					'page'      => $paged,
					'per_page'  => 20,
				),
				Brownie_Admin::manual_context()
			);
		}

		$list_res    = Brownie_Core::run_tool(
			'seo-list',
			array(
				'post_type'   => $post_type,
				'page'        => $paged,
				'per_page'    => 25,
				'only_issues' => $only_issues,
			),
			Brownie_Admin::manual_context()
		);
		$items       = ! empty( $list_res['ok'] ) ? ( $list_res['data']['items'] ?? array() ) : array();
		$total_pages = ! empty( $list_res['ok'] ) ? (int) ( $list_res['data']['total_pages'] ?? 1 ) : 1;
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="brownie-seo" />
				<input type="hidden" name="tab" value="seo" />
				<label><?php esc_html_e( 'Content type:', 'brownie' ); ?>
					<select name="post_type">
						<?php foreach ( $allowed_types as $pt ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>" <?php selected( $post_type, $pt ); ?>><?php echo esc_html( $pt ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<input type="checkbox" name="only_issues" value="1" <?php checked( $only_issues ); ?> />
					<?php esc_html_e( 'Only issues', 'brownie' ); ?>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
			</form>

			<form method="post" style="margin-bottom:10px;">
				<?php wp_nonce_field( 'brownie_heading_check' ); ?>
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />
				<button type="submit" name="brownie_heading_check" value="1" class="button button-secondary"><?php esc_html_e( 'Run Heading Check (H1)', 'brownie' ); ?></button>
			</form>

			<?php if ( null !== $heading_res ) : ?>
				<?php Brownie_Admin::render_result_box( $heading_res, __( 'Heading Check Results', 'brownie' ) ); ?>
			<?php endif; ?>

			<?php if ( is_array( $save_summary ) ) : ?>
				<div class="brownie-box">
					<h3 style="margin-top:0;">
						<?php echo $save_summary['dry_run'] ? esc_html__( 'SEO Preview', 'brownie' ) : esc_html__( 'SEO Changes Saved', 'brownie' ); ?>
					</h3>
					<?php if ( ! empty( $save_summary['job_id'] ) ) : ?>
						<p><strong><?php esc_html_e( 'Job:', 'brownie' ); ?></strong> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $save_summary['job_id'] ) ) ); ?>"><code><?php echo esc_html( $save_summary['job_id'] ); ?></code></a></p>
					<?php endif; ?>
					<?php Brownie_Admin::render_changes_table( $save_summary['changes'] ); ?>
					<?php if ( ! empty( $save_summary['watchdog'] ) ) : ?>
						<?php Brownie_Admin::render_watchdog_box( $save_summary['watchdog'] ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $save_summary['apply_hidden'] ) ) : ?>
						<?php
						$n_pages = (int) $save_summary['apply_count'];
						echo Brownie_Admin::apply_now_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
							'brownie_seo_save',
							'brownie_seo_submit',
							$save_summary['apply_hidden'],
							sprintf( /* translators: %d: number of pages */ _n( 'Apply these changes on %d page exactly as previewed. Later edits in the table below are not included.', 'Apply these changes on %d pages exactly as previewed. Later edits in the table below are not included.', $n_pages, 'brownie' ), $n_pages ),
							$n_pages > 1 ? sprintf( __( 'Save SEO changes on %d pages?', 'brownie' ), $n_pages ) : ''
						);
						?>
					<?php endif; ?>
					</div>
					<?php endif; ?>

					<form method="post" id="brownie-seo-form">
				<?php wp_nonce_field( 'brownie_seo_save' ); ?>
				<input type="hidden" name="post_type" value="<?php echo esc_attr( $post_type ); ?>" />
				<input type="hidden" name="only_issues" value="<?php echo $only_issues ? '1' : '0'; ?>" />
				<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />

				<p>
					<button type="submit" name="brownie_seo_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview changes', 'brownie' ); ?></button>
				</p>

				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:18%;"><?php esc_html_e( 'Page', 'brownie' ); ?></th>
							<th style="width:22%;"><?php esc_html_e( 'SEO Title (<=60)', 'brownie' ); ?></th>
							<th style="width:28%;"><?php esc_html_e( 'Meta Description (<=160)', 'brownie' ); ?></th>
							<th style="width:14%;"><?php esc_html_e( 'Focus Keyword', 'brownie' ); ?></th>
							<th style="width:10%;"><?php esc_html_e( 'Robots', 'brownie' ); ?></th>
							<th style="width:8%;"><?php esc_html_e( 'Issues', 'brownie' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No items found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<?php $pid = (int) $item['id']; ?>
							<tr data-brownie-row="<?php echo esc_attr( (string) $pid ); ?>">
								<td>
									<strong><?php echo esc_html( $item['title'] ); ?></strong><br />
									<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'brownie' ); ?></a> |
									<a href="<?php echo esc_url( (string) get_edit_post_link( $pid ) ); ?>"><?php esc_html_e( 'Edit', 'brownie' ); ?></a>
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][title]" value="<?php echo esc_attr( $item['seo_title'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][description]" value="<?php echo esc_attr( $item['description'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][focus_keyword]" value="<?php echo esc_attr( $item['focus_keyword'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][robots]" value="<?php echo esc_attr( $item['robots'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $pid ); ?>][social_image]" value="<?php echo esc_attr( $item['social_image'] ); ?>" />
									<input type="hidden" name="seo[<?php echo esc_attr( (string) $pid ); ?>][social_image]" value="<?php echo esc_attr( $item['social_image'] ); ?>" />
								</td>
								<td>
									<input type="text" class="widefat brownie-seo-input" data-limit="60" data-orig="<?php echo esc_attr( $item['seo_title'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][title]" value="<?php echo esc_attr( $item['seo_title'] ); ?>" />
									<div class="brownie-counter"></div>
								</td>
								<td>
									<textarea class="widefat brownie-seo-input" rows="2" data-limit="160" data-orig="<?php echo esc_attr( $item['description'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][description]"><?php echo esc_textarea( $item['description'] ); ?></textarea>
									<div class="brownie-counter"></div>
								</td>
								<td>
									<input type="text" class="widefat brownie-seo-input" data-orig="<?php echo esc_attr( $item['focus_keyword'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][focus_keyword]" value="<?php echo esc_attr( $item['focus_keyword'] ); ?>" />
								</td>
								<td>
									<select class="brownie-seo-input" data-orig="<?php echo esc_attr( $item['robots'] ); ?>" name="seo[<?php echo esc_attr( (string) $pid ); ?>][robots]">
										<option value="default" <?php selected( $item['robots'], 'default' ); ?>>default</option>
										<option value="index" <?php selected( $item['robots'], 'index' ); ?>>index</option>
										<option value="noindex" <?php selected( $item['robots'], 'noindex' ); ?>>noindex</option>
									</select>
								</td>
								<td>
									<?php echo ! empty( $item['issues'] ) ? esc_html( implode( ', ', $item['issues'] ) ) : '<span class="brownie-badge brownie-badge-ok">OK</span>'; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</form>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $total_pages ) ) ); ?>
				</div></div>
			<?php endif; ?>

			<script>
			(function(){
				function updateCounter(el){
					var limit = parseInt(el.getAttribute('data-limit') || '0', 10);
					if (!limit) return;
					var box = el.parentElement.querySelector('.brownie-counter');
					if (!box) return;
					var len = el.value.length;
					box.textContent = len + ' / ' + limit;
					box.className = 'brownie-counter ' + (len > limit ? 'brownie-cnt-bad' : (len > limit - 10 ? 'brownie-cnt-warn' : 'brownie-cnt-ok'));
				}
				document.querySelectorAll('.brownie-seo-input').forEach(function(el){
					updateCounter(el);
					el.addEventListener('input', function(){ updateCounter(el); });
				});
			})();
			</script>
		</div>
		<?php
	}

	// v2: C3 Images screen.
	public static function render_images_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$missing_alt = ! empty( $_REQUEST['missing_alt'] );
		$search      = isset( $_REQUEST['search'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['search'] ) ) : '';
		$paged       = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;

		$save_summary = null;
		$extra_res    = null;
		$extra_title  = '';

		if ( isset( $_POST['brownie_img_submit'] ) ) {
			check_admin_referer( 'brownie_images_save' );
			$mode    = sanitize_key( wp_unslash( $_POST['brownie_img_submit'] ) );
			$dry_run = ( 'preview' === $mode );
			$rows    = isset( $_POST['img'] ) && is_array( $_POST['img'] ) ? wp_unslash( $_POST['img'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();

			$changed_items = array();
			foreach ( $rows as $att_id => $fields ) {
				$att_id = (int) $att_id;
				if ( $att_id <= 0 || ! is_array( $fields ) ) {
					continue;
				}
				$old_row = isset( $olds[ $att_id ] ) && is_array( $olds[ $att_id ] ) ? $olds[ $att_id ] : array();
				$entry   = array( 'id' => $att_id );
				$exp     = array();
				$dirty   = false;
				foreach ( array( 'alt', 'title', 'caption' ) as $f ) {
					$nv = isset( $fields[ $f ] ) ? (string) $fields[ $f ] : '';
					$ov = isset( $old_row[ $f ] ) ? (string) $old_row[ $f ] : '';
					if ( $nv !== $ov ) {
						$entry[ $f ] = $nv;
						$exp[ $f ]   = $ov;
						$dirty       = true;
					}
				}
				if ( $dirty ) {
					$entry['expected_old'] = $exp;
					$changed_items[]       = $entry;
				}
			}

			if ( empty( $changed_items ) ) {
				Brownie_Admin::set_notice( __( 'No image fields were modified.', 'brownie' ) );
			} else {
				$chunks = array_chunk( $changed_items, 20 );
				if ( $dry_run ) {
					$flat = array();
					foreach ( $chunks as $chunk ) {
						$res = Brownie_Core::run_tool( 'images-update', array( 'images' => $chunk ), Brownie_Admin::manual_context( true ) );
						if ( ! empty( $res['ok'] ) && ! empty( $res['data']['results'] ) ) {
							foreach ( $res['data']['results'] as $r ) {
								foreach ( (array) ( $r['changes'] ?? array() ) as $c ) {
									$c['target_id'] = $r['id'] ?? '';
									$flat[]         = $c;
								}
							}
						}
					}
					// v2.3.0: Preview-first. The "Apply now" form below the preview carries exactly these items.
					$apply_hidden = array();
					foreach ( $changed_items as $entry ) {
						foreach ( $entry as $f => $v ) {
							if ( 'id' === $f || 'expected_old' === $f ) {
								continue;
							}
							$apply_hidden['img'][ $entry['id'] ][ $f ]          = $v;
							$apply_hidden['expected_old'][ $entry['id'] ][ $f ] = $entry['expected_old'][ $f ] ?? '';
						}
					}
					$save_summary = array(
						'dry_run'      => true,
						'changes'      => $flat,
						'apply_hidden' => $apply_hidden,
						'apply_count'  => count( $changed_items ),
					);
				} else {
					$job_res = Brownie_Core::run_tool( 'job-start', array( 'label' => 'Manual image edit' ), Brownie_Admin::manual_context() );
					if ( ! empty( $job_res['ok'] ) ) {
						$job_id = (string) $job_res['data']['job_id'];
						$flat   = array();
						foreach ( $chunks as $chunk ) {
							$res = Brownie_Core::run_tool( 'images-update', array( 'images' => $chunk ), Brownie_Admin::manual_context( false, $job_id ) );
							if ( ! empty( $res['ok'] ) && ! empty( $res['data']['results'] ) ) {
								foreach ( $res['data']['results'] as $r ) {
									foreach ( (array) ( $r['changes'] ?? array() ) as $c ) {
										$c['target_id'] = $r['id'] ?? '';
										$flat[]         = $c;
									}
								}
							}
						}
						$fin          = Brownie_Core::run_tool( 'job-finish', array( 'job_id' => $job_id ), Brownie_Admin::manual_context() );
						$save_summary = array(
							'dry_run'  => false,
							'job_id'   => $job_id,
							'changes'  => $flat,
							'watchdog' => $fin['data']['watchdog'] ?? null,
						);
					}
				}
			}
		}

		if ( isset( $_POST['brownie_img_check'] ) ) {
			check_admin_referer( 'brownie_images_check' );
			$which = sanitize_key( wp_unslash( $_POST['brownie_img_check'] ) );
			if ( 'oversized' === $which ) {
				$extra_title = __( 'Oversized Images', 'brownie' );
				$extra_res   = Brownie_Core::run_tool( 'oversized-images', array(), Brownie_Admin::manual_context() );
			} elseif ( 'unused' === $which ) {
				$extra_title = __( 'Probably Unused Images', 'brownie' );
				$extra_res   = Brownie_Core::run_tool( 'unused-images', array(), Brownie_Admin::manual_context() );
			}
		}

		$list_res    = Brownie_Core::run_tool(
			'images-list',
			array(
				'missing_alt' => $missing_alt,
				'search'      => $search,
				'page'        => $paged,
				'per_page'    => 25,
			),
			Brownie_Admin::manual_context()
		);
		$items       = ! empty( $list_res['ok'] ) ? ( $list_res['data']['items'] ?? array() ) : array();
		$total_pages = ! empty( $list_res['ok'] ) ? (int) ( $list_res['data']['total_pages'] ?? 1 ) : 1;
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="brownie-seo" />
				<input type="hidden" name="tab" value="images" />
				<input type="text" name="search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search images...', 'brownie' ); ?>" />
				<label>
					<input type="checkbox" name="missing_alt" value="1" <?php checked( $missing_alt ); ?> />
					<?php esc_html_e( 'Missing alt text only', 'brownie' ); ?>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'brownie' ); ?></button>
			</form>

			<form method="post" style="margin-bottom:12px;">
				<?php wp_nonce_field( 'brownie_images_check' ); ?>
				<button type="submit" name="brownie_img_check" value="oversized" class="button button-secondary"><?php esc_html_e( 'Find oversized images', 'brownie' ); ?></button>
				<button type="submit" name="brownie_img_check" value="unused" class="button button-secondary"><?php esc_html_e( 'Find unused images', 'brownie' ); ?></button>
			</form>

			<?php if ( null !== $extra_res ) : ?>
				<?php Brownie_Admin::render_result_box( $extra_res, $extra_title ); ?>
			<?php endif; ?>

			<?php if ( is_array( $save_summary ) ) : ?>
				<div class="brownie-box">
					<h3 style="margin-top:0;"><?php echo $save_summary['dry_run'] ? esc_html__( 'Image Changes Preview', 'brownie' ) : esc_html__( 'Image Changes Saved', 'brownie' ); ?></h3>
					<?php if ( ! empty( $save_summary['job_id'] ) ) : ?>
						<p><strong><?php esc_html_e( 'Job:', 'brownie' ); ?></strong> <a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-log&tab=changes&job_id=' . rawurlencode( $save_summary['job_id'] ) ) ); ?>"><code><?php echo esc_html( $save_summary['job_id'] ); ?></code></a></p>
					<?php endif; ?>
					<?php Brownie_Admin::render_changes_table( $save_summary['changes'] ); ?>
					<?php if ( ! empty( $save_summary['watchdog'] ) ) : ?>
						<?php Brownie_Admin::render_watchdog_box( $save_summary['watchdog'] ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $save_summary['apply_hidden'] ) ) : ?>
						<?php
						$n_imgs = (int) $save_summary['apply_count'];
						echo Brownie_Admin::apply_now_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside the helper.
							'brownie_images_save',
							'brownie_img_submit',
							$save_summary['apply_hidden'],
							sprintf( /* translators: %d: number of images */ _n( 'Apply these changes on %d image exactly as previewed. Later edits in the table below are not included.', 'Apply these changes on %d images exactly as previewed. Later edits in the table below are not included.', $n_imgs, 'brownie' ), $n_imgs ),
							$n_imgs > 1 ? sprintf( __( 'Save changes for %d images?', 'brownie' ), $n_imgs ) : ''
						);
						?>
					<?php endif; ?>
					</div>
					<?php endif; ?>

					<form method="post">
						<?php wp_nonce_field( 'brownie_images_save' ); ?>
						<p>
							<button type="submit" name="brownie_img_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview changes', 'brownie' ); ?></button>
				</p>

				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:90px;"><?php esc_html_e( 'Image', 'brownie' ); ?></th>
							<th style="width:18%;"><?php esc_html_e( 'File', 'brownie' ); ?></th>
							<th style="width:24%;"><?php esc_html_e( 'Alt Text', 'brownie' ); ?></th>
							<th style="width:22%;"><?php esc_html_e( 'Title', 'brownie' ); ?></th>
							<th><?php esc_html_e( 'Caption', 'brownie' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No images found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $img ) : ?>
							<?php
							$aid   = (int) $img['id'];
							$thumb = wp_get_attachment_image_url( $aid, 'thumbnail' );
							?>
							<tr data-brownie-img-row="<?php echo esc_attr( (string) $aid ); ?>">
								<td>
									<?php if ( $thumb ) : ?>
										<img src="<?php echo esc_url( $thumb ); ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:3px;" />
									<?php endif; ?>
								</td>
								<td>
									<strong>#<?php echo esc_html( (string) $aid ); ?></strong> <?php echo esc_html( $img['file_name'] ); ?><br />
									<?php if ( ! empty( $img['parent_title'] ) ) : ?>
										<span class="description"><?php echo esc_html( $img['parent_title'] ); ?></span>
									<?php endif; ?>
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][alt]" value="<?php echo esc_attr( $img['alt'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][title]" value="<?php echo esc_attr( $img['title'] ); ?>" />
									<input type="hidden" name="expected_old[<?php echo esc_attr( (string) $aid ); ?>][caption]" value="<?php echo esc_attr( $img['caption'] ); ?>" />
								</td>
								<td><input type="text" class="widefat brownie-img-input" data-orig="<?php echo esc_attr( $img['alt'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][alt]" value="<?php echo esc_attr( $img['alt'] ); ?>" /></td>
								<td><input type="text" class="widefat brownie-img-input" data-orig="<?php echo esc_attr( $img['title'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][title]" value="<?php echo esc_attr( $img['title'] ); ?>" /></td>
								<td><textarea class="widefat brownie-img-input" rows="2" data-orig="<?php echo esc_attr( $img['caption'] ); ?>" name="img[<?php echo esc_attr( (string) $aid ); ?>][caption]"><?php echo esc_textarea( $img['caption'] ); ?></textarea></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</form>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $total_pages ) ) ); ?>
				</div></div>
			<?php endif; ?>

		</div>
		<?php
	}

	// v2: C4 Redirects + 404 screen.
	public static function render_redirects_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$status_filter = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : 'all';
		$paged         = isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;
		$action_res    = null;
		$redir_preview_args = array();

		if ( isset( $_POST['brownie_redir_create'] ) ) {
			check_admin_referer( 'brownie_redir_create' );
			$dry_run    = ( 'preview' === sanitize_key( wp_unslash( $_POST['brownie_redir_create'] ) ) );
			$args       = array(
				// v2-fix: clean_text keeps %C3%A9-style characters (sanitize_text_field strips them).
				'source'      => isset( $_POST['source'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_POST['source'] ) ) : '',
				'destination' => isset( $_POST['destination'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_POST['destination'] ) ) : '',
				'type'        => isset( $_POST['type'] ) ? (int) $_POST['type'] : 301,
				'comparison'  => isset( $_POST['comparison'] ) ? sanitize_key( wp_unslash( $_POST['comparison'] ) ) : 'exact',
			);
			$action_res = Brownie_Core::run_tool( 'redirect-create', $args, Brownie_Admin::manual_context( $dry_run ) );
			if ( $dry_run ) {
				$redir_preview_args = $args; // v2.3.0: Preview-first. "Apply now" carries exactly these values.
			}
		} elseif ( isset( $_POST['brownie_redir_toggle'] ) && isset( $_POST['redirect_id'] ) && isset( $_POST['new_status'] ) ) {
			$rid = (int) $_POST['redirect_id'];
			check_admin_referer( 'brownie_redir_toggle_' . $rid );
			$ns         = sanitize_key( wp_unslash( $_POST['new_status'] ) );
			$action_res = Brownie_Core::run_tool(
				'redirect-set-status',
				array(
					'id'     => $rid,
					'status' => $ns,
				),
				Brownie_Admin::manual_context()
			);
		}

		$list_res = Brownie_Core::run_tool(
			'redirects-list',
			array(
				'status'   => in_array( $status_filter, array( 'all', 'active', 'inactive' ), true ) ? $status_filter : 'all',
				'page'     => $paged,
				'per_page' => 25,
			),
			Brownie_Admin::manual_context()
		);
		$nf_res   = Brownie_Core::run_tool( 'not-found-list', array( 'page' => 1, 'per_page' => 25 ), Brownie_Admin::manual_context() );
		?>
		<div class="brownie-tab-body">

			<?php if ( null !== $action_res ) : ?>
				<?php
				$redir_apply = '';
				if ( ! empty( $redir_preview_args ) && ! empty( $action_res['ok'] ) ) {
					$redir_apply = Brownie_Admin::apply_now_form( 'brownie_redir_create', 'brownie_redir_create', $redir_preview_args, __( 'Apply this redirect exactly as previewed.', 'brownie' ) );
				}
				Brownie_Admin::render_result_box( $action_res, __( 'Redirect Action Result', 'brownie' ), $redir_apply );
				?>
			<?php endif; ?>

			<div class="brownie-box" id="brownie-add-redirect-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Add Redirect', 'brownie' ); ?></h3>
				<form method="post">
					<?php wp_nonce_field( 'brownie_redir_create' ); ?>
					<table class="form-table">
						<tr>
							<th><label for="br_source"><?php esc_html_e( 'Source URL / Path', 'brownie' ); ?></label></th>
							<td><input type="text" id="br_source" name="source" class="regular-text" required placeholder="old-page/" /></td>
						</tr>
						<tr>
							<th><label for="br_dest"><?php esc_html_e( 'Destination URL / Path', 'brownie' ); ?></label></th>
							<td><input type="text" id="br_dest" name="destination" class="regular-text" required placeholder="/new-page/" /></td>
						</tr>
						<tr>
							<th><label for="br_type"><?php esc_html_e( 'HTTP Type', 'brownie' ); ?></label></th>
							<td>
								<select id="br_type" name="type">
									<option value="301">301</option>
									<option value="302">302</option>
									<option value="307">307</option>
								</select>
								<select name="comparison">
									<option value="exact">exact</option>
									<option value="contains">contains</option>
									<option value="start">start</option>
									<option value="end">end</option>
								</select>
							</td>
						</tr>
					</table>
					<p>
						<button type="submit" name="brownie_redir_create" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					</p>
				</form>
			</div>

			<h3><?php esc_html_e( 'Configured Redirects', 'brownie' ); ?></h3>
			<?php if ( empty( $list_res['ok'] ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $list_res['error']['message'] ?? '' ); ?></p></div>
			<?php else : ?>
				<form method="get" style="margin-bottom:10px;">
					<input type="hidden" name="page" value="brownie-seo" />
					<input type="hidden" name="tab" value="redirects" />
					<select name="status" onchange="this.form.submit()">
						<option value="all" <?php selected( $status_filter, 'all' ); ?>><?php esc_html_e( 'All', 'brownie' ); ?></option>
						<option value="active" <?php selected( $status_filter, 'active' ); ?>><?php esc_html_e( 'Active', 'brownie' ); ?></option>
						<option value="inactive" <?php selected( $status_filter, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'brownie' ); ?></option>
					</select>
				</form>
				<table class="widefat striped">
					<thead><tr><th>ID</th><th><?php esc_html_e( 'Source(s)', 'brownie' ); ?></th><th><?php esc_html_e( 'Destination', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Hits', 'brownie' ); ?></th><th><?php esc_html_e( 'Status', 'brownie' ); ?></th><th><?php esc_html_e( 'Toggle', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $list_res['data']['items'] ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No redirects found.', 'brownie' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $list_res['data']['items'] as $r ) : ?>
							<?php
							$rid     = (int) $r['id'];
							$is_act  = ( 'active' === $r['status'] );
							$next_st = $is_act ? 'inactive' : 'active';
							$srcs    = array();
							foreach ( (array) $r['sources'] as $s ) {
								if ( is_array( $s ) && isset( $s['pattern'] ) ) {
									$srcs[] = $s['pattern'] . ' (' . ( $s['comparison'] ?? 'exact' ) . ')';
								}
							}
							?>
							<tr>
								<td><?php echo esc_html( (string) $rid ); ?></td>
								<td><code><?php echo esc_html( implode( ', ', $srcs ) ); ?></code></td>
								<td><code><?php echo esc_html( $r['destination'] ); ?></code></td>
								<td><?php echo esc_html( (string) $r['type'] ); ?></td>
								<td><?php echo esc_html( (string) $r['hits'] ); ?></td>
								<td><span class="brownie-badge <?php echo $is_act ? 'brownie-badge-ok' : 'brownie-badge-paused'; ?>"><?php echo esc_html( $r['status'] ); ?></span></td>
								<td>
									<form method="post" style="display:inline;">
										<?php wp_nonce_field( 'brownie_redir_toggle_' . $rid ); ?>
										<input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $rid ); ?>" />
										<input type="hidden" name="new_status" value="<?php echo esc_attr( $next_st ); ?>" />
										<button type="submit" name="brownie_redir_toggle" value="1" class="button button-small">
											<?php echo $is_act ? esc_html__( 'Switch off', 'brownie' ) : esc_html__( 'Switch on', 'brownie' ); ?>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h3 style="margin-top:24px;"><?php esc_html_e( '404 Not Found Log', 'brownie' ); ?>
				<?php if ( ! empty( $nf_res['data']['source'] ) ) : ?>
					<small style="font-weight:normal;">(<?php echo esc_html( $nf_res['data']['source'] ); ?>)</small>
				<?php endif; ?>
			</h3>
			<?php if ( ! empty( $nf_res['data']['hint'] ) ) : ?>
				<p class="description"><?php echo esc_html( $nf_res['data']['hint'] ); ?></p>
			<?php endif; ?>
			<?php $nf_items = ! empty( $nf_res['ok'] ) ? ( $nf_res['data']['items'] ?? array() ) : array(); ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'URI', 'brownie' ); ?></th><th><?php esc_html_e( 'Hits', 'brownie' ); ?></th><th><?php esc_html_e( 'Last Seen', 'brownie' ); ?></th><th><?php esc_html_e( 'Referer', 'brownie' ); ?></th><th><?php esc_html_e( 'Action', 'brownie' ); ?></th></tr></thead>
				<tbody>
				<?php if ( empty( $nf_items ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No 404 entries logged.', 'brownie' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $nf_items as $nf ) : ?>
						<tr>
							<td><code><?php echo esc_html( $nf['uri'] ); ?></code></td>
							<td><?php echo esc_html( (string) $nf['hits'] ); ?></td>
							<td><?php echo brownie_time( (string) $nf['last_seen'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo esc_html( Brownie_Admin::short( (string) $nf['referer'], 80 ) ); ?></td>
							<td>
								<button type="button" class="button button-small" onclick="browniePrefillRedirect(<?php echo esc_attr( wp_json_encode( (string) $nf['uri'] ) ); ?>)">
									<?php esc_html_e( 'Create redirect', 'brownie' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>

			<script>
			function browniePrefillRedirect(uri){
				var inp = document.getElementById('br_source');
				if (inp) {
					inp.value = uri;
					inp.focus();
					document.getElementById('brownie-add-redirect-box').scrollIntoView({behavior:'smooth'});
				}
			}
			</script>
		</div>
		<?php
	}
}


/* ===================== SECTION 11C: ADMIN — HEALTH, REPORTS, BUSINESS INFO, CONNECT AI SCREENS ===================== */

// v2: Parity admin screens for Health, Reports, Business info, and Connect AI (C5, C6, C7, C8).
class Brownie_Admin_Screens_C {

	public static function render_health_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}

		$checks = array(
			'site-profile'         => array( 'label' => __( 'Site Profile', 'brownie' ), 'args' => array() ),
			'health-report'        => array( 'label' => __( 'Health Report', 'brownie' ), 'args' => array() ),
			'security-check'       => array( 'label' => __( 'Security Check', 'brownie' ), 'args' => array() ),
			'php-errors'           => array( 'label' => __( 'PHP Errors', 'brownie' ), 'args' => array( 'limit' => 20, 'types' => 'all' ) ),
			'sitemap-robots-check' => array( 'label' => __( 'Sitemap & Robots', 'brownie' ), 'args' => array() ),
			'broken-links'         => array( 'label' => __( 'Broken Links', 'brownie' ), 'args' => array( 'page' => 1, 'per_page' => 20 ) ),
			'orphan-pages'         => array( 'label' => __( 'Orphan Pages', 'brownie' ), 'args' => array( 'refresh' => true ) ),
		);

		if ( isset( $_POST['brownie_run_health_check'] ) ) {
			$cid = sanitize_key( wp_unslash( $_POST['brownie_run_health_check'] ) );
			if ( isset( $checks[ $cid ] ) ) {
				check_admin_referer( 'brownie_health_' . $cid );
				$args = $checks[ $cid ]['args'];
				if ( 'broken-links' === $cid && ! empty( $_POST['include_external'] ) ) {
					$args['include_external'] = true;
				}
				$res = Brownie_Core::run_tool( $cid, $args, Brownie_Admin::manual_context() );
				set_transient(
					'brownie_health_cache_' . $cid,
					array(
						'time'   => gmdate( 'Y-m-d H:i:s' ),
						'result' => $res,
					),
					HOUR_IN_SECONDS
				);
			}
		}
		?>
		<div class="brownie-tab-body">

			<div class="brownie-cards">
			<?php foreach ( $checks as $cid => $meta ) : ?>
				<?php
				$tool = Brownie_Registry::get_tool( $cid );
				if ( ! $tool || ! current_user_can( $tool['capability'] ) ) {
					continue;
				}
				$avail = Brownie_Registry::check_availability( $cid );
				?>
				<div class="brownie-card">
					<h3><?php echo esc_html( $meta['label'] ); ?></h3>
					<p class="description"><?php echo esc_html( $tool['description'] ); ?></p>
					<?php if ( ! $avail['available'] ) : ?>
						<p><span class="brownie-badge brownie-badge-off"><?php echo esc_html( $avail['message'] ); ?></span></p>
					<?php else : ?>
						<form method="post" style="margin-top:8px;">
							<?php wp_nonce_field( 'brownie_health_' . $cid ); ?>
							<?php if ( 'broken-links' === $cid ) : ?>
								<label style="display:block; margin-bottom:6px;">
									<input type="checkbox" name="include_external" value="1" />
									<?php esc_html_e( 'Include external links', 'brownie' ); ?>
								</label>
							<?php endif; ?>
							<button type="submit" name="brownie_run_health_check" value="<?php echo esc_attr( $cid ); ?>" class="button button-primary">
								<?php esc_html_e( 'Run check', 'brownie' ); ?>
							</button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			</div>

			<?php foreach ( $checks as $cid => $meta ) : ?>
				<?php
				$tool = Brownie_Registry::get_tool( $cid );
				if ( ! $tool || ! current_user_can( $tool['capability'] ) ) {
					continue;
				}
				$cached = get_transient( 'brownie_health_cache_' . $cid );
				if ( ! is_array( $cached ) || empty( $cached['result'] ) ) {
					continue;
				}
				$res  = $cached['result'];
				$time = (string) ( $cached['time'] ?? '' );
				?>
				<div class="brownie-box">
					<h3 style="margin-top:0;">
						<?php echo esc_html( $meta['label'] ); ?>
						<small style="font-weight:normal; color:#646970;">(<?php echo brownie_time( $time ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>)</small>
					</h3>
					<?php self::render_health_result( $cid, $res ); ?>
					<details style="margin-top:8px;"><summary style="cursor:pointer;"><?php esc_html_e( 'Raw JSON', 'brownie' ); ?></summary>
						<pre class="brownie-pre"><?php echo esc_html( (string) wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
					</details>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function render_health_result( string $cid, array $res ): void {
		if ( empty( $res['ok'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $res['error']['message'] ?? '' ) . '</p></div>';
			return;
		}
		$d = $res['data'];

		if ( 'security-check' === $cid ) {
			$flags = (array) ( $d['flags'] ?? array() );
			if ( empty( $flags ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No security flags found.', 'brownie' ) . '</span></p>';
				return;
			}
			echo '<table class="widefat striped"><thead><tr><th>Severity</th><th>Issue</th><th>Details</th><th>Fix</th></tr></thead><tbody>';
			foreach ( $flags as $f ) {
				$sev   = (string) ( $f['severity'] ?? 'low' );
				$badge = 'high' === $sev ? 'brownie-badge-off' : ( 'medium' === $sev ? 'brownie-badge-warn' : 'brownie-badge-paused' );
				echo '<tr><td><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( strtoupper( $sev ) ) . '</span></td>';
				echo '<td><strong>' . esc_html( $f['title'] ?? '' ) . '</strong></td>';
				echo '<td><code>' . esc_html( $f['details'] ?? '' ) . '</code></td>';
				echo '<td>' . esc_html( $f['fix'] ?? '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			return;
		}

		if ( 'health-report' === $cid ) {
			$issues = (array) ( $d['site_health_issues'] ?? array() );
			echo '<p><strong>WP:</strong> ' . esc_html( (string) ( $d['wp_version'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>PHP:</strong> ' . esc_html( (string) ( $d['php_version'] ?? '' ) ) . ' &nbsp;|&nbsp; <strong>Active plugins:</strong> ' . esc_html( (string) ( $d['plugins_active'] ?? 0 ) ) . '</p>';
			if ( empty( $issues ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No direct Site Health issues.', 'brownie' ) . '</span></p>';
			} else {
				echo '<ul>';
				foreach ( $issues as $iss ) {
					$badge = ( 'critical' === ( $iss['status'] ?? '' ) ) ? 'brownie-badge-off' : 'brownie-badge-warn';
					echo '<li style="margin-bottom:4px;"><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( (string) ( $iss['status'] ?? '' ) ) . '</span> ' . esc_html( (string) ( $iss['label'] ?? '' ) ) . '</li>';
				}
				echo '</ul>';
			}
			return;
		}

		if ( 'php-errors' === $cid ) {
			if ( empty( $d['found'] ) ) {
				echo '<p class="description">' . esc_html( (string) ( $d['hint'] ?? __( 'No error log found.', 'brownie' ) ) ) . '</p>';
				return;
			}
			$entries = (array) ( $d['entries'] ?? array() );
			if ( empty( $entries ) ) {
				echo '<p><span class="brownie-badge brownie-badge-ok">' . esc_html__( 'No PHP errors in recent log.', 'brownie' ) . '</span></p>';
				return;
			}
			echo '<table class="widefat striped"><thead><tr><th>Type</th><th>Count</th><th>Last Seen</th><th>Message</th></tr></thead><tbody>';
			foreach ( $entries as $e ) {
				$badge = ( 'fatal' === ( $e['type'] ?? '' ) ) ? 'brownie-badge-off' : ( 'warning' === ( $e['type'] ?? '' ) ? 'brownie-badge-warn' : 'brownie-badge-paused' );
				echo '<tr><td><span class="brownie-badge ' . esc_attr( $badge ) . '">' . esc_html( (string) ( $e['type'] ?? '' ) ) . '</span></td>';
				echo '<td>' . esc_html( (string) ( $e['count'] ?? 1 ) ) . '</td>';
				echo '<td>' . brownie_time( (string) ( $e['last_seen'] ?? '' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td><code>' . esc_html( (string) ( $e['message'] ?? '' ) ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
			return;
		}

		if ( 'sitemap-robots-check' === $cid ) {
			echo '<p>';
			if ( ! empty( $d['search_engines_blocked'] ) ) {
				echo '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'Search engines discouraged (blog_public=0)', 'brownie' ) . '</span> ';
			}
			if ( ! empty( $d['disallow_all'] ) ) {
				echo '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'robots.txt has Disallow: /', 'brownie' ) . '</span> ';
			}
			if ( empty( $d['search_engines_blocked'] ) && empty( $d['disallow_all'] ) ) {
				echo '<span class="brownie-badge brownie-badge-ok">' . esc_html__( 'Indexing allowed', 'brownie' ) . '</span>';
			}
			echo '</p>';
			echo '<p><strong>robots.txt:</strong> HTTP ' . esc_html( (string) ( $d['robots']['http_code'] ?? 0 ) ) . ' (' . esc_html( (string) ( $d['robots']['size'] ?? 0 ) ) . ' bytes)</p>';
			echo '<p><strong>Sitemap (' . esc_html( (string) ( $d['sitemap']['source'] ?? '' ) ) . '):</strong> HTTP ' . esc_html( (string) ( $d['sitemap']['http_code'] ?? 0 ) ) . ', ' . esc_html( (string) ( $d['sitemap']['sitemap_count'] ?? 0 ) ) . ' sitemaps, ' . esc_html( (string) ( $d['sitemap']['url_count'] ?? 0 ) ) . ' URLs</p>';
			return;
		}

		Brownie_Admin::render_result_box( $res );
	}

	// v2: C6 Monthly Reports screen.
	public static function render_reports_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$def   = ( new DateTimeImmutable( 'first day of last month', $tz ) )->format( 'Y-m' );
		$month = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : $def;

		$res     = Brownie_Core::run_tool( 'report-data', array( 'month' => $month ), Brownie_Admin::manual_context() );
		$csv_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'brownie_export_csv',
					'month'  => $month,
				),
				admin_url( 'admin-post.php' )
			),
			'brownie_export_csv'
		);
		?>
		<div class="brownie-tab-body">
			<form method="get" class="brownie-box brownie-no-print" style="display:flex; gap:10px; align-items:center;">
				<input type="hidden" name="page" value="brownie-log" />
				<input type="hidden" name="tab" value="reports" />
				<label for="br_month"><strong><?php esc_html_e( 'Month:', 'brownie' ); ?></strong></label>
				<input type="month" id="br_month" name="month" value="<?php echo esc_attr( $month ); ?>" />
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Load Report', 'brownie' ); ?></button>
				<button type="button" class="button" onclick="window.print();"><?php esc_html_e( 'Print', 'brownie' ); ?></button>
				<a class="button button-secondary" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download CSV', 'brownie' ); ?></a>
			</form>

			<?php if ( empty( $res['ok'] ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $res['error']['message'] ?? '' ); ?></p></div>
			<?php else : ?>
				<?php $d = $res['data']; ?>
				<div class="brownie-box">
					<h2 style="margin-top:0;"><?php echo esc_html( sprintf( __( 'Site Report — %s', 'brownie' ), $d['month'] ) ); ?></h2>
					<div class="brownie-cards">
						<div class="brownie-card"><h3><?php esc_html_e( 'Activity', 'brownie' ); ?></h3>
							<p>
								<strong><?php esc_html_e( 'Pages touched:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['pages_touched_cnt'] ); ?><br />
								<strong><?php esc_html_e( 'SEO fields filled:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['seo_fields_filled'] ); ?><br />
								<strong><?php esc_html_e( 'Alt texts added:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['alts_added'] ); ?><br />
								<strong><?php esc_html_e( 'Redirects created / switched:', 'brownie' ); ?></strong> <?php echo esc_html( $d['redirects_created'] . ' / ' . $d['redirects_switched'] ); ?><br />
								<strong><?php esc_html_e( 'Undos:', 'brownie' ); ?></strong> <?php echo esc_html( (string) $d['undos'] ); ?>
							</p>
						</div>
						<div class="brownie-card"><h3><?php esc_html_e( 'Current Snapshot', 'brownie' ); ?></h3>
							<p>
								<strong><?php esc_html_e( 'Site Health issues:', 'brownie' ); ?></strong> <?php echo esc_html( (string) ( $d['snapshot']['site_health_issues'] ?? 0 ) ); ?><br />
								<strong><?php esc_html_e( 'Images missing alt:', 'brownie' ); ?></strong> <?php echo esc_html( (string) ( $d['snapshot']['images_missing_alt'] ?? 0 ) ); ?><br />
								<?php foreach ( (array) ( $d['snapshot']['seo_issues_by_type'] ?? array() ) as $pt => $cnt ) : ?>
									<strong><?php echo esc_html( ucfirst( $pt ) . ' SEO issues:' ); ?></strong> <?php echo esc_html( (string) $cnt ); ?><br />
								<?php endforeach; ?>
							</p>
						</div>
					</div>

					<h3><?php esc_html_e( 'Changes by Tool & Status', 'brownie' ); ?></h3>
					<table class="widefat striped" style="max-width:600px;">
						<thead><tr><th><?php esc_html_e( 'Tool', 'brownie' ); ?></th><th><?php esc_html_e( 'Status', 'brownie' ); ?></th><th><?php esc_html_e( 'Count', 'brownie' ); ?></th></tr></thead>
						<tbody>
						<?php if ( empty( $d['changes_by_tool'] ) ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'No activity in this month.', 'brownie' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $d['changes_by_tool'] as $row ) : ?>
								<tr><td><code><?php echo esc_html( $row['tool'] ); ?></code></td><td><?php echo esc_html( $row['status'] ); ?></td><td><?php echo esc_html( (string) $row['cnt'] ); ?></td></tr>
							<?php endforeach; ?>
						<?php endif; ?>
						</tbody>
					</table>

					<?php if ( ! empty( $d['jobs'] ) ) : ?>
						<h3><?php esc_html_e( 'Jobs', 'brownie' ); ?></h3>
						<table class="widefat striped">
							<thead><tr><th>Job</th><th>Label</th><th>AI</th><th>Status</th><th>Changes</th><th>Watchdog</th><th>Created</th></tr></thead>
							<tbody>
							<?php foreach ( $d['jobs'] as $j ) : ?>
								<tr>
									<td><code><?php echo esc_html( $j['job_id'] ); ?></code></td>
									<td><?php echo esc_html( $j['label'] ); ?></td>
									<td><?php echo esc_html( $j['ai_name'] ); ?></td>
									<td><?php echo esc_html( $j['status'] ); ?></td>
									<td><?php echo esc_html( (string) $j['change_count'] ); ?></td>
									<td><?php echo esc_html( $j['watchdog'] ); ?></td>
									<td><?php echo brownie_time( (string) $j['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>

					<?php if ( ! empty( $d['incidents'] ) ) : ?>
						<h3><?php esc_html_e( 'Incidents', 'brownie' ); ?></h3>
						<ul>
						<?php foreach ( $d['incidents'] as $inc ) : ?>
							<li><?php echo brownie_time( (string) $inc['time'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> — <strong><?php echo esc_html( $inc['type'] ); ?></strong>: <?php echo esc_html( $inc['message'] ); ?></li>
						<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	// v2: C7 Business info screen.
	public static function render_business_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$action_res = null;
		$biz_apply  = array();

		if ( isset( $_POST['brownie_biz_submit'] ) ) {
			check_admin_referer( 'brownie_biz_save' );
			$dry_run = ( 'preview' === sanitize_key( wp_unslash( $_POST['brownie_biz_submit'] ) ) );
			$posted  = isset( $_POST['biz'] ) && is_array( $_POST['biz'] ) ? wp_unslash( $_POST['biz'] ) : array();
			$olds    = isset( $_POST['expected_old'] ) && is_array( $_POST['expected_old'] ) ? wp_unslash( $_POST['expected_old'] ) : array();
			$args    = array();
			$exp     = array();

			foreach ( Brownie_Adapters::business_fields() as $f ) {
				$nv = isset( $posted[ $f ] ) ? (string) $posted[ $f ] : '';
				$ov = isset( $olds[ $f ] ) ? (string) $olds[ $f ] : '';
				if ( $nv !== $ov ) {
					$args[ $f ] = $nv;
					$exp[ $f ]  = $ov;
				}
			}
			if ( empty( $args ) ) {
				Brownie_Admin::set_notice( __( 'No business info fields were changed.', 'brownie' ) );
			} else {
				$args['expected_old'] = $exp;
				$action_res           = Brownie_Core::run_tool( 'business-info-update', $args, Brownie_Admin::manual_context( $dry_run ) );
				if ( $dry_run && ! empty( $action_res['ok'] ) ) {
					// v2.3.0: Preview-first. "Apply now" carries exactly the previewed fields.
					foreach ( $exp as $f => $ov ) {
						$biz_apply['biz'][ $f ]          = $args[ $f ];
						$biz_apply['expected_old'][ $f ] = $ov;
					}
				}
			}
		}

		$get_res = Brownie_Core::run_tool( 'business-info-get', array(), Brownie_Admin::manual_context() );
		$fields  = ! empty( $get_res['ok'] ) ? ( $get_res['data']['fields'] ?? array() ) : Brownie_Adapters::get_business_info();
		$labels  = array(
			'name'          => __( 'Business Name', 'brownie' ),
			'phone'         => __( 'Phone', 'brownie' ),
			'email'         => __( 'Email', 'brownie' ),
			'address_line1' => __( 'Address Line 1', 'brownie' ),
			'address_line2' => __( 'Address Line 2', 'brownie' ),
			'city'          => __( 'City', 'brownie' ),
			'region'        => __( 'State / Region', 'brownie' ),
			'postal_code'   => __( 'Postal Code', 'brownie' ),
			'country'       => __( 'Country', 'brownie' ),
			'hours'         => __( 'Opening Hours', 'brownie' ),
			'website'       => __( 'Website URL', 'brownie' ),
			'facebook'      => __( 'Facebook URL', 'brownie' ),
			'instagram'     => __( 'Instagram URL', 'brownie' ),
			'tiktok'        => __( 'TikTok URL', 'brownie' ),
			'youtube'       => __( 'YouTube URL', 'brownie' ),
			'linkedin'      => __( 'LinkedIn URL', 'brownie' ),
		);
		?>
		<div class="brownie-tab-body">

			<?php if ( null !== $action_res ) : ?>
				<?php
				$biz_apply_html = '';
				if ( ! empty( $biz_apply ) ) {
					$biz_apply_html = Brownie_Admin::apply_now_form( 'brownie_biz_save', 'brownie_biz_submit', $biz_apply, __( 'Apply these changes exactly as previewed.', 'brownie' ) );
				}
				Brownie_Admin::render_result_box( $action_res, __( 'Business Info Update Result', 'brownie' ), $biz_apply_html );
				?>
			<?php endif; ?>

			<div class="brownie-box">
				<p><?php esc_html_e( 'Store your business details once and display them anywhere with shortcodes. Full address shortcode:', 'brownie' ); ?>
					<code>[brownie_info field="address"]</code>
					<button type="button" class="button button-small" onclick="brownieCopy('[brownie_info field=&quot;address&quot;]')">Copy</button>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'brownie_biz_save' ); ?>
					<table class="form-table">
					<?php foreach ( Brownie_Adapters::business_fields() as $f ) : ?>
						<?php
						$val = (string) ( $fields[ $f ] ?? '' );
						$sc  = '[brownie_info field="' . $f . '"]';
						?>
						<tr>
							<th><label for="biz_<?php echo esc_attr( $f ); ?>"><?php echo esc_html( $labels[ $f ] ?? $f ); ?></label></th>
							<td>
								<input type="hidden" name="expected_old[<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( $val ); ?>" />
								<?php if ( 'hours' === $f ) : ?>
									<textarea id="biz_<?php echo esc_attr( $f ); ?>" name="biz[<?php echo esc_attr( $f ); ?>]" rows="3" class="regular-text"><?php echo esc_textarea( $val ); ?></textarea>
								<?php else : ?>
									<input type="text" id="biz_<?php echo esc_attr( $f ); ?>" name="biz[<?php echo esc_attr( $f ); ?>]" class="regular-text" value="<?php echo esc_attr( $val ); ?>" />
								<?php endif; ?>
								<code style="margin-left:8px;"><?php echo esc_html( $sc ); ?></code>
								<button type="button" class="button button-small" onclick="brownieCopy(<?php echo esc_attr( wp_json_encode( $sc ) ); ?>)"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</table>
					<p>
						<button type="submit" name="brownie_biz_submit" value="preview" class="button button-primary"><?php esc_html_e( 'Preview', 'brownie' ); ?></button>
					</p>
				</form>
			</div>

			<script>
			function brownieCopy(txt){
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(txt);
				} else {
					prompt('Copy:', txt);
				}
			}
			</script>
		</div>
		<?php
	}

	// v2: C8 / D-DOOR-04 Connect AI setup helper (admin only, never exposed as an AI tool).
	// v2.3.0: Connections page with two tabs (AI connections, Companion plugins).
	public static function render_connections_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		Brownie_Admin::render_tabbed_page(
			__( 'Connections', 'brownie' ),
			'brownie-connect',
			array(
				'ai'      => __( 'AI connections', 'brownie' ),
				'plugins' => __( 'Companion plugins', 'brownie' ),
			),
			'ai',
			array(
				'ai'      => array( __CLASS__, 'render_connect_page' ),
				'plugins' => array( 'Brownie_Admin_Screens_D', 'render_plugins_tab' ),
			)
		);
	}

	public static function render_connect_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$selected_user_id      = isset( $_REQUEST['connect_user_id'] ) ? (int) $_REQUEST['connect_user_id'] : 0;
		$generated_pw          = null;
		$generated_pairing_key = null;
		$test_result           = null;
		$app_pw_avail          = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();

		if ( isset( $_POST['brownie_connect_action'] ) ) {
			$act = sanitize_key( wp_unslash( $_POST['brownie_connect_action'] ) );
			if ( 'create_user' === $act ) {
				check_admin_referer( 'brownie_connect_create_user' );
				if ( ! current_user_can( 'create_users' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to create users.', 'brownie' ) );
				} elseif ( get_user_by( 'login', 'brownie-ai' ) ) {
					$u                = get_user_by( 'login', 'brownie-ai' );
					$selected_user_id = $u ? (int) $u->ID : 0;
					Brownie_Admin::set_notice( __( 'User "brownie-ai" already exists and has been selected.', 'brownie' ) );
				} else {
					$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
					$host  = $host ? $host : 'site.local';
					$email = isset( $_POST['ai_email'] ) && '' !== trim( (string) $_POST['ai_email'] )
						? sanitize_email( wp_unslash( $_POST['ai_email'] ) )
						: 'brownie-ai@' . $host . '.invalid';
					$uid   = wp_insert_user(
						array(
							'user_login' => 'brownie-ai',
							'user_pass'  => wp_generate_password( 24, true, true ),
							'user_email' => $email,
							'role'       => 'editor',
						)
					);
					if ( is_wp_error( $uid ) ) {
						Brownie_Admin::set_notice( $uid->get_error_message() );
					} else {
						$selected_user_id = (int) $uid;
						Brownie_Admin::set_notice( __( 'Created user "brownie-ai" (Editor role).', 'brownie' ) );
					}
				}
			} elseif ( 'create_app_pw' === $act && $selected_user_id > 0 ) {
				check_admin_referer( 'brownie_connect_app_pw_' . $selected_user_id );
				if ( ! current_user_can( 'edit_user', $selected_user_id ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to edit that user.', 'brownie' ) );
				} elseif ( ! class_exists( 'WP_Application_Passwords' ) || ! wp_is_application_passwords_available() ) {
					Brownie_Admin::set_notice( __( 'Application Passwords are not available on this site.', 'brownie' ) );
				} else {
					// v2.0.4-fix: the core method is create_new_application_password() (create_new_password() doesn't exist).
					$created = WP_Application_Passwords::create_new_application_password( $selected_user_id, array( 'name' => 'Brownie AI', 'app_id' => BROWNIE_DSH_APP_ID ) );
					if ( is_wp_error( $created ) ) {
						Brownie_Admin::set_notice( $created->get_error_message() );
					} else {
						$generated_pw = WP_Application_Passwords::chunk_password( $created[0] );
					}
				}
			} elseif ( 'create_pairing' === $act ) {
				check_admin_referer( 'brownie_create_pairing' );
				$ai_user = get_user_by( 'login', 'brownie-ai' );
				if ( ! current_user_can( 'manage_options' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to create a pairing code.', 'brownie' ) );
				} elseif ( ! is_ssl() || ! $app_pw_avail ) {
					Brownie_Admin::set_notice( __( 'Pairing needs HTTPS and WordPress Application Passwords.', 'brownie' ) );
				} elseif ( ! $ai_user || ! in_array( 'editor', (array) $ai_user->roles, true ) || in_array( 'administrator', (array) $ai_user->roles, true ) ) {
					Brownie_Admin::set_notice( __( 'Create or select the brownie-ai Editor account before making a DSH pairing code.', 'brownie' ) );
				} else {
					try {
						$pairing               = Brownie_App_Connections::make_pairing_key( get_current_user_id() );
						$generated_pairing_key = $pairing['key'];
					} catch ( Throwable $error ) {
						unset( $error );
						Brownie_Admin::set_notice( __( 'Brownie could not create a pairing code. Please try again.', 'brownie' ) );
					}
				}
			} elseif ( 'cancel_pairing' === $act ) {
				$pairing_hash = isset( $_POST['pairing_hash'] ) && is_string( $_POST['pairing_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['pairing_hash'] ) ) : '';
				check_admin_referer( 'brownie_pair_cancel_' . $pairing_hash );
				Brownie_Admin::set_notice( Brownie_App_Connections::cancel_pairing( $pairing_hash ) ? __( 'Unused pairing code cancelled.', 'brownie' ) : __( 'That pairing code was already used or expired.', 'brownie' ) );
			} elseif ( 'revoke_connection' === $act ) {
				$connection_user_id = isset( $_POST['connection_user_id'] ) ? absint( $_POST['connection_user_id'] ) : 0;
				$connection_uuid    = isset( $_POST['connection_uuid'] ) && is_string( $_POST['connection_uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['connection_uuid'] ) ) : '';
				check_admin_referer( 'brownie_revoke_connection_' . $connection_user_id . '_' . $connection_uuid );
				if ( ! current_user_can( 'manage_options' ) ) {
					Brownie_Admin::set_notice( __( 'You do not have permission to revoke Brownie connections.', 'brownie' ) );
				} else {
					$revoked = Brownie_App_Connections::revoke_connected_password( $connection_user_id, $connection_uuid );
					Brownie_Admin::set_notice( is_wp_error( $revoked ) ? $revoked->get_error_message() : __( 'Brownie connection revoked. The AI can no longer access this site.', 'brownie' ) );
				}
			} elseif ( 'test_connection' === $act && $selected_user_id > 0 ) {
				check_admin_referer( 'brownie_connect_test_' . $selected_user_id );
				$prev_user_id = get_current_user_id();
				wp_set_current_user( $selected_user_id );
				try {
					$test_result = Brownie_Core::run_tool( 'ping', array(), array( 'ai_name' => 'ConnectTest' ) );
				} finally {
					wp_set_current_user( $prev_user_id );
				}
			}
		}

		$users = get_users(
			array(
				'role__in' => array( 'administrator', 'editor' ),
				'orderby'  => 'login',
			)
		);
		if ( 0 === $selected_user_id ) {
			$ai_u = get_user_by( 'login', 'brownie-ai' );
			if ( $ai_u ) {
				$selected_user_id = (int) $ai_u->ID;
			} elseif ( ! empty( $users ) ) {
				$selected_user_id = (int) $users[0]->ID;
			}
		}
		$selected_user = $selected_user_id > 0 ? get_userdata( $selected_user_id ) : false;
		$rest_base     = rest_url( 'brownie/v1/' );
		$mcp_active    = defined( 'WP_MCP_DIR' ) || class_exists( '\WP\MCP\Core\McpAdapter' ) || did_action( 'mcp_adapter_init' );
		$mcp_endpoint  = rest_url( 'mcp/mcp-adapter-default-server' );
		$user_login    = $selected_user ? $selected_user->user_login : 'brownie-ai';
		$curl_cmd      = sprintf( 'curl -u "%s:<APP PASSWORD>" "%sping"', $user_login, $rest_base );
		if ( null !== $generated_pairing_key ) {
			nocache_headers();
		}
		?>
		<div class="brownie-tab-body">

			<?php if ( ! is_ssl() ) : ?>
				<div class="notice notice-warning"><p><strong><?php esc_html_e( 'Warning:', 'brownie' ); ?></strong> <?php esc_html_e( 'This site does not appear to use HTTPS. WordPress disables Application Passwords over plain HTTP by default, and sending credentials without HTTPS is unsafe.', 'brownie' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $app_pw_avail ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'WordPress Application Passwords are currently unavailable on this site.', 'brownie' ); ?></p></div>
			<?php endif; ?>

			<?php // v2.3.0: The Connected AIs panel comes first (Home links here). It is rendered in the same response, so one-time secrets below are never redirected. ?>
			<?php Brownie_App_Connections::render_connected_ais_panel(); ?>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Step 1: Choose or Create an AI User', 'brownie' ); ?></h3>
				<form method="get" style="margin-bottom:12px;">
					<input type="hidden" name="page" value="brownie-connect" />
					<input type="hidden" name="tab" value="ai" />
					<label for="connect_user_id"><strong><?php esc_html_e( 'Select user:', 'brownie' ); ?></strong></label>
					<select id="connect_user_id" name="connect_user_id" onchange="this.form.submit()">
						<?php foreach ( $users as $u ) : ?>
							<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( $selected_user_id, (int) $u->ID ); ?>>
								<?php echo esc_html( $u->user_login . ' (' . implode( ', ', (array) $u->roles ) . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</form>

				<?php if ( ! get_user_by( 'login', 'brownie-ai' ) && current_user_can( 'create_users' ) ) : ?>
					<form method="post" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
						<?php wp_nonce_field( 'brownie_connect_create_user' ); ?>
						<input type="hidden" name="brownie_connect_action" value="create_user" />
						<input type="email" name="ai_email" placeholder="<?php esc_attr_e( 'Optional email (default .invalid)', 'brownie' ); ?>" class="regular-text" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Create user "brownie-ai" (Editor)', 'brownie' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Step 2: Create an Application Password', 'brownie' ); ?></h3>
				<?php if ( $selected_user && $app_pw_avail ) : ?>
					<form method="post">
						<?php wp_nonce_field( 'brownie_connect_app_pw_' . $selected_user_id ); ?>
						<input type="hidden" name="brownie_connect_action" value="create_app_pw" />
						<input type="hidden" name="connect_user_id" value="<?php echo esc_attr( (string) $selected_user_id ); ?>" />
						<button type="submit" class="button button-primary"><?php echo esc_html( sprintf( __( 'Generate Application Password for %s', 'brownie' ), $user_login ) ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( null !== $generated_pw ) : ?>
					<!-- v2.1.3: Preserve the one-time display without placing the Application Password in a WordPress admin notice. -->
					<div class="brownie-box" style="margin-top:12px;">
						<p><strong><?php esc_html_e( 'Copy it now; it won\'t be shown again.', 'brownie' ); ?></strong></p>
						<p>
							<code id="br_app_pw" style="font-size:15px; padding:4px 8px; background:#fff;"><?php echo esc_html( $generated_pw ); ?></code>
							<button type="button" class="button button-small" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('br_app_pw').textContent);"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
						</p>
					</div>
				<?php endif; ?>
			</div>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Step 3: Connection Details & Test', 'brownie' ); ?></h3>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Username', 'brownie' ); ?></th>
						<td><code><?php echo esc_html( $user_login ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'REST Base URL', 'brownie' ); ?></th>
						<td><code><?php echo esc_html( $rest_base ); ?></code></td>
					</tr>
					<?php if ( $mcp_active ) : ?>
						<tr>
							<th><?php esc_html_e( 'MCP Endpoint', 'brownie' ); ?></th>
							<td><code><?php echo esc_html( $mcp_endpoint ); ?></code></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th><?php esc_html_e( 'curl Ping Example', 'brownie' ); ?></th>
						<td>
							<code id="br_curl"><?php echo esc_html( $curl_cmd ); ?></code>
							<button type="button" class="button button-small" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('br_curl').textContent);"><?php esc_html_e( 'Copy', 'brownie' ); ?></button>
						</td>
					</tr>
				</table>

				<?php if ( $selected_user ) : ?>
					<form method="post">
						<?php wp_nonce_field( 'brownie_connect_test_' . $selected_user_id ); ?>
						<input type="hidden" name="brownie_connect_action" value="test_connection" />
						<input type="hidden" name="connect_user_id" value="<?php echo esc_attr( (string) $selected_user_id ); ?>" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Test connection', 'brownie' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( null !== $test_result ) : ?>
					<div style="margin-top:12px;">
						<?php Brownie_Admin::render_result_box( $test_result, __( 'Connection Test Result', 'brownie' ) ); ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Connect Brownie for DSH', 'brownie' ); ?></h3>
				<!-- v2.1.3: Communicate the one-minute expiry and that the chat transcript can retain only the pairing key. -->
				<p><?php esc_html_e( 'Create a one-time pairing key, then paste it into your DSH chat. It expires in 1 minute and can be used once.', 'brownie' ); ?></p>
				<p><strong><?php esc_html_e( 'The pairing key may remain in DSH chat history. It does not contain the Application Password.', 'brownie' ); ?></strong></p>
				<?php $pair_user = get_user_by( 'login', 'brownie-ai' ); ?>
				<?php if ( ! $pair_user || ! in_array( 'editor', (array) $pair_user->roles, true ) || in_array( 'administrator', (array) $pair_user->roles, true ) ) : ?>
					<p class="description"><?php esc_html_e( 'Create the brownie-ai Editor account above before making a pairing key.', 'brownie' ); ?></p>
				<?php else : ?>
					<form method="post">
						<?php wp_nonce_field( 'brownie_create_pairing' ); ?>
						<input type="hidden" name="brownie_connect_action" value="create_pairing" />
						<button type="submit" class="button button-primary" <?php disabled( ! is_ssl() || ! $app_pw_avail ); ?>><?php esc_html_e( 'Create one-time pairing key', 'brownie' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( is_string( $generated_pairing_key ) && '' !== $generated_pairing_key ) : ?>
					<!-- v2.1.3: Keep the one-time key in the Connect AI page, not in WordPress admin notices. -->
					<div class="brownie-box" style="margin-top:12px;">
						<p><strong><?php esc_html_e( 'Copy this key now. It will not be shown again.', 'brownie' ); ?></strong></p>
						<p><code id="br_pair_key" style="display:block; overflow-wrap:anywhere; user-select:all;"><?php echo esc_html( $generated_pairing_key ); ?></code></p>
						<p><button type="button" class="button button-small" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('br_pair_key').textContent);"><?php esc_html_e( 'Copy pairing key', 'brownie' ); ?></button></p>
					</div>
				<?php endif; ?>
			</div>

		</div>
		<?php
	}
}

/* ===================== SECTION 11D: ADMIN — TOOLS (ACCORDION), SETTINGS ===================== */

class Brownie_Admin_Screens_D {

	// v2: A2 Accordion Tools screen with dynamic custom sections for approved extensions.
	// v2.3.0: One list for everyone. Admins get the switches; every row has "Try it" (inline form, ?try=<tool-id>).
	public static function render_tools_page(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$can_manage     = current_user_can( 'manage_options' );
		$settings       = brownie_get_settings();
		$guard          = brownie_get_guard();
		$section_order  = array( 'Info', 'SEO', 'Redirects', 'Content', 'Maintenance', 'Reports', 'Jobs', 'Log' );
		$grouped        = array();
		$runnable       = array();
		$all_extensions = Brownie_Registry::get_registered_extensions();

		foreach ( Brownie_Registry::get_tools() as $tool ) {
			$may_run = current_user_can( $tool['capability'] );
			if ( $may_run ) {
				$runnable[ $tool['id'] ] = $tool;
			}
			if ( ! $can_manage && ! $may_run ) {
				continue; // Editors only see tools they could run.
			}
			$grouped[ $tool['section'] ][] = $tool;
		}
		$extra_sections = array_diff( array_keys( $grouped ), $section_order );
		$all_sections   = array_merge( $section_order, $extra_sections );

		// "Try it": the open tool (?try=ID; the legacy ?tool=ID from the old Run page works too) and a posted form.
		$try_id = '';
		if ( isset( $_REQUEST['try'] ) && is_string( $_REQUEST['try'] ) ) {
			$try_id = sanitize_text_field( wp_unslash( $_REQUEST['try'] ) );
		} elseif ( isset( $_REQUEST['tool'] ) && is_string( $_REQUEST['tool'] ) ) {
			$try_id = sanitize_text_field( wp_unslash( $_REQUEST['tool'] ) );
		}
		$posted = Brownie_Admin::handle_try_post( $runnable );
		if ( is_array( $posted ) ) {
			$try_id = $posted['tool'];
		}

		$pending_plugins = 0;
		if ( $can_manage ) {
			foreach ( array_keys( $all_extensions ) as $ext_plugin ) {
				if ( ! Brownie_Registry::is_extension_approved( (string) $ext_plugin ) ) {
					++$pending_plugins;
				}
			}
		}
		?>
		<div class="wrap brownie-wrap">
			<?php Brownie_Admin::render_header( __( 'Tools', 'brownie' ) ); ?>

			<p>
				<a href="#" onclick="document.querySelectorAll('.brownie-acc').forEach(function(d){d.open=true;});return false;"><?php esc_html_e( 'Open all', 'brownie' ); ?></a> |
				<a href="#" onclick="document.querySelectorAll('.brownie-acc').forEach(function(d){d.open=false;});return false;"><?php esc_html_e( 'Close all', 'brownie' ); ?></a>
			</p>

			<?php if ( $pending_plugins > 0 ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					echo esc_html( sprintf( /* translators: %d: number of plugins */ _n( '%d companion plugin waits for approval.', '%d companion plugins wait for approval.', $pending_plugins, 'brownie' ), $pending_plugins ) );
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>"><?php esc_html_e( 'Review companion plugins', 'brownie' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<?php // The switches belong to this form through the "form" attribute, so the Try it forms below are never nested inside it. ?>
				<form id="brownie-tool-switches" method="post">
					<?php wp_nonce_field( 'brownie_save_tools' ); ?>
					<input type="hidden" name="brownie_action" value="save_tools" />
				</form>
			<?php endif; ?>

			<?php foreach ( $all_sections as $section ) : ?>
				<?php if ( empty( $grouped[ $section ] ) ) { continue; } ?>
				<details class="brownie-acc brownie-box" open>
					<summary style="cursor:pointer; font-size:15px; font-weight:600;">
						<?php echo esc_html( $section ); ?> (<?php echo esc_html( (string) count( $grouped[ $section ] ) ); ?>)
					</summary>
					<div style="margin-top:10px;">
					<?php foreach ( $grouped[ $section ] as $tool ) : ?>
						<?php
						$tid        = $tool['id'];
						$enabled    = ! empty( $settings['tools'][ $tid ] );
						$guard_info = $guard['disabled'][ $tid ] ?? null;
						$props      = isset( $tool['input_schema']['properties'] ) ? (array) $tool['input_schema']['properties'] : array();
						$reqs       = isset( $tool['input_schema']['required'] ) && is_array( $tool['input_schema']['required'] ) ? $tool['input_schema']['required'] : array();
						$ext_name   = ( ! empty( $tool['external'] ) && ! empty( $tool['extension'] ) && isset( $all_extensions[ $tool['extension'] ]['name'] ) )
							? (string) $all_extensions[ $tool['extension'] ]['name']
							: '';
						$reason     = Brownie_Admin::tool_unavailable_reason( $tid );
						$may_run    = isset( $runnable[ $tid ] );
						$is_open    = ( $try_id === $tid && $may_run );
						$try_url    = add_query_arg(
							array(
								'page' => 'brownie-tools',
								'try'  => $tid,
							),
							admin_url( 'admin.php' )
						) . '#brownie-try-' . rawurlencode( $tid );
						?>
						<details class="brownie-acc" id="brownie-tool-<?php echo esc_attr( $tid ); ?>" <?php echo $is_open ? 'open' : ''; ?> style="border:1px solid #e5e7eb; border-radius:4px; padding:8px 10px; margin-bottom:8px; background:#fafafa;<?php echo '' !== $reason ? ' opacity:.65;' : ''; ?>">
							<summary style="cursor:pointer; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
								<?php if ( $can_manage ) : ?>
									<input type="checkbox" form="brownie-tool-switches" name="tools[<?php echo esc_attr( $tid ); ?>]" value="1" <?php checked( $enabled ); ?> onclick="event.stopPropagation();" />
								<?php else : ?>
									<span class="brownie-badge <?php echo $enabled ? 'brownie-badge-ok' : 'brownie-badge-paused'; ?>"><?php echo $enabled ? esc_html__( 'On', 'brownie' ) : esc_html__( 'Off', 'brownie' ); ?></span>
								<?php endif; ?>
								<strong><?php echo esc_html( $tool['label'] ); ?></strong>
								<code><?php echo esc_html( $tid ); ?></code>
								<span class="brownie-badge <?php echo 'read' === $tool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>">
									<?php echo esc_html( $tool['kind'] ); ?>
								</span>
								<?php if ( '' !== $ext_name ) : ?>
									<span class="brownie-badge brownie-badge-paused"><?php echo esc_html( $ext_name ); ?></span>
								<?php endif; ?>
								<?php if ( is_array( $guard_info ) ) : ?>
									<span class="brownie-dot-red" title="<?php esc_attr_e( 'Disabled by guard', 'brownie' ); ?>"></span>
								<?php endif; ?>
								<?php if ( '' !== $reason ) : ?>
									<span class="brownie-tool-reason description"><?php echo esc_html( $reason ); ?></span>
								<?php endif; ?>
								<?php if ( $may_run ) : ?>
									<span style="margin-left:auto;">
									<?php if ( '' === $reason ) : ?>
										<a href="<?php echo esc_url( $try_url ); ?>" class="button button-small brownie-try-link" onclick="event.stopPropagation();"><?php esc_html_e( 'Try it', 'brownie' ); ?></a>
									<?php elseif ( $can_manage ) : ?>
										<span class="button button-small disabled brownie-try-disabled" aria-disabled="true" title="<?php echo esc_attr( $reason ); ?>"><?php esc_html_e( 'Try it', 'brownie' ); ?></span>
									<?php endif; ?>
									</span>
								<?php endif; ?>
							</summary>
							<div style="margin-top:10px; padding-top:8px; border-top:1px solid #e5e7eb;">
								<p><?php echo esc_html( $tool['description'] ); ?></p>
								<?php if ( empty( $props ) ) : ?>
									<p class="description"><?php esc_html_e( 'No input parameters.', 'brownie' ); ?></p>
								<?php else : ?>
									<table class="widefat striped" style="margin-bottom:8px;">
										<thead><tr><th><?php esc_html_e( 'Input', 'brownie' ); ?></th><th><?php esc_html_e( 'Type', 'brownie' ); ?></th><th><?php esc_html_e( 'Required', 'brownie' ); ?></th><th><?php esc_html_e( 'Default', 'brownie' ); ?></th><th><?php esc_html_e( 'Allowed Values', 'brownie' ); ?></th></tr></thead>
										<tbody>
										<?php foreach ( $props as $pname => $pschema ) : ?>
											<?php
											$pschema = is_array( $pschema ) ? $pschema : array();
											$def     = array_key_exists( 'default', $pschema ) ? wp_json_encode( $pschema['default'] ) : '-';
											$enum    = isset( $pschema['enum'] ) && is_array( $pschema['enum'] ) ? implode( ', ', $pschema['enum'] ) : '-';
											?>
											<tr>
												<td><code><?php echo esc_html( (string) $pname ); ?></code></td>
												<td><?php echo esc_html( (string) ( $pschema['type'] ?? 'string' ) ); ?></td>
												<td><?php echo in_array( $pname, $reqs, true ) ? esc_html__( 'Yes', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?></td>
												<td><code><?php echo esc_html( (string) $def ); ?></code></td>
												<td><?php echo esc_html( $enum ); ?></td>
											</tr>
										<?php endforeach; ?>
										</tbody>
									</table>
								<?php endif; ?>
								<?php if ( is_array( $guard_info ) ) : ?>
									<div style="margin-top:6px; color:#991b1b;">
										<strong><?php esc_html_e( 'Disabled by guard:', 'brownie' ); ?></strong>
										<?php echo esc_html( ( $guard_info['reason'] ?? '' ) . ' — ' . ( $guard_info['message'] ?? '' ) ); ?>
										<?php if ( $can_manage ) : ?>
											<button type="submit" form="brownie-enable-<?php echo esc_attr( $tid ); ?>" class="button button-small"><?php esc_html_e( 'Turn back on', 'brownie' ); ?></button>
										<?php endif; ?>
									</div>
								<?php endif; ?>
								<?php if ( $is_open && '' === $reason ) : ?>
									<?php Brownie_Admin::render_try_form( $tool, ( is_array( $posted ) && $posted['tool'] === $tid ) ? $posted : array() ); ?>
								<?php elseif ( $is_open ) : ?>
									<div class="notice notice-warning inline" id="brownie-try-<?php echo esc_attr( $tid ); ?>"><p><?php echo esc_html( sprintf( /* translators: %s: reason */ __( 'This tool cannot be used right now: %s.', 'brownie' ), $reason ) ); ?></p></div>
									<?php if ( is_array( $posted ) && $posted['tool'] === $tid && is_array( $posted['res'] ) ) : ?>
										<?php Brownie_Admin::render_result_box( $posted['res'], __( 'Tool Output', 'brownie' ) ); ?>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						</details>
					<?php endforeach; ?>
					</div>
				</details>
			<?php endforeach; ?>

			<?php if ( $can_manage ) : ?>
				<p><button type="submit" form="brownie-tool-switches" class="button button-primary"><?php esc_html_e( 'Save Tool Switches', 'brownie' ); ?></button></p>
				<?php foreach ( $guard['disabled'] as $tid => $info ) : ?>
					<form id="brownie-enable-<?php echo esc_attr( $tid ); ?>" method="post" style="display:none;">
						<?php wp_nonce_field( 'brownie_enable_tool_' . $tid ); ?>
						<input type="hidden" name="brownie_action" value="enable_tool" />
						<input type="hidden" name="tool_id" value="<?php echo esc_attr( $tid ); ?>" />
					</form>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// v2.3.0: Settings page with three tabs. Each tab is its own form with a hidden settings_group (see save_settings).
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		Brownie_Admin::render_tabbed_page(
			__( 'Settings', 'brownie' ),
			'brownie-settings',
			array(
				'general'  => __( 'General', 'brownie' ),
				'safety'   => __( 'Safety limits', 'brownie' ),
				'advanced' => __( 'Advanced', 'brownie' ),
			),
			'general',
			array(
				'general'  => array( __CLASS__, 'render_settings_general_tab' ),
				'safety'   => array( __CLASS__, 'render_settings_safety_tab' ),
				'advanced' => array( __CLASS__, 'render_settings_advanced_tab' ),
			)
		);
	}

	// Opens a settings form for one group (nonce, action and settings_group hidden fields).
	private static function settings_form_open( string $group ): void {
		?>
		<form method="post">
			<?php wp_nonce_field( 'brownie_save_settings' ); ?>
			<input type="hidden" name="brownie_action" value="save_settings" />
			<input type="hidden" name="settings_group" value="<?php echo esc_attr( $group ); ?>" />
		<?php
	}

	public static function render_settings_general_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings    = brownie_get_settings();
		$admin_email = get_option( 'admin_email' );
		?>
		<div class="brownie-tab-body">
			<?php self::settings_form_open( 'general' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="brownie_alert_email"><?php esc_html_e( 'Alert email', 'brownie' ); ?></label></th>
						<td>
							<input type="email" id="brownie_alert_email" name="alert_email" class="regular-text" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" placeholder="<?php echo esc_attr( $admin_email ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave empty to use the site admin email.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Auto cache purge', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="auto_purge" value="1" <?php checked( $settings['auto_purge'] ); ?> />
								<?php esc_html_e( 'Clear the page cache for pages Brownie changes', 'brownie' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( '404 logging', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="log_404" value="1" <?php checked( $settings['log_404'] ); ?> />
								<?php esc_html_e( 'Log 404 errors with Brownie', 'brownie' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turn on when Rank Math 404 Monitor is not used.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Editor access', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="editors_php_errors" value="1" <?php checked( $settings['editors_php_errors'] ); ?> />
								<?php esc_html_e( 'Allow editors to read PHP errors', 'brownie' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	public static function render_settings_safety_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = brownie_get_settings();
		$usage    = Brownie_Core::get_rate_usage();
		?>
		<div class="brownie-tab-body">
			<!-- v2: A5 Speed meter (moved here from the old Dashboard, next to the limits it measures). -->
			<div class="brownie-card" style="max-width:360px; margin-bottom:14px;">
				<h3><?php esc_html_e( 'Speed meter', 'brownie' ); ?></h3>
				<p>
					<strong><?php esc_html_e( 'Changes this minute:', 'brownie' ); ?></strong>
					<?php echo esc_html( $usage['minute'] . ' / ' . $settings['rate_per_minute'] ); ?><br />
					<strong><?php esc_html_e( 'Changes this hour:', 'brownie' ); ?></strong>
					<?php echo esc_html( $usage['hour'] . ' / ' . $settings['rate_per_hour'] ); ?>
				</p>
			</div>
			<?php self::settings_form_open( 'safety' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="brownie_rate_min"><?php esc_html_e( 'Changes per minute', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_rate_min" name="rate_per_minute" min="1" max="1000" value="<?php echo esc_attr( (string) $settings['rate_per_minute'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="brownie_rate_hour"><?php esc_html_e( 'Changes per hour', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_rate_hour" name="rate_per_hour" min="1" max="50000" value="<?php echo esc_attr( (string) $settings['rate_per_hour'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="brownie_retention"><?php esc_html_e( 'Log retention days', 'brownie' ); ?></label></th>
						<td><input type="number" id="brownie_retention" name="retention_days" min="1" max="3650" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" /></td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	public static function render_settings_advanced_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = brownie_get_settings();
		$seo       = Brownie_Adapters::detect_seo_plugin();
		$redirects = Brownie_Adapters::redirects_available();
		$abilities = function_exists( 'wp_register_ability' );
		$selftest  = Brownie_Admin::get_selftest();
		?>
		<div class="brownie-tab-body">
			<?php self::settings_form_open( 'advanced' ); ?>
				<table class="form-table">
					<!-- v2.1.3: Proxy client IP selection defaults to untrusted headers. -->
					<tr>
						<th scope="row"><label for="brownie_proxy_header"><?php esc_html_e( 'Trusted proxy header', 'brownie' ); ?></label></th>
						<td>
							<select id="brownie_proxy_header" name="trusted_proxy_header">
								<option value="none" <?php selected( $settings['trusted_proxy_header'], 'none' ); ?>><?php esc_html_e( 'None', 'brownie' ); ?></option>
								<option value="x_forwarded_for" <?php selected( $settings['trusted_proxy_header'], 'x_forwarded_for' ); ?>>X-Forwarded-For</option>
								<option value="cf_connecting_ip" <?php selected( $settings['trusted_proxy_header'], 'cf_connecting_ip' ); ?>>CF-Connecting-IP</option>
							</select>
							<p class="description"><?php esc_html_e( 'Only choose a header when your hosting proxy sets it and direct visitors cannot spoof it.', 'brownie' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall cleanup', 'brownie' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="remove_data_on_uninstall" value="1" <?php checked( $settings['remove_data_on_uninstall'] ); ?> />
								<?php esc_html_e( 'Remove all Brownie data when the plugin is deleted', 'brownie' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'brownie' ); ?></button></p>
			</form>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Environment', 'brownie' ); ?></h3>
				<p>
					<strong><?php esc_html_e( 'Version:', 'brownie' ); ?></strong> <?php echo esc_html( BROWNIE_VERSION ); ?><br />
					<strong><?php esc_html_e( 'SEO plugin:', 'brownie' ); ?></strong> <?php echo esc_html( $seo ); ?><br />
					<strong><?php esc_html_e( 'Redirects:', 'brownie' ); ?></strong> <?php echo $redirects ? esc_html__( 'Yes (Rank Math)', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?><br />
					<strong><?php esc_html_e( 'Abilities API / MCP:', 'brownie' ); ?></strong> <?php echo $abilities ? esc_html__( 'Yes', 'brownie' ) : esc_html__( 'No', 'brownie' ); ?>
				</p>
			</div>

			<div class="brownie-box">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Self-Test', 'brownie' ); ?></h3>
				<p><?php esc_html_e( 'Runs ping, site-profile, seo-list, seo-update dry run and watchdog loopback.', 'brownie' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'brownie_selftest' ); ?>
					<input type="hidden" name="brownie_action" value="run_selftest" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Run self-test', 'brownie' ); ?></button>
				</form>
			</div>

			<?php if ( null !== $selftest ) : ?>
				<h3><?php esc_html_e( 'Self-Test Results', 'brownie' ); ?></h3>
				<table class="widefat striped" style="max-width:780px; margin-bottom:20px;">
					<thead><tr><th><?php esc_html_e( 'Step', 'brownie' ); ?></th><th><?php esc_html_e( 'Result', 'brownie' ); ?></th><th><?php esc_html_e( 'Details', 'brownie' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $selftest as $row ) : ?>
						<tr>
							<td><code><?php echo esc_html( $row['step'] ); ?></code></td>
							<td><?php echo $row['ok'] ? '<span class="brownie-badge brownie-badge-ok">' . esc_html__( 'PASS', 'brownie' ) . '</span>' : '<span class="brownie-badge brownie-badge-off">' . esc_html__( 'FAIL', 'brownie' ) . '</span>'; ?></td>
							<td><?php echo esc_html( $row['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	// v2.3.0: Body of Connections -> Companion plugins (moved here from Settings).
	public static function render_plugins_tab(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$extensions = Brownie_Registry::get_registered_extensions();
		$locked     = Brownie_Registry::is_allowlist_locked();
		$approved   = Brownie_Registry::get_approved_plugins();
		?>
		<div class="brownie-tab-body">
			<div class="brownie-box" id="brownie-approved-plugins" style="margin-top:14px;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Approved Plugins', 'brownie' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Companion plugins must be explicitly approved here before Brownie exposes their tools to AI assistants, REST, MCP, Undo, or Watchdog. Check the tool list before approving. After approval every tool starts OFF in Brownie -> Tools.', 'brownie' ); ?>
				</p>
				<?php if ( $locked ) : ?>
					<div class="notice notice-info inline">
						<p><?php esc_html_e( 'Approved plugins are locked by BROWNIE_APPROVED_PLUGINS in wp-config.php. Approvals cannot be modified from the admin UI while this constant is defined.', 'brownie' ); ?></p>
					</div>
				<?php endif; ?>
				<?php
				// v2.2.2: Second step of a revoke that still has undoable changes.
				$revoke_confirm = get_transient( 'brownie_revoke_confirm_' . get_current_user_id() );
				if ( ! $locked && is_array( $revoke_confirm ) && ! empty( $revoke_confirm['plugin'] ) && in_array( (string) $revoke_confirm['plugin'], $approved, true ) ) :
					$rc_plugin = (string) $revoke_confirm['plugin'];
					?>
					<div class="notice notice-warning inline">
						<p>
							<?php
							printf(
								/* translators: 1: plugin basename, 2: number of changes */
								esc_html__( '"%1$s" still has %2$d change(s) that can be undone. Revoking means Brownie can no longer undo them or check them with the Watchdog.', 'brownie' ),
								esc_html( $rc_plugin ),
								(int) $revoke_confirm['count']
							);
							?>
						</p>
						<form method="post" style="margin:0 0 10px;">
							<?php wp_nonce_field( 'brownie_revoke_ext_' . $rc_plugin ); ?>
							<input type="hidden" name="brownie_action" value="revoke_extension" />
							<input type="hidden" name="plugin" value="<?php echo esc_attr( $rc_plugin ); ?>" />
							<input type="hidden" name="confirm_revoke" value="1" />
							<button type="submit" class="button"><?php esc_html_e( 'Revoke anyway', 'brownie' ); ?></button>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( empty( $extensions ) && empty( $approved ) ) : ?>
					<p><?php esc_html_e( 'No companion plugins have registered extensions with Brownie.', 'brownie' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plugin', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Plugin Path', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Tools', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Status', 'brownie' ); ?></th>
								<th><?php esc_html_e( 'Action', 'brownie' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $extensions as $plugin => $ext ) : ?>
							<?php
							$is_approved = in_array( $plugin, $approved, true );
							$tool_count  = isset( $ext['tools'] ) && is_array( $ext['tools'] ) ? count( $ext['tools'] ) : 0;
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $ext['name'] ); ?></strong>
									<?php if ( ! empty( $ext['description'] ) ) : ?>
										<br /><span class="description"><?php echo esc_html( (string) $ext['description'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><code><?php echo esc_html( $plugin ); ?></code></td>
								<td>
									<?php if ( 0 === $tool_count ) : ?>
										0
									<?php else : ?>
										<details>
											<summary><?php echo esc_html( (string) $tool_count ); ?></summary>
											<ul style="margin:6px 0 0 0;">
												<?php foreach ( $ext['tools'] as $etid => $etool ) : ?>
													<li>
														<code><?php echo esc_html( (string) $etid ); ?></code>
														<span class="brownie-badge <?php echo 'read' === $etool['kind'] ? 'brownie-badge-read' : 'brownie-badge-write'; ?>"><?php echo esc_html( (string) $etool['kind'] ); ?></span>
														<?php if ( 'write' === $etool['kind'] && empty( $etool['supports_dry_run'] ) ) : ?>
															<span class="description"><?php esc_html_e( '(no preview)', 'brownie' ); ?></span>
														<?php endif; ?>
														<br /><span class="description"><?php echo esc_html( (string) $etool['label'] ); ?> &middot; <?php echo esc_html( (string) $etool['capability'] ); ?></span>
													</li>
												<?php endforeach; ?>
											</ul>
										</details>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $locked ) : ?>
										<?php if ( $is_approved ) : ?>
											<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Approved', 'brownie' ); ?></span>
										<?php endif; ?>
										<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php elseif ( $is_approved ) : ?>
										<span class="brownie-badge brownie-badge-ok"><?php esc_html_e( 'Approved', 'brownie' ); ?></span>
									<?php else : ?>
										<span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Pending Approval', 'brownie' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $locked ) : ?>
										<span class="description"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php elseif ( $is_approved ) : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_revoke_ext_' . $plugin ); ?>
											<input type="hidden" name="brownie_action" value="revoke_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( $plugin ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
										</form>
									<?php else : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_approve_ext_' . $plugin ); ?>
											<input type="hidden" name="brownie_action" value="approve_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( $plugin ); ?>" />
											<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Approve', 'brownie' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( array_diff( $approved, array_keys( $extensions ) ) as $inactive_plugin ) : ?>
							<tr>
								<td><em><?php esc_html_e( 'Unknown (not active)', 'brownie' ); ?></em></td>
								<td><code><?php echo esc_html( (string) $inactive_plugin ); ?></code></td>
								<td>&mdash;</td>
								<td><span class="brownie-badge brownie-badge-paused"><?php esc_html_e( 'Approved, not active', 'brownie' ); ?></span></td>
								<td>
									<?php if ( $locked ) : ?>
										<span class="description"><?php esc_html_e( 'Locked by wp-config.php', 'brownie' ); ?></span>
									<?php else : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'brownie_revoke_ext_' . $inactive_plugin ); ?>
											<input type="hidden" name="brownie_action" value="revoke_extension" />
											<input type="hidden" name="plugin" value="<?php echo esc_attr( (string) $inactive_plugin ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'brownie' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}

/* ===================== SECTION 12: GITHUB UPDATER WITH DOWNLOAD CHECK ===================== */

define( 'BROWNIE_GITHUB_REPO', 'Saifulpantho/brownie' );

class Brownie_Updater {

	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_folder' ), 10, 4 );
	}

	private static function plugin_slug(): string {
		return plugin_basename( BROWNIE_FILE );
	}

	private static function is_allowed_github_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		if ( ! isset( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}
		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		return in_array( $host, array( 'github.com', 'api.github.com', 'objects.githubusercontent.com' ), true );
	}

	private static function get_release(): ?array {
		$cached = get_transient( 'brownie_github_release' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( get_transient( 'brownie_github_retry' ) ) {
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$api_url  = 'https://api.github.com/repos/' . BROWNIE_GITHUB_REPO . '/releases/latest';
		$response = wp_remote_get(
			$api_url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Brownie-WordPress-Plugin/' . BROWNIE_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) || empty( $data['assets'] ) || ! is_array( $data['assets'] ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			$backup = get_transient( 'brownie_github_release_backup' );
			return is_array( $backup ) ? $backup : null;
		}

		$zip_url = '';
		$sha_url = '';
		foreach ( $data['assets'] as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['name'] ) || empty( $asset['browser_download_url'] ) ) {
				continue;
			}
			if ( 'brownie.zip' === $asset['name'] ) {
				$zip_url = (string) $asset['browser_download_url'];
			} elseif ( 'brownie.zip.sha256' === $asset['name'] ) {
				$sha_url = (string) $asset['browser_download_url'];
			}
		}

		if ( '' === $zip_url || '' === $sha_url || ! self::is_allowed_github_url( $zip_url ) || ! self::is_allowed_github_url( $sha_url ) ) {
			set_transient( 'brownie_github_retry', 1, HOUR_IN_SECONDS );
			return null;
		}

		$release = array(
			'version'   => ltrim( (string) $data['tag_name'], 'vV' ),
			'zip_url'   => $zip_url,
			'sha_url'   => $sha_url,
			'changelog' => isset( $data['body'] ) ? (string) $data['body'] : '',
			'published' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
		);

		set_transient( 'brownie_github_release', $release, 12 * HOUR_IN_SECONDS );
		set_transient( 'brownie_github_release_backup', $release, 7 * DAY_IN_SECONDS );
		return $release;
	}

	public static function check_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$release = self::get_release();
		if ( ! $release || empty( $release['version'] ) ) {
			return $transient;
		}

		$plugin_file = self::plugin_slug();
		$item        = (object) array(
			'id'          => 'github.com/' . BROWNIE_GITHUB_REPO,
			'slug'        => dirname( $plugin_file ),
			'plugin'      => $plugin_file,
			'new_version' => $release['version'],
			'url'         => 'https://github.com/' . BROWNIE_GITHUB_REPO,
			'package'     => $release['zip_url'],
			'tested'      => get_bloginfo( 'version' ),
		);
		if ( version_compare( $release['version'], BROWNIE_VERSION, '>' ) ) {
			$transient->response[ $plugin_file ] = $item;
			unset( $transient->no_update[ $plugin_file ] );
		} else {
			// Listing Brownie under no_update lets WordPress show the "Enable auto-updates" link.
			$item->new_version                    = BROWNIE_VERSION;
			$item->package                        = '';
			$transient->no_update[ $plugin_file ] = $item;
		}

		return $transient;
	}

	public static function plugin_info( $res, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) ) {
			return $res;
		}

		$expected_slug = dirname( self::plugin_slug() );
		if ( $args->slug !== $expected_slug && 'brownie' !== $args->slug ) {
			return $res;
		}

		$release = self::get_release();
		if ( ! $release ) {
			return $res;
		}

		return (object) array(
			'name'          => 'Brownie',
			'slug'          => $expected_slug,
			'version'       => $release['version'],
			'author'        => '<a href="https://github.com/' . esc_attr( BROWNIE_GITHUB_REPO ) . '">Saiful Islam</a>',
			'homepage'      => 'https://github.com/' . BROWNIE_GITHUB_REPO,
			'download_link' => $release['zip_url'],
			'last_updated'  => $release['published'],
			'sections'      => array(
				// v2: Updated tagline (A1).
				'description' => esc_html__( "Your AI's little magic helper inside WordPress.", 'brownie' ),
				'changelog'   => nl2br( esc_html( $release['changelog'] ) ),
			),
		);
	}

	public static function verify_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		if ( ! is_string( $package ) ) {
			return $reply;
		}
		$hook_extra = is_array( $hook_extra ) ? $hook_extra : array();

		$plugin_file = self::plugin_slug();
		$release     = self::get_release();

		$is_brownie = ( isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $plugin_file )
			|| ( is_array( $release ) && ! empty( $release['zip_url'] ) && $package === $release['zip_url'] );

		if ( ! $is_brownie ) {
			return $reply;
		}

		if ( ! $release || empty( $release['sha_url'] ) || ! self::is_allowed_github_url( $package ) || ! self::is_allowed_github_url( $release['sha_url'] ) ) {
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		$tmp_file = download_url( $package );
		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}

		$sha_resp = wp_remote_get(
			$release['sha_url'],
			array(
				'timeout' => 15,
				'headers' => array(
					'User-Agent' => 'Brownie-WordPress-Plugin/' . BROWNIE_VERSION,
				),
			)
		);

		if ( is_wp_error( $sha_resp ) || 200 !== (int) wp_remote_retrieve_response_code( $sha_resp ) ) {
			@unlink( $tmp_file );
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		$sha_body = trim( (string) wp_remote_retrieve_body( $sha_resp ) );
		$parts    = preg_split( '/\s+/', $sha_body );
		$expected = isset( $parts[0] ) ? strtolower( trim( $parts[0] ) ) : '';
		$actual   = strtolower( (string) hash_file( 'sha256', $tmp_file ) );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $expected, $actual ) ) {
			@unlink( $tmp_file );
			return new WP_Error( 'brownie_checksum_mismatch', __( 'Brownie update failed its safety check and was not installed.', 'brownie' ) );
		}

		return $tmp_file;
	}

	public static function fix_source_folder( $source, $remote_source, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		global $wp_filesystem;

		// WordPress passes a WP_Error here when an earlier step failed (for any plugin/theme). Pass it on.
		if ( is_wp_error( $source ) || ! is_string( $source ) || ! is_string( $remote_source ) ) {
			return $source;
		}
		$hook_extra = is_array( $hook_extra ) ? $hook_extra : array();

		$plugin_file = self::plugin_slug();
		$is_brownie  = ( isset( $hook_extra['plugin'] ) && $hook_extra['plugin'] === $plugin_file )
			|| file_exists( trailingslashit( $source ) . 'brownie.php' );

		if ( ! $is_brownie ) {
			return $source;
		}

		$desired = trailingslashit( $remote_source ) . 'brownie/';
		if ( trailingslashit( $source ) === $desired ) {
			return $source;
		}

		if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) {
			return $desired;
		}

		return $source;
	}
}

/* ===================== SECTION 13: FRONT-END EXTRAS (SHORTCODE, 404 LOGGER, ADMIN-BAR BADGE, AUTO CACHE PURGE) ===================== */

// v2: Business info shortcode [brownie_info field="phone" link="1"].
function brownie_shortcode_info( $atts ): string {
	$atts = shortcode_atts(
		array(
			'field' => '',
			'link'  => '0',
		),
		is_array( $atts ) ? $atts : array(),
		'brownie_info'
	);

	$field = sanitize_key( (string) $atts['field'] );
	$link  = Brownie_Core::to_bool( $atts['link'] );
	$info  = Brownie_Adapters::get_business_info();

	if ( 'address' === $field ) {
		$lines = array();
		if ( '' !== $info['address_line1'] ) {
			$lines[] = esc_html( $info['address_line1'] );
		}
		if ( '' !== $info['address_line2'] ) {
			$lines[] = esc_html( $info['address_line2'] );
		}
		$city_line = trim( implode( ', ', array_filter( array( $info['city'], $info['region'], $info['postal_code'] ) ) ) );
		if ( '' !== $city_line ) {
			$lines[] = esc_html( $city_line );
		}
		if ( '' !== $info['country'] ) {
			$lines[] = esc_html( $info['country'] );
		}
		return implode( '<br />', $lines );
	}

	if ( ! array_key_exists( $field, $info ) ) {
		return '';
	}

	$val = (string) $info[ $field ];
	if ( '' === $val ) {
		return '';
	}

	if ( 'hours' === $field ) {
		return nl2br( esc_html( $val ) );
	}

	if ( $link ) {
		if ( 'phone' === $field ) {
			$tel = preg_replace( '/[^0-9+]/', '', $val );
			if ( '' !== $tel ) {
				return '<a href="' . esc_attr( 'tel:' . $tel ) . '">' . esc_html( $val ) . '</a>';
			}
		} elseif ( 'email' === $field ) {
			return '<a href="' . esc_attr( 'mailto:' . $val ) . '">' . esc_html( $val ) . '</a>';
		} elseif ( in_array( $field, array( 'website', 'facebook', 'instagram', 'tiktok', 'youtube', 'linkedin' ), true ) ) {
			return '<a href="' . esc_url( $val ) . '" target="_blank" rel="noopener">' . esc_html( $val ) . '</a>';
		}
	}

	return esc_html( $val );
}

// v2: Built-in 404 logger on template_redirect.
function brownie_log_404_request(): void {
	if ( ! is_404() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$settings = brownie_get_settings();
	if ( empty( $settings['log_404'] ) ) {
		return;
	}

	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
	if ( '' !== $ua && preg_match( '/(bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headless|curl|wget|python-requests|go-http-client)/i', $ua ) ) {
		return;
	}

	// v2-fix: clean_text keeps %C3%A9-style characters so "Create redirect" gets the real URI.
	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? Brownie_Adapters::clean_text( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( '' === $req_uri ) {
		return;
	}
	$path = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
	if ( preg_match( '/\.(css|js|jpg|jpeg|png|gif|webp|svg|ico|woff|woff2|ttf|eot|map|pdf|zip|xml|txt)$/i', $path ) ) {
		return;
	}

	// v2.2.2: Store only the path. Query strings can hold reset tokens, emails or tracking IDs.
	$uri  = substr( '' !== $path ? $path : '/', 0, 255 );
	$tkey = 'brownie_404_' . md5( $uri );
	if ( get_transient( $tkey ) ) {
		return;
	}
	set_transient( $tkey, 1, MINUTE_IN_SECONDS );

	$referer = '';
	if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
		$ref_raw   = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		$ref_parts = wp_parse_url( $ref_raw );
		if ( is_array( $ref_parts ) && ! empty( $ref_parts['host'] ) ) {
			// v2.2.2: Keep scheme, host and path only.
			$referer = substr( ( $ref_parts['scheme'] ?? 'https' ) . '://' . $ref_parts['host'] . ( $ref_parts['path'] ?? '/' ), 0, 255 );
		}
	}
	$now     = gmdate( 'Y-m-d H:i:s' );

	global $wpdb;
	$table = brownie_table_404();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO `{$table}` (uri, hits, first_seen, last_seen, referer) VALUES (%s, 1, %s, %s, %s)
			ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referer = IF(VALUES(referer) != '', VALUES(referer), referer)",
			$uri,
			$now,
			$now,
			$referer
		)
	);
}

// v2: D-ADMIN-04 "AI at work" admin-bar badge.
function brownie_admin_bar_badge( WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		return;
	}
	$ai_name = '';
	$active  = get_transient( 'brownie_ai_active' );
	if ( is_array( $active ) && ! empty( $active['ai_name'] ) ) {
		$ai_name = (string) $active['ai_name'];
	} else {
		global $wpdb;
		$jobs_table = brownie_table_jobs();
		// v2-fix: only recent AI jobs (a job the AI forgot to finish shouldn't show the badge forever).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$open_ai = $wpdb->get_var( $wpdb->prepare( "SELECT ai_name FROM `{$jobs_table}` WHERE status = %s AND ai_name NOT LIKE %s AND created_at >= %s ORDER BY id DESC LIMIT 1", 'open', $wpdb->esc_like( 'Manual:' ) . '%', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		if ( is_string( $open_ai ) && '' !== $open_ai ) {
			$ai_name = $open_ai;
		}
	}

	if ( '' === $ai_name ) {
		return;
	}

	$wp_admin_bar->add_node(
		array(
			'id'    => 'brownie-ai-active',
			'title' => '✨ ' . esc_html( sprintf( __( 'AI at work: %s', 'brownie' ), $ai_name ) ),
			'href'  => admin_url( 'admin.php?page=brownie-log&tab=changes' ),
		)
	);
}

// v2: Auto cache purge for posts changed by Brownie.
function brownie_maybe_purge_post( int $post_id ): void {
	$settings = brownie_get_settings();
	if ( empty( $settings['auto_purge'] ) ) {
		return;
	}
	try {
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_post', $post_id );
		}
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}
	} catch ( Throwable $e ) {
		unset( $e );
	}
}

/* ===================== SECTION 14: BOOT ===================== */

function brownie_boot(): void {
	// v2.2.2: Run the DB upgrade on init (priority 1), not plugins_loaded, so translations are not loaded too early.
	add_action( 'init', 'brownie_maybe_upgrade_db', 1 );
	Brownie_Guard::check_stale_inflight();

	register_shutdown_function( array( 'Brownie_Guard', 'on_shutdown' ) );

	add_action( 'brownie_cleanup', array( 'Brownie_Guard', 'check_stale_inflight' ) );
	add_action( 'brownie_cleanup', 'brownie_run_cleanup' );

	// Fire extension registration on init priority 5, before Brownie_MCP registers abilities.
	add_action( 'init', array( 'Brownie_Registry', 'load_extensions' ), 5 );
	add_action( 'update_option_brownie_settings', array( 'Brownie_Registry', 'reset_cache' ) );
	add_action( 'add_option_brownie_settings', array( 'Brownie_Registry', 'reset_cache' ) );

	// v2: Front-end extras hooks.
	add_shortcode( 'brownie_info', 'brownie_shortcode_info' );
	add_action( 'template_redirect', 'brownie_log_404_request' );
	add_action( 'admin_bar_menu', 'brownie_admin_bar_badge', 90 );

	add_action( 'rest_api_init', array( 'Brownie_REST', 'register_routes' ) );
	add_filter( 'rest_pre_dispatch', array( 'Brownie_App_Connections', 'guard_and_track_request' ), 1, 3 );
	// v2.1.3: Apply no-store/noindex headers even to pre-callback pair-route errors.
	add_filter( 'rest_post_dispatch', array( 'Brownie_App_Connections', 'protect_pair_response' ), PHP_INT_MAX, 3 );
	add_action( 'wp_create_application_password', array( 'Brownie_App_Connections', 'on_password_created' ), 10, 4 );
	add_action( 'wp_delete_application_password', array( 'Brownie_App_Connections', 'on_password_deleted' ), 10, 2 );
	Brownie_MCP::init();

	if ( is_admin() ) {
		add_action( 'admin_notices', array( 'Brownie_Guard', 'render_admin_notices' ) );
		Brownie_Admin::init();
		Brownie_Updater::init();
	} elseif ( defined( 'DOING_CRON' ) && DOING_CRON ) {
		Brownie_Updater::init();
	}
}

add_action( 'plugins_loaded', 'brownie_boot' );