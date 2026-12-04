<?php
/**
 * Plugin Name: Brownie
 * Description: Your AI's little magic helper inside WordPress. Gives AI assistants safe, simple tools for SEO, redirects and site health — every change logged and easy to undo.
 * Version: 2.5.0
 * Author: Saiful Pantho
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

// Define core version, file path, database schema version, and DSH app identifier.
define( 'BROWNIE_VERSION', '2.5.0' );
define( 'BROWNIE_FILE', __FILE__ );
define( 'BROWNIE_DB_VERSION', '2.2.2' );
define( 'BROWNIE_DSH_APP_ID', '8c10c7bf-e96b-4b5e-96b4-3a2eab5b6b21' );

// Stop loading Brownie early if the emergency disable flag is enabled in wp-config.php.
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

// Load Brownie's parts in order (each file is one section of the plugin; see README.md for the map).
foreach ( array( 'install', 'registry', 'safety-core', 'extension-api', 'self-protection', 'adapters', 'read-tools', 'write-tools', 'rest-and-mcp', 'abilities', 'admin-home', 'admin-seo-redirects', 'admin-health-connections', 'admin-tools-settings', 'updater', 'front-end', 'boot' ) as $brownie_part ) {
	require_once __DIR__ . '/includes/' . $brownie_part . '.php';
}
unset( $brownie_part );
