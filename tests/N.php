<?php
require __DIR__.'/lib.php'; 
define('RANK_MATH_VERSION','1.0');
as_user('admin'); global $wpdb;
$pid=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' ORDER BY ID LIMIT 1");
$r=Brownie_Core::run_tool('seo-update',['post_id'=>$pid,'title'=>'T','description'=>'D','dry_run'=>true],['ai_name'=>'T']);
t('M seo-update dry_run (fake RANK_MATH_VERSION)', ($r['ok']??false) && ($r['data']['changes'][0]['status']??'')==='dry_run', $r);
require_once ABSPATH.'wp-admin/includes/admin.php'; set_current_screen('toplevel_page_brownie');
$uid=get_current_user_id();
$s=brownie_get_settings(); $s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s); reload_registry();
ob_start(); Brownie_Admin_Screens_D::render_plugins_tab(); $h=ob_get_clean();
t('N1 plugins tab renders tool list (was Settings in 2.2.2)', strpos($h,'Approved Plugins')!==false && strpos($h,'tc-update')!==false && strpos($h,'tc-del')!==false && strpos($h,'(no preview)')!==false && strpos($h,'Revoke anyway')===false, strlen($h));
set_transient('brownie_revoke_confirm_'.$uid,['plugin'=>'test-companion/test-companion.php','count'=>2],600);
ob_start(); Brownie_Admin_Screens_D::render_plugins_tab(); $h=ob_get_clean();
t('N2 Revoke anyway shown', strpos($h,'Revoke anyway')!==false, '');
delete_transient('brownie_revoke_confirm_'.$uid);
$s['approved_plugins'][]='gone-plugin/gone.php'; brownie_update_settings($s); reload_registry();
ob_start(); Brownie_Admin_Screens_D::render_plugins_tab(); $h=ob_get_clean();
t('N3 Approved, not active', strpos($h,'Approved, not active')!==false && strpos($h,'gone-plugin/gone.php')!==false, '');
ob_start(); Brownie_Admin_Screens_D::render_tools_page(); $h=ob_get_clean();
t('N4 tools page renders', strlen($h)>1000 && strpos($h,'tc-update')!==false, strlen($h));
foreach(['render_dashboard_page'=>'Brownie_Admin','render_tools_page'=>'Brownie_Admin_Screens_D','render_log_page'=>'Brownie_Admin','render_seo_page'=>'Brownie_Admin_Screens_B','render_images_page'=>'Brownie_Admin_Screens_B','render_redirects_page'=>'Brownie_Admin_Screens_B','render_health_page'=>'Brownie_Admin_Screens_C','render_reports_page'=>'Brownie_Admin_Screens_C','render_business_page'=>'Brownie_Admin_Screens_C','render_connect_page'=>'Brownie_Admin_Screens_C'] as $m=>$c){ ob_start(); try{ $c::$m(); $ok=true; }catch(Throwable $e){ $ok=false; $err=$e->getMessage(); } $h=ob_get_clean(); t("N5 $c::$m",$ok&&strlen($h)>200,$ok?strlen($h):$err); }
// cleanup
$s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s);
