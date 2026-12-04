<?php
// v2.4.1: a Brownie bearer token is refused when the request is an AJAX call.
define( 'DOING_AJAX', true );
require '/home/claude/wptest/lib.php';
$_SERVER['SCRIPT_NAME'] = '/wp-admin/admin-ajax.php';
$_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php?action=x';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer brn1_notarealtoken';
$res = Brownie_App_Connections::authenticate_bearer_token( 0 );
$r = new ReflectionProperty( 'Brownie_App_Connections', 'bearer_auth_error' ); $r->setAccessible( true ); $err = $r->getValue();
t( 'S_ajax bearer refused on AJAX request', 0 === $res && $err instanceof WP_Error && 'brownie_app_password_scope' === $err->get_error_code() );
