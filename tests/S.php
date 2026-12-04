<?php
// v2.4.1 checks: bearer/app-password scope, MCP batch cap, HTTP pairing, Manual spoof, report snapshot, slug parity.
require '/home/claude/wptest/lib.php';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );

// Call a private static method of Brownie_App_Connections.
function call_priv( $m, $args = array() ) { $r = new ReflectionMethod( 'Brownie_App_Connections', $m ); $r->setAccessible( true ); return $r->invokeArgs( null, $args ); }
// Set a request context (script, uri, GET).
function ctx( $script, $uri, $get = array() ) { $_SERVER['SCRIPT_NAME'] = $script; $_SERVER['REQUEST_URI'] = $uri; $_GET = $get; $_POST = array(); }
function set_static( $prop, $val ) { $r = new ReflectionProperty( 'Brownie_App_Connections', $prop ); $r->setAccessible( true ); $r->setValue( null, $val ); }
function get_static( $prop ) { $r = new ReflectionProperty( 'Brownie_App_Connections', $prop ); $r->setAccessible( true ); return $r->getValue(); }
$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

// S1 prefix matching
ctx( '/index.php', $home . '/wp-json/brownie/v1/ping' );
t( 'S1a brownie route accepted', true === call_priv( 'is_brownie_rest_request' ) );
ctx( '/index.php', $home . '/wp-json/wp/v2/x/wp-json/brownie/v1' );
t( 'S1b embedded brownie path rejected', false === call_priv( 'is_brownie_rest_request' ) );
ctx( '/index.php', $home . '/wp-json/brownie/v1evil' );
t( 'S1c lookalike suffix rejected', false === call_priv( 'is_brownie_rest_request' ) );
ctx( '/index.php', '/?rest_route=/brownie/v1/ping', array( 'rest_route' => '/brownie/v1/ping' ) );
t( 'S1d rest_route GET on index.php accepted', true === call_priv( 'is_brownie_rest_request' ) );
ctx( '/wp-admin/admin-ajax.php', '/wp-admin/admin-ajax.php?rest_route=/brownie/v1/ping', array( 'rest_route' => '/brownie/v1/ping' ) );
t( 'S1e rest_route on admin-ajax.php rejected', false === call_priv( 'is_brownie_rest_request' ) );
ctx( '/wp-login.php', '/wp-login.php' );
t( 'S1f wp-login.php is non-REST entry', true === call_priv( 'is_non_rest_entry_point' ) );
ctx( '/index.php', '/wp-admin/options.php' );
t( 'S1g wp-admin path is non-REST entry', true === call_priv( 'is_non_rest_entry_point' ) );

// S1 bearer refusal outside Brownie routes, no refusal on the Brownie route
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer brn1_notarealtoken';
ctx( '/index.php', $home . '/wp-json/wp/v2/posts' );
$res = Brownie_App_Connections::authenticate_bearer_token( 0 );
$err = get_static( 'bearer_auth_error' );
t( 'S1h bearer on non-Brownie REST route refused', 0 === $res && $err instanceof WP_Error && 'brownie_app_password_scope' === $err->get_error_code() );
ctx( '/index.php', $home . '/wp-json/brownie/v1/ping' );
Brownie_App_Connections::authenticate_bearer_token( 0 );
$err = get_static( 'bearer_auth_error' );
t( 'S1i bearer on Brownie route is not scope-refused', ! ( $err instanceof WP_Error ) || 'brownie_app_password_scope' !== $err->get_error_code() );
unset( $_SERVER['HTTP_AUTHORIZATION'] );
set_static( 'bearer_auth_error', null );

// S2 application password scope filter
$item = array( 'app_id' => 'x', 'name' => 'Brownie AI' );
ctx( '/index.php', $home . '/wp-json/wp/v2/posts' );
$e = Brownie_App_Connections::filter_app_password_scope( new WP_Error(), $admin, $item, 'pw' );
t( 'S2a brownie password refused outside Brownie routes', in_array( 'brownie_app_password_scope', $e->get_error_codes(), true ) );
ctx( '/index.php', $home . '/wp-json/brownie/v1/tools' );
$e = Brownie_App_Connections::filter_app_password_scope( new WP_Error(), $admin, $item, 'pw' );
t( 'S2b brownie password allowed on Brownie route', ! $e->has_errors() );
ctx( '/index.php', $home . '/wp-json/wp/v2/posts' );
$e = Brownie_App_Connections::filter_app_password_scope( new WP_Error(), $admin, array( 'app_id' => 'other', 'name' => 'Other' ), 'pw' );
t( 'S2c non-Brownie password untouched', ! $e->has_errors() );
t( 'S2d filter registered', false !== has_filter( 'wp_authenticate_application_password_errors', array( 'Brownie_App_Connections', 'filter_app_password_scope' ) ) );

// S3 MCP batch cap
ctx( '/index.php', $home . '/wp-json/brownie/v1/mcp' );
function mcp_batch( $n ) {
	$msgs = array();
	for ( $i = 1; $i <= $n; $i++ ) { $msgs[] = array( 'jsonrpc' => '2.0', 'id' => $i, 'method' => 'ping' ); }
	$req = new WP_REST_Request( 'POST', '/brownie/v1/mcp' );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( $msgs ) );
	return Brownie_MCP_Server::handle_request( $req );
}
$r21 = mcp_batch( 21 ); $d21 = $r21->get_data();
t( 'S3a 21-message batch gets 400 and -32600', 400 === $r21->get_status() && -32600 === ( $d21['error']['code'] ?? 0 ), $d21 );
t( 'S3b 20-message batch not refused', 400 !== mcp_batch( 20 )->get_status() );

// S6 HTTP pairing helper (home_url host is swapped through the option filter)
function pair_for( $url ) { $f = function () use ( $url ) { return $url; }; add_filter( 'pre_option_home', $f ); $v = Brownie_App_Connections::http_pairing_allowed(); remove_filter( 'pre_option_home', $f ); return $v; }
t( 'S6a localhost allowed', true === pair_for( 'http://localhost' ) );
t( 'S6b private IP allowed', true === pair_for( 'http://192.168.1.20' ) && true === pair_for( 'http://site.test' ) );
$local_env = 'local' === wp_get_environment_type() || is_ssl();
t( 'S6c public host and public IP refused over HTTP', $local_env || ( false === pair_for( 'http://example.com' ) && false === pair_for( 'http://8.8.8.8' ) ), $local_env ? 'skipped (local env)' : '' );

// S7 Manual spoof and B4 snapshot
$att = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'S img', 'post_status' => 'inherit' ) );
$s = brownie_get_settings(); $s['tools']['images-update'] = true; $s['paused'] = false; brownie_update_settings( $s );
function last_ai_name() { global $wpdb; return (string) $wpdb->get_var( 'SELECT ai_name FROM ' . brownie_table_log() . " WHERE tool='images-update' ORDER BY id DESC LIMIT 1" ); }
set_static( 'active_connection_uuid', 'fake-uuid' );
set_transient( 'brownie_report_snapshot', array( 'x' => 1 ), 600 );
$res = Brownie_Core::run_tool( 'images-update', array( 'images' => array( array( 'id' => $att, 'alt' => 'S alt ' . wp_rand() ) ) ), array( 'ai_name' => 'Manual: Fake Human' ) );
t( 'S7a write ran', ! empty( $res['ok'] ), $res['error'] ?? '' );
t( 'S7b spoofed Manual name rewritten for connection', 0 === strpos( last_ai_name(), 'AI: Fake Human' ), last_ai_name() );
t( 'B4 snapshot transient cleared after write', false === get_transient( 'brownie_report_snapshot' ) );
set_static( 'active_connection_uuid', '' );
Brownie_Core::run_tool( 'images-update', array( 'images' => array( array( 'id' => $att, 'alt' => 'S alt ' . wp_rand() ) ) ), array( 'ai_name' => 'Manual: Dashboard' ) );
t( 'S7c dashboard Manual name unchanged', 0 === strpos( last_ai_name(), 'Manual: Dashboard' ), last_ai_name() );
wp_delete_attachment( $att, true );

// S8 slug parity PHP vs Python
foreach ( array( 'mustangbranding.ca', 'www.Example.co.uk' ) as $h ) {
	$py = trim( (string) shell_exec( 'cd /home/claude/wptest/skill && python3 -c ' . escapeshellarg( 'import brownie_pair as b,sys; print(b.slugify("https://" + sys.argv[1] + "/"))' ) . ' ' . escapeshellarg( $h ) ) );
	t( 'S8 slug parity ' . $h, Brownie_App_Connections::site_slug_for_host( $h ) === $py && '' !== $py, array( Brownie_App_Connections::site_slug_for_host( $h ), $py ) );
}
