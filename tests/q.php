<?php require __DIR__.'/lib.php'; global $wpdb; foreach($wpdb->get_results("SELECT id,tool,object_type,status,message,undone_at FROM ".brownie_table_log(),ARRAY_A) as $r) echo json_encode($r)."\n";
