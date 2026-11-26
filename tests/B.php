<?php
require __DIR__.'/lib.php';
$ids=['tc-list','tc-update','tc-raw','tc-wperror','tc-string','tc-del','tc-extra'];
$s=brownie_get_settings(); $s['approved_plugins']=[]; foreach($ids as $i) unset($s['tools'][$i]); update_option('brownie_settings',$s); delete_option('tc_calls'); reload_registry();
$present=array_intersect($ids,Brownie_Registry::get_tool_ids());
t('B1 none before approval',!$present,$present);
$s=brownie_get_settings(); $s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s); reload_registry();
$tids=Brownie_Registry::get_tool_ids();
$missing=array_diff($ids,$tids); $bad=array_intersect(['tc-weak','tc-weakwrite','tc_underscore','tc-hijack','ni-tool'],$tids);
t('B2 present/absent',!$missing && !$bad,['missing'=>$missing,'bad'=>$bad]);
$st=brownie_get_settings()['tools']; $on=array_filter($ids,fn($i)=>!empty($st[$i]));
t('B3 default OFF',count($on)===0,['on'=>$on,'keys_present'=>array_values(array_intersect($ids,array_keys($st)))]);
$ext=Brownie_Registry::get_registered_extensions();
t('B4 other-plugin refused',array_keys($ext)===['test-companion/test-companion.php'] && $ext['test-companion/test-companion.php']['can_undo']==='tc_can_undo' && get_option('op_results')===[false,false],['exts'=>array_keys($ext),'can_undo'=>$ext['test-companion/test-companion.php']['can_undo'],'op'=>get_option('op_results'),'tools'=>array_keys($ext['test-companion/test-companion.php']['tools'])]);
foreach($ids as $i) $st[$i]=true; $s=brownie_get_settings(); $s['tools']=$st; brownie_update_settings($s);
$st=brownie_get_settings()['tools'];
t('B5 switched on persisted',!array_diff($ids,array_keys(array_filter($st))),'');
