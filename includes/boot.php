<?php
// Brownie for WordPress: Boot.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===================== SECTION 14: BOOT ===================== */

// Initialize Brownie database checks, guards, REST/MCP endpoints, shortcodes, and admin screens.
function brownie_boot(): void {
	add_action( 'init', 'brownie_maybe_upgrade_db', 1 );
	Brownie_Guard::check_stale_inflight();

	register_shutdown_function( array( 'Brownie_Guard', 'on_shutdown' ) );

	add_action( 'brownie_cleanup', array( 'Brownie_Guard', 'check_stale_inflight' ) );
	add_action( 'brownie_cleanup', 'brownie_run_cleanup' );

	add_action( 'init', array( 'Brownie_Registry', 'load_extensions' ), 5 );
	add_action( 'update_option_brownie_settings', array( 'Brownie_Registry', 'reset_cache' ) );
	add_action( 'add_option_brownie_settings', array( 'Brownie_Registry', 'reset_cache' ) );

	add_shortcode( 'brownie_info', 'brownie_shortcode_info' );
	add_action( 'template_redirect', 'brownie_log_404_request' );
	add_action( 'admin_bar_menu', 'brownie_admin_bar_badge', 90 );

	add_filter( 'determine_current_user', array( 'Brownie_App_Connections', 'authenticate_bearer_token' ), 20 );
	add_filter( 'rest_authentication_errors', array( 'Brownie_App_Connections', 'filter_rest_authentication_errors' ), 20 );
	// Keep Brownie tokens and Application Passwords inside Brownie REST routes only.
	add_filter( 'wp_authenticate_application_password_errors', array( 'Brownie_App_Connections', 'filter_app_password_scope' ), 10, 4 );
	add_action( 'admin_init', array( 'Brownie_App_Connections', 'block_bearer_outside_rest' ), 0 );
	add_action( 'init', array( 'Brownie_App_Connections', 'block_bearer_outside_rest' ), 0 );
	add_action( 'rest_api_init', array( 'Brownie_REST', 'register_routes' ) );
	add_filter( 'rest_pre_dispatch', array( 'Brownie_App_Connections', 'guard_and_track_request' ), 1, 3 );
	add_filter( 'rest_post_dispatch', array( 'Brownie_App_Connections', 'protect_pair_response' ), PHP_INT_MAX, 3 );
	add_action( 'wp_create_application_password', array( 'Brownie_App_Connections', 'on_password_created' ), 10, 4 );
	add_action( 'wp_delete_application_password', array( 'Brownie_App_Connections', 'on_password_deleted' ), 10, 2 );
	Brownie_MCP::init();

	if ( is_admin() ) {
		add_action( 'admin_notices', array( 'Brownie_Guard', 'render_admin_notices' ) );
		Brownie_Admin::init();
		// Live pairing-key status check used by the Connections wizard.
		add_action( 'wp_ajax_brownie_pairing_status', array( 'Brownie_App_Connections', 'ajax_pairing_status' ) );
		Brownie_Updater::init();
	} elseif ( defined( 'DOING_CRON' ) && DOING_CRON ) {
		Brownie_Updater::init();
	}
}

add_action( 'plugins_loaded', 'brownie_boot' );
