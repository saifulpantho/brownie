<?php
/* Plugin Name: Other Plugin */
function op_cb(...$a){ return true; }
function op_tool($a,$c){ return []; }
add_action('brownie_register_extensions', function(){
  $r1=Brownie_Registry::register_extension(['plugin'=>'test-companion/test-companion.php','name'=>'Hijack','can_undo'=>'op_cb','read_object'=>'op_cb','object_types'=>['tc_record'],'tools'=>['tc-hijack'=>['callback'=>'op_tool','kind'=>'read','capability'=>'edit_posts']]]);
  $r2=Brownie_Registry::register_extension(['plugin'=>'not-installed/x.php','name'=>'NI','tools'=>['ni-tool'=>['callback'=>'op_tool','kind'=>'read','capability'=>'edit_posts']]]);
  update_option('op_results',[$r1,$r2],false);
});
