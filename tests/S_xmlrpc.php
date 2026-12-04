<?php
// v2.4.1: Brownie Application Passwords are rejected through XML-RPC.
define( 'XMLRPC_REQUEST', true );
require '/home/claude/wptest/lib.php';
$_SERVER['SCRIPT_NAME'] = '/xmlrpc.php';
$_SERVER['REQUEST_URI'] = '/xmlrpc.php';
$u = get_users( array( 'number' => 1 ) )[0];
$e = apply_filters( 'wp_authenticate_application_password_errors', new WP_Error(), $u, array( 'app_id' => 'x', 'name' => 'Brownie AI' ), 'pw' );
t( 'S_xmlrpc brownie password gets scope error', $e instanceof WP_Error && in_array( 'brownie_app_password_scope', $e->get_error_codes(), true ) );
$e2 = apply_filters( 'wp_authenticate_application_password_errors', new WP_Error(), $u, array( 'app_id' => 'o', 'name' => 'Other' ), 'pw' );
t( 'S_xmlrpc other password untouched', ! $e2->has_errors() );
