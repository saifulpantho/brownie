<?php
require __DIR__.'/lib.php';
$s=brownie_get_settings(); foreach(Brownie_Registry::get_tool_ids() as $i) $s['tools'][$i]=true; 
$s['log_404']=true; brownie_update_settings($s);
echo json_encode(array_keys(array_filter(brownie_get_settings()['tools'])))."\n"; echo json_encode(array_keys(brownie_get_settings()))."\n";
