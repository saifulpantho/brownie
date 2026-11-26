<?php
require __DIR__.'/lib.php'; global $wpdb,$wp_query; $t=brownie_table_404();
$wpdb->query("DELETE FROM $t"); delete_transient('brownie_404_'.md5('/missing-page'));
$s=brownie_get_settings(); $s['log_404']=true; brownie_update_settings($s);
$_SERVER['REQUEST_URI']='/missing-page?token=abc&email=a@b.com'; $_SERVER['HTTP_REFERER']='https://google.com/search?q=secret'; unset($_SERVER['HTTP_USER_AGENT']);
$wp_query->set_404(); 
brownie_log_404_request();
$rows=$wpdb->get_results("SELECT uri,hits,referer FROM $t",ARRAY_A);
t('J 404 stored sanitized', count($rows)===1 && $rows[0]['uri']==='/missing-page' && $rows[0]['referer']==='https://google.com/search', $rows);
delete_transient('brownie_404_'.md5('/missing-page')); brownie_log_404_request();
$rows=$wpdb->get_results("SELECT uri,hits,referer FROM $t",ARRAY_A);
t('J2 duplicate increments hits', count($rows)===1 && (int)$rows[0]['hits']===2, $rows);
