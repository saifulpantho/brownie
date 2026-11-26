<?php
require __DIR__.'/lib.php'; global $wpdb;
setup_users(); as_user('editor1'); $ctx=['ai_name'=>'Test'];
$r=Brownie_Core::run_tool('tc-wperror',[],$ctx);
t('D1 wp_error', ($r['ok']??null)===false && ($r['error']['code']??'')==='tc_fail', $r);
$r=Brownie_Core::run_tool('tc-string',[],$ctx);
t('D2 string', ($r['ok']??null)===false && ($r['error']['code']??'')==='bad_tool_result', $r);
$r=Brownie_Core::run_tool('tc-extra',['declared'=>'x','ProductSKU'=>'A1','bad key!'=>'y'],$ctx);
$rec=$r['data']['received']??[];
t('E tc-extra keys', ($r['ok']??false) && ($rec['ProductSKU']??null)==='A1' && ($rec['badkey']??null)==='y' && ($rec['declared']??null)==='x', $r);
$before=Brownie_Registry::count_undoable_extension_changes('test-companion/test-companion.php');
$u=Brownie_Core::run_tool('tc-update',['key'=>'k2','value'=>'v'],$ctx);
$n=Brownie_Registry::count_undoable_extension_changes('test-companion/test-companion.php');
$direct=(int)$wpdb->get_var("SELECT COUNT(*) FROM ".brownie_table_log()." WHERE status='applied' AND tool<>'undo' AND object_type='tc_record'");
t('F count undoable', $n>=1 && $n===$direct && $n===$before+1, ['before'=>$before,'after'=>$n,'direct'=>$direct]);
