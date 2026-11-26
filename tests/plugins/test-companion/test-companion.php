<?php
/* Plugin Name: Test Companion */
function tc_log_call($n,$a){ $l=get_option('tc_calls',[]); $l[]=['fn'=>$n,'args'=>$a]; update_option('tc_calls',$l,false); }
function tc_can_undo(...$a){ tc_log_call('can_undo',$a); return true; }
function tc_read_object($t,$id,$f,$k=''){ tc_log_call('read_object',func_get_args()); $r=get_option('tc_records',[]); return (string)($r[$k]??''); }
function tc_write_object($t,$id,$f,$v,$k=''){ tc_log_call('write_object',func_get_args()); $r=get_option('tc_records',[]); $r[$k]=$v; update_option('tc_records',$r,false); return true; }
function tc_watchdog_urls(...$a){ tc_log_call('watchdog_urls',$a); return []; }
function tc_count_changes(...$a){ tc_log_call('count_changes',$a); return 1; }
function tc_t_list($a,$c){ return Brownie_Extension_API::ok(['records'=>get_option('tc_records',[])]); }
function tc_t_update($a,$c){
  $key=$a['key']; 
  $res=Brownie_Extension_API::change($c,['object_type'=>'tc_record','object_key'=>$key,'field'=>'value','new_value'=>$a['value'],
   'read'=>function() use($key){$r=get_option('tc_records',[]);return (string)($r[$key]??'');},
   'write'=>function($v) use($key){$r=get_option('tc_records',[]);$r[$key]=$v;update_option('tc_records',$r,false);return true;}]);
  if(is_wp_error($res)) return $res;
  return Brownie_Extension_API::ok(['changes'=>[$res]]);
}
function tc_t_raw($a,$c){ update_option('tc_raw_written',time()); $r=get_option('tc_records',[]); $r['raw']='written'; update_option('tc_records',$r,false); return Brownie_Extension_API::ok(['done'=>true]); }
function tc_t_wperror($a,$c){ return new WP_Error('tc_fail','boom'); }
function tc_t_string($a,$c){ return 'hello'; }
function tc_t_weak($a,$c){ return Brownie_Extension_API::ok([]); }
function tc_t_del($a,$c){ return Brownie_Extension_API::ok([]); }
function tc_t_extra($a,$c){ return Brownie_Extension_API::ok(['received'=>$a]); }
add_action('brownie_register_extensions', function(){
  $t=function($cb,$kind,$cap,$extra=[]){return array_merge(['callback'=>$cb,'kind'=>$kind,'capability'=>$cap,'label'=>$cb,'description'=>'d'],$extra);};
  Brownie_Registry::register_extension([
   'plugin'=>plugin_basename(__FILE__),'name'=>'Test Companion','description'=>'tc','object_types'=>['tc_record'],
   'can_undo'=>'tc_can_undo','read_object'=>'tc_read_object','write_object'=>'tc_write_object','watchdog_urls'=>'tc_watchdog_urls','count_changes'=>'tc_count_changes',
   'tools'=>[
    'tc-list'=>$t('tc_t_list','read','edit_posts'),
    'tc-update'=>$t('tc_t_update','write','edit_others_posts',['supports_dry_run'=>true,'input_schema'=>['type'=>'object','properties'=>['key'=>['type'=>'string'],'value'=>['type'=>'string']],'required'=>['key','value']]]),
    'tc-raw'=>$t('tc_t_raw','write','edit_others_posts'),
    'tc-wperror'=>$t('tc_t_wperror','read','edit_posts'),
    'tc-string'=>$t('tc_t_string','read','edit_posts'),
    'tc-weak'=>$t('tc_t_weak','read','read'),
    'tc-weakwrite'=>$t('tc_t_weak','write','edit_posts'),
    'tc_underscore'=>$t('tc_t_weak','read','edit_posts'),
    'tc-del'=>$t('tc_t_del','write','edit_others_posts',['destructive'=>true,'supports_dry_run'=>true]),
    'tc-extra'=>$t('tc_t_extra','read','edit_posts',['input_schema'=>['type'=>'object','properties'=>['declared'=>['type'=>'string']],'additionalProperties'=>true]]),
   ]]);
});
