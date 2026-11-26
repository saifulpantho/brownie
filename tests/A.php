<?php
require __DIR__.'/lib.php'; global $wpdb;
$names=[brownie_table_jobs(),brownie_table_log(),brownie_table_404()];
$all=$wpdb->get_col("SHOW TABLES");
$missing=array_filter($names,fn($n)=>!in_array($n,$all));
$cols=array_column($wpdb->get_results("SHOW COLUMNS FROM ".brownie_table_log(),ARRAY_A),'Field');
t('A1 tables+object_key', !$missing && in_array('object_key',$cols), ['missing'=>$missing]);
t('A2 db version', get_option('brownie_db_version')==='2.2.2' && BROWNIE_VERSION==='2.3.0', [get_option('brownie_db_version'),BROWNIE_VERSION]);
$t=brownie_table_404();
$wpdb->query("DELETE FROM $t");
update_option('brownie_db_version','2.1.3');
$now=current_time('mysql',true);
$wpdb->insert($t,['uri'=>'/a?token=x','hits'=>1,'first_seen'=>$now,'last_seen'=>$now]);
$wpdb->insert($t,['uri'=>'/b','hits'=>1,'first_seen'=>$now,'last_seen'=>$now]);
brownie_maybe_upgrade_db();
$rows=$wpdb->get_col("SELECT uri FROM $t");
t('A3 upgrade path', $rows===['/b'] && get_option('brownie_db_version')==='2.2.2', ['rows'=>$rows,'ver'=>get_option('brownie_db_version')]);
