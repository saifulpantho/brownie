<?php
require __DIR__.'/lib.php'; as_user('admin'); global $wpdb;
$pid=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' ORDER BY ID LIMIT 1");
set_error_handler(function($no,$str,$file,$line){ echo "  PHPWARN[$no] $str @ $file:$line\n"; return false; });
$fails=0;
foreach(Brownie_Registry::get_tools() as $tid=>$tool){ $id=$tid;
  if($tool['kind']!=='read') continue;
  $args=[]; $sch=$tool['input_schema']; foreach(($sch['required']??[]) as $req){ $p=(array)($sch['properties'][$req]??[]); $ty=$p['type']??'string'; $args[$req]= (strpos($req,'id')!==false||$ty==='integer')?$pid:($ty==='array'?[]:'x'); }
  try{ $r=Brownie_Core::run_tool($id,$args,['ai_name'=>'T']); }catch(Throwable $e){ echo "FAIL M $id THROW ".$e->getMessage()."\n"; $fails++; continue; }
  $ok=is_array($r)&&array_key_exists('ok',$r);
  if(!$ok) $fails++;
  echo ($ok?'PASS':'FAIL')." M $id req=".json_encode($sch['required']??[])." ok=".json_encode($r['ok']??null)." ".(empty($r['ok'])?json_encode($r['error']??null):'')."\n";
}
// write flow
$pid=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' ORDER BY ID LIMIT 1");
echo json_encode(Brownie_Registry::get_tool('seo-update')['input_schema'])."\n";
$r=Brownie_Core::run_tool('seo-update',['post_id'=>$pid,'title'=>'T','description'=>'D','dry_run'=>true],['ai_name'=>'T']); echo "seo-update dry: ".json_encode($r)."\n";
$r=Brownie_Core::run_tool('job-start',['label'=>'smoke'],['ai_name'=>'T']); echo json_encode($r)."\n"; $jid=$r['data']['job_id']??'';
add_filter('pre_http_request',fn()=>['headers'=>[],'body'=>str_repeat('x',800),'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[],'filename'=>null]);
$r=Brownie_Core::run_tool('job-finish',['job_id'=>$jid],['ai_name'=>'T']); echo "job-finish: ".json_encode($r)."\n";
