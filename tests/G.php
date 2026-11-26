<?php
require __DIR__.'/lib.php';
as_user('admin');
foreach(['brownie/tc-update','brownie/tc-del','brownie/tc-list','brownie/tc-raw'] as $n){
 $a=function_exists('wp_get_ability')?wp_get_ability($n):null;
 if(!$a){ echo "FAIL G $n missing\n"; continue; }
 echo $n.' meta='.json_encode($a->get_meta())."\n";
}
$a=wp_get_ability('brownie/tc-del'); $m=$a?$a->get_meta():[];
t('G destructive', !empty($m['annotations']['destructive']), $m);
$a=wp_get_ability('brownie/tc-list'); $m=$a?$a->get_meta():[];
t('G readonly', !empty($m['annotations']['readonly']), $m);
$a=wp_get_ability('brownie/tc-update'); t('G tc-update exists',(bool)$a,'');
if($a){ $r=$a->execute(['key'=>'k9','value'=>'z']); echo json_encode($r)."\n"; }
