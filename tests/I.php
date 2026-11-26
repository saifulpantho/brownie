<?php
require __DIR__.'/lib.php'; setup_users(); as_user('editor1');
global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%brownie_lnk_%'");
wp_set_current_user(1);
$pid=wp_insert_post(['post_type'=>'post','post_title'=>'LinkPost','post_status'=>'publish','post_content'=>'<a href="http://127.0.0.1:9/x">x</a> <a href="https://example.com/">y</a> <a href="http://localhost:8080/nope-page">z</a>']);
as_user('editor1');
$reqs=[];
add_filter('pre_http_request',function($pre,$args,$url) use(&$reqs){ $reqs[]=['url'=>$url,'method'=>$args['method']??'','reject_unsafe_urls'=>$args['reject_unsafe_urls']??null]; return ['headers'=>[],'body'=>'ok','response'=>['code'=>200,'message'=>'OK'],'cookies'=>[],'filename'=>null];},10,3);
$r=Brownie_Core::run_tool('broken-links',['post_type'=>'post','include_external'=>true,'per_page'=>20],['ai_name'=>'T']);
echo json_encode($r)."\n"; echo json_encode($reqs)."\n";
$ext=array_filter($reqs,fn($q)=>strpos($q['url'],'example.com'));
t('I1 external requests reject_unsafe_urls',$ext && !array_filter($reqs,fn($q)=>$q['reject_unsafe_urls']!==true),$reqs);
