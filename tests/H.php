<?php
require __DIR__.'/lib.php'; setup_users(); $ctx=['ai_name'=>'Test'];
as_user('admin');
$priv=wp_insert_post(['post_type'=>'page','post_title'=>'PrivPage','post_content'=>'secret text','post_status'=>'private']);
$pub=wp_insert_post(['post_type'=>'page','post_title'=>'PubPage','post_content'=>'public text','post_status'=>'publish']);
$er=get_role('editor'); remove_role('semi_editor'); $caps=$er->capabilities; unset($caps['read_private_pages'],$caps['read_private_posts']);
add_role('semi_editor','Semi Editor',$caps);
get_or_create_user('semi1','semi_editor'); get_or_create_user('editor1','editor');
as_user('semi1');
$c=fn($r)=>$r['error']['code']??($r['ok']?'ok':'?');
$r=Brownie_Core::run_tool('page-text',['post_id'=>$priv],$ctx); t('H1 semi page-text private forbidden',$c($r)==='forbidden',$r);
$r=Brownie_Core::run_tool('page-text',['post_id'=>$pub],$ctx); t('H2 semi page-text public ok',$c($r)==='ok',$c($r));
$r=Brownie_Core::run_tool('list-pages',['status'=>'private'],$ctx); t('H3 semi list private forbidden',$c($r)==='forbidden',$r);
$r=Brownie_Core::run_tool('list-pages',['status'=>'publish'],$ctx); t('H4 semi list publish ok',$c($r)==='ok',$c($r));
$r=Brownie_Core::run_tool('list-pages',['status'=>'draft'],$ctx); t('H5 semi list draft ok',$c($r)==='ok',$r);
as_user('editor1');
$r=Brownie_Core::run_tool('page-text',['post_id'=>$priv],$ctx); t('H6 editor page-text private ok',$c($r)==='ok',$c($r));
