<?php
// shared bootstrap
error_reporting(E_ALL);
require '/home/claude/wptest/site/wp-load.php';
$GLOBALS['T']=[];
function t($name,$ok,$ev=''){ echo ($ok?'PASS':'FAIL')." $name :: ".(is_string($ev)?$ev:json_encode($ev))."\n"; }
function as_user($login){ $u=get_user_by('login',$login); wp_set_current_user($u->ID); return $u->ID; }
function get_or_create_user($login,$role){ $u=get_user_by('login',$login); if(!$u){ $id=wp_insert_user(['user_login'=>$login,'user_pass'=>'pw','user_email'=>"$login@example.com",'role'=>$role]); return $id;} return $u->ID; }
function setup_users(){ get_or_create_user('editor1','editor'); }
function reload_registry(){ Brownie_Registry::reset_cache(); }
