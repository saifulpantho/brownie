<?php
// v2.3.0: unused-images must detect IDs inside a WooCommerce gallery list on any database (no FIND_IN_SET).
require __DIR__ . '/lib.php';
global $wpdb;
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );
$s = brownie_get_settings(); $s['tools']['unused-images'] = true; brownie_update_settings( $s );
$prod = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'R gallery holder' ) );
$ids = array();
for ( $i = 0; $i < 4; $i++ ) {
	$ids[] = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'R img ' . $i, 'post_status' => 'inherit' ) );
}
// gallery: first, middle, last; $ids[3] is NOT in the gallery
update_post_meta( $prod, '_product_image_gallery', $ids[0] . ',99999,' . $ids[1] . ',88888,' . $ids[2] );
$res = Brownie_Core::run_tool( 'unused-images', array( 'per_page' => 100 ), array( 'ai_name' => 'Test' ) );
$found = array();
if ( ! empty( $res['ok'] ) ) {
	foreach ( (array) ( $res['data']['items'] ?? array() ) as $it ) { $found[] = (int) ( $it['id'] ?? 0 ); }
}
t( 'R1 unused-images runs', ! empty( $res['ok'] ), $res['error'] ?? '' );
t( 'R2 gallery first/middle/last not reported unused', ! in_array( $ids[0], $found, true ) && ! in_array( $ids[1], $found, true ) && ! in_array( $ids[2], $found, true ), $found );
t( 'R3 image outside gallery reported unused', in_array( $ids[3], $found, true ), $found );
foreach ( $ids as $id ) { wp_delete_attachment( $id, true ); }
wp_delete_post( $prod, true );
