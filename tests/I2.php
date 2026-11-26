<?php
require __DIR__.'/lib.php'; setup_users(); as_user('editor1');
global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%brownie_lnk_%'");
$r=Brownie_Core::run_tool('broken-links',['post_type'=>'post','include_external'=>true,'per_page'=>20],['ai_name'=>'T']);
echo json_encode($r)."\n";
$r=wp_safe_remote_head('http://127.0.0.1:9/x'); echo is_wp_error($r)?$r->get_error_message():'?', "\n";
