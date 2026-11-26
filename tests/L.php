<?php
require __DIR__.'/lib.php'; global $wpdb; wp_set_current_user(1); wp_defer_term_counting(true);
$have=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' AND post_title LIKE 'Bulk %'");
for($i=$have;$i<450;$i++) wp_insert_post(['post_type'=>'page','post_title'=>"Bulk $i",'post_status'=>'publish','post_content'=>'c']);
$total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish'");
as_user('admin');
$t0=microtime(true);
$r=Brownie_Core::run_tool('seo-list',['post_type'=>'page','only_issues'=>true,'per_page'=>100,'page'=>5],['ai_name'=>'T']);
$d=$r['data']??[]; $exp=max(0,min(100,$total-400));
t('L1 seo-list only_issues p5', ($r['ok']??false) && $d['total']===$total && count($d['items'])===$exp && $d['total_pages']===(int)ceil($total/100), ['total_pub_pages'=>$total,'total'=>$d['total']??null,'items'=>count($d['items']??[]),'expected'=>$exp,'tp'=>$d['total_pages']??null,'sec'=>round(microtime(true)-$t0,1)]);
$r=Brownie_Core::run_tool('seo-list',['post_type'=>'page','only_issues'=>false,'per_page'=>100,'page'=>5],['ai_name'=>'T']); $d=$r['data']??[];
t('L2 seo-list all p5', ($r['ok']??false) && $d['total']===$total && count($d['items'])===$exp, ['total'=>$d['total']??null,'items'=>count($d['items']??[]),'err'=>$r['error']??null]);
$r=Brownie_Core::run_tool('seo-list',['post_type'=>'page','only_issues'=>true,'per_page'=>100,'page'=>1],['ai_name'=>'T']); $d=$r['data']??[];
t('L3 p1 count',count($d['items'])===100,count($d['items']));
$r=Brownie_Core::run_tool('oversized-images',[],['ai_name'=>'T']); t('L4 oversized-images',($r['ok']??false),$r);
