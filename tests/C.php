<?php
require __DIR__.'/lib.php'; global $wpdb;
setup_users(); $eid=as_user('editor1');
$jobs=brownie_table_jobs(); $log=brownie_table_log();
$ctx=['ai_name'=>'Test'];
$jb=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jobs");
update_option('tc_records',['k1'=>'orig']); delete_option('tc_raw_written'); delete_option('tc_calls');
$r=Brownie_Core::run_tool('tc-raw',['dry_run'=>true],$ctx);
$ja=(int)$wpdb->get_var("SELECT COUNT(*) FROM $jobs");
t('C1 tc-raw dry_run refused', empty($r['ok']) && ($r['error']['code']??$r['code']??'')==='dry_run_unsupported' && $jb===$ja && get_option('tc_raw_written')===false && get_option('tc_records')===['k1'=>'orig'], $r);
$r=Brownie_Core::run_tool('tc-update',['key'=>'k1','value'=>'new','dry_run'=>true],$ctx);
$row=$wpdb->get_row("SELECT * FROM $log WHERE tool='tc-update' ORDER BY id DESC LIMIT 1",ARRAY_A);
t('C2 tc-update dry_run', ($r['ok']??false) && ($r['data']['changes'][0]['status']??'')==='dry_run' && get_option('tc_records')['k1']==='orig' && $row && $row['status']==='dry_run' && $row['object_key']==='k1', ['res'=>$r,'row'=>$row]);
$r=Brownie_Core::run_tool('tc-update',['key'=>'k1','value'=>'new'],$ctx);
$row=$wpdb->get_row("SELECT * FROM $log WHERE tool='tc-update' ORDER BY id DESC LIMIT 1",ARRAY_A);
t('C3 tc-update real', ($r['ok']??false) && get_option('tc_records')['k1']==='new' && $row['status']==='applied' && $row['object_key']==='k1' && $row['object_type']==='tc_record', ['res'=>$r,'row'=>$row]);
$cid=(int)$row['id'];
update_option('tc_calls',[]);
$u=Brownie_Core::undo_change($cid,'Test',$eid);
$calls=get_option('tc_calls');
$lastok=true; foreach($calls as $c){ if(in_array($c['fn'],['can_undo','read_object','write_object']) && end($c['args'])!=='k1') $lastok=false; }
$fns=array_column($calls,'fn');
t('C4 undo', ($u['ok']??false) && get_option('tc_records')['k1']==='orig' && $lastok && in_array('can_undo',$fns)&&in_array('read_object',$fns)&&in_array('write_object',$fns), ['undo'=>$u,'calls'=>$calls]);
