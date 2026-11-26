<?php
require __DIR__.'/lib.php'; global $wpdb; wp_set_current_user(1);
function fake($code,$body,$sleep=0){ return function($pre,$args,$url) use($code,$body,$sleep){ if($sleep) sleep($sleep); return ['headers'=>[],'body'=>$body,'response'=>['code'=>$code,'message'=>''],'cookies'=>[],'filename'=>null]; }; }
$f=fake(404,'nope'); add_filter('pre_http_request',$f,10,3);
$n=null; $r=Brownie_Guard::check_url('http://localhost:8080/x',false,$n); t('K1a 404 must_exist=false ok',$r==='',$r);
$r=Brownie_Guard::check_url('http://localhost:8080/x',true,$n); echo "  (404 must_exist=true => '$r')\n";
remove_filter('pre_http_request',$f,10);
$f=fake(200,'x'); add_filter('pre_http_request',$f,10,3); $r=Brownie_Guard::check_url('http://localhost:8080/x',false,$n); t('K1b 200 short body fails',$r!=='',$r); remove_filter('pre_http_request',$f,10);
$f=fake(500,str_repeat('a',900)); add_filter('pre_http_request',$f,10,3); $r=Brownie_Guard::check_url('http://localhost:8080/x',false,$n); t('K1c 500 fails',$r!=='',$r); remove_filter('pre_http_request',$f,10);
// posts
$ids=[]; for($i=0;$i<5;$i++) $ids[]=wp_insert_post(['post_title'=>"WD$i",'post_status'=>'publish','post_content'=>'x']);
function mkjob($ids){ $j=Brownie_Core::create_job('wd','T',1); foreach($ids as $id) Brownie_Core::insert_log(['job_id'=>$j,'tool'=>'seo-update','object_type'=>'post','object_id'=>$id,'field'=>'title','old_value'=>'a','new_value'=>'b','ai_name'=>'T','user_id'=>1,'status'=>'applied']); return $j; }
$j=mkjob($ids);
$good=str_repeat('<p>good page</p>',50);
add_filter('brownie_watchdog_time_budget',fn()=>1);
$f=fake(200,$good,2); add_filter('pre_http_request',$f,10,3);
$t0=microtime(true); $res=Brownie_Guard::run_watchdog($j); $el=microtime(true)-$t0;
remove_filter('pre_http_request',$f,10);
$paused=brownie_get_settings()['paused'];
$st=$wpdb->get_col($wpdb->prepare("SELECT status FROM ".brownie_table_log()." WHERE job_id=%s",$j));
t('K2 time budget', $el<30 && !empty($res['skipped']) && $paused===false && array_unique($st)===['applied'], ['elapsed'=>round($el,1),'passed'=>$res['passed'],'inconclusive'=>$res['inconclusive'],'skipped'=>count($res['skipped']),'checked'=>count($res['urls']),'paused'=>$paused,'statuses'=>array_unique($st)]);
remove_all_filters('brownie_watchdog_time_budget');
$j2=mkjob($ids); $f=fake(200,$good); add_filter('pre_http_request',$f,10,3);
$res=Brownie_Guard::run_watchdog($j2);
t('K3 normal pass', $res['passed']===true && empty($res['skipped']), ['passed'=>$res['passed'],'urls'=>count($res['urls']),'skipped'=>$res['skipped']]);
