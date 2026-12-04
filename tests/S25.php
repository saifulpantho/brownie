<?php
// v2.5.0 checks: Brownie bearer tokens verify against WordPress 6.8+ fast-hashed Application Passwords.
require '/home/claude/wptest/lib.php';

// Read the last bearer error stored by Brownie_App_Connections.
function bearer_err() { $r = new ReflectionProperty( 'Brownie_App_Connections', 'bearer_auth_error' ); $r->setAccessible( true ); return $r->getValue(); }
// Clear the stored bearer error and authenticated uuid between checks.
function reset_bearer() { foreach ( array( 'bearer_auth_error' => null, 'authenticated_bearer_uuid' => '' ) as $p => $v ) { $r = new ReflectionProperty( 'Brownie_App_Connections', $p ); $r->setAccessible( true ); $r->setValue( null, $v ); } }
// Simulate a Brownie REST request carrying the given bearer token.
function send_bearer( $token ) {
	$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	$_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['REQUEST_URI'] = $home . '/wp-json/brownie/v1/ping'; $_GET = array(); $_POST = array();
	$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
	reset_bearer();
	return Brownie_App_Connections::authenticate_bearer_token( 0 );
}

$login = 's25_editor';
$uid   = get_or_create_user( $login, 'editor' );
$pw1   = WP_Application_Passwords::create_new_application_password( $uid, array( 'name' => 'S25 Brownie', 'app_id' => BROWNIE_DSH_APP_ID ) );
$pw2   = WP_Application_Passwords::create_new_application_password( $uid, array( 'name' => 'S25 Brownie 2', 'app_id' => BROWNIE_DSH_APP_ID ) );
$pw3   = WP_Application_Passwords::create_new_application_password( $uid, array( 'name' => 'S25 Other', 'app_id' => 'aaaaaaaa-0000-0000-0000-000000000000' ) );

// (a) valid Brownie password authenticates
t( 'S25a valid brownie token returns user id', $uid === send_bearer( Brownie_App_Connections::encode_bearer_token( $login, $pw1[0] ) ) );
// (b) wrong secret refused
$res = send_bearer( Brownie_App_Connections::encode_bearer_token( $login, 'WrongSecretWrongSecret1234' ) );
$err = bearer_err();
t( 'S25b wrong secret refused', 0 === $res && $err instanceof WP_Error && 'brownie_invalid_token' === $err->get_error_code() );
// (c) revoked password refused
WP_Application_Passwords::delete_application_password( $uid, $pw2[1]['uuid'] );
$res = send_bearer( Brownie_App_Connections::encode_bearer_token( $login, $pw2[0] ) );
$err = bearer_err();
t( 'S25c revoked password refused', 0 === $res && $err instanceof WP_Error && 'brownie_invalid_token' === $err->get_error_code() );
// (d) non-Brownie password refused
$res = send_bearer( Brownie_App_Connections::encode_bearer_token( $login, $pw3[0] ) );
$err = bearer_err();
t( 'S25d non-brownie password refused', 0 === $res && $err instanceof WP_Error && 'brownie_invalid_token' === $err->get_error_code() );

// Clean up created passwords and user.
unset( $_SERVER['HTTP_AUTHORIZATION'] );
WP_Application_Passwords::delete_all_application_passwords( $uid );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );
