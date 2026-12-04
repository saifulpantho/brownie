<?php
// Part 1 admin reorganization tests (2.3.0-dev1): menu, tabs, Tools visibility, redirects, plugins tab, selftest cap.
require __DIR__.'/lib.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
setup_users();
$uid_admin = as_user('admin');
set_current_screen('toplevel_page_brownie');
$_SERVER['REQUEST_METHOD'] = 'GET';

/** Build the menu for the current user and return [label, slug, cap] rows of visible submenu items. */
function o_menu(){
	global $menu,$submenu,$_wp_submenu_nopriv,$_registered_pages,$_parent_pages;
	$menu=[]; $submenu=[]; $_registered_pages=[]; $_parent_pages=[]; $_wp_submenu_nopriv=[];
	Brownie_Admin::add_menu();
	$out=[];
	foreach(($submenu['brownie']??[]) as $it){ if(current_user_can($it[1])) $out[]=[$it[0],$it[2],$it[1]]; }
	return $out;
}
/** Render a page callback and return [html, warnings[]]. */
function o_render($cb,$get){
	$old=$_GET; $_GET=$get; $_REQUEST=$get; $w=[];
	set_error_handler(function($no,$str,$file,$line) use(&$w){ if(strpos($file,'brownie.php')!==false) $w[]="$no $str @$line"; return true; });
	ob_start(); try{ call_user_func($cb); }catch(Throwable $e){ $w[]='EXC '.$e->getMessage(); }
	$h=ob_get_clean(); restore_error_handler(); $_GET=$old; $_REQUEST=$old;
	return [$h,$w];
}
function o_active($h){ return preg_match('/class="nav-tab nav-tab-active"[^>]*>([^<]+)</',$h,$m)?html_entity_decode($m[1]):''; }

/* ---------- O1 menu ---------- */
$want_admin=[['Home','brownie'],['SEO & Health','brownie-seo'],['Tools','brownie-tools'],['Activity log','brownie-log'],['Connections','brownie-connect'],['Settings','brownie-settings']];
$m=o_menu(); $got=array_map(function($r){return [html_entity_decode($r[0]),$r[1]];},$m);
t('O1a admin menu = 6 items in order', $got===$want_admin, $got);
global $submenu; $caps=[]; foreach($submenu['brownie'] as $it){$caps[$it[2]]=$it[1];}
t('O1b capabilities', $caps==['brownie'=>'edit_others_posts','brownie-seo'=>'edit_others_posts','brownie-tools'=>'edit_others_posts','brownie-log'=>'edit_others_posts','brownie-connect'=>'manage_options','brownie-settings'=>'manage_options'] && count($submenu['brownie'])===6, $caps);
as_user('editor1');
$m=o_menu(); $got=array_map(function($r){return [html_entity_decode($r[0]),$r[1]];},$m);
t('O1c editor menu = Home, SEO & Health, Tools, Activity log', $got===array_slice($want_admin,0,4), $got);
as_user('admin');

/* ---------- O2 tabs render ---------- */
$cases=[
 ['SEO & Health','Brownie_Admin::render_seo_health_page','brownie-seo','seo','SEO','Run Heading Check'],
 ['SEO & Health','Brownie_Admin::render_seo_health_page','brownie-seo','images','Images','Find oversized images'],
 ['SEO & Health','Brownie_Admin::render_seo_health_page','brownie-seo','redirects','Redirects & 404s','Add Redirect'],
 ['SEO & Health','Brownie_Admin::render_seo_health_page','brownie-seo','health','Health checks','Run check'],
 ['SEO & Health','Brownie_Admin::render_seo_health_page','brownie-seo','business','Business info','brownie_info'],
 ['Activity log','Brownie_Admin::render_log_page','brownie-log','changes','Changes','No log entries found|Download CSV'],
 ['Activity log','Brownie_Admin::render_log_page','brownie-log','reports','Reports','Load Report'],
 ['Connections','Brownie_Admin_Screens_C::render_connections_page','brownie-connect','ai','AI connections','Your connected AIs|Connect an AI'],
 ['Connections','Brownie_Admin_Screens_C::render_connections_page','brownie-connect','plugins','Companion plugins','Approved Plugins'],
];
foreach($cases as $c){
	list($title,$cb,$page,$tab,$label,$key)=$c;
	list($h,$w)=o_render($cb,['page'=>$page,'tab'=>$tab]);
	$has=false; foreach(explode('|',$key) as $k){ if(strpos($h,$k)!==false){$has=true;} }
	t("O2 $page/$tab renders", o_active($h)===$label && $has && substr_count($h,'<h1>Brownie</h1>')===1 && substr_count($h,'nav-tab-wrapper')===1 && empty($w) && strpos($h,"page=$page&#038;tab=$tab")!==false || (o_active($h)===$label && $has && substr_count($h,'<h1>Brownie</h1>')===1 && empty($w) && strpos($h,"tab=$tab")!==false), ['active'=>o_active($h),'warn'=>$w,'len'=>strlen($h)]);
}
// Default tab for missing / unknown tab
foreach([['Brownie_Admin::render_seo_health_page','brownie-seo','SEO'],['Brownie_Admin::render_log_page','brownie-log','Changes'],['Brownie_Admin_Screens_C::render_connections_page','brownie-connect','AI connections']] as $d){
	foreach([[], ['tab'=>'nonsense'], ['tab'=>['x']]] as $extra){
		list($h,$w)=o_render($d[0],['page'=>$d[1]]+$extra);
		t("O2 default tab $d[1] ".json_encode($extra), o_active($h)===$d[2] && empty($w), ['active'=>o_active($h),'warn'=>$w]);
	}
}
// GET forms carry hidden page + tab
foreach([['Brownie_Admin::render_seo_health_page','brownie-seo','seo','brownie-seo'],['Brownie_Admin::render_seo_health_page','brownie-seo','images','brownie-seo'],['Brownie_Admin::render_log_page','brownie-log','changes','brownie-log'],['Brownie_Admin::render_log_page','brownie-log','reports','brownie-log'],['Brownie_Admin_Screens_C::render_connections_page','brownie-connect','ai','brownie-connect']] as $g){
	list($h,$w)=o_render($g[0],['page'=>$g[1],'tab'=>$g[2]]);
	$ok = strpos($h,'<form method="get"')!==false;
	preg_match_all('/<form method="get".*?<\/form>/s',$h,$fm); foreach($fm[0] as $f){ if(strpos($f,'name="page" value="'.$g[3].'"')===false || strpos($f,'name="tab" value="'.$g[2].'"')===false) $ok=false; }
	t("O2 GET forms keep page+tab $g[1]/$g[2]", $ok, count($fm[0]));
}
// Redirects tab GET form (needs Rank Math list; only when rendered)
define('RANK_MATH_VERSION','1.0');

/* ---------- O3 Tools: editor read-only vs admin ---------- */
$s=brownie_get_settings(); $s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s); reload_registry();
as_user('editor1');
list($h,$w)=o_render('Brownie_Admin_Screens_D::render_tools_page',['page'=>'brownie-tools']);
t('O3a editor sees list with Try it, no switches/save', strlen($h)>1000 && strpos($h,'name="tools[')===false && strpos($h,'Save Tool Switches')===false && strpos($h,'save_tools')===false && strpos($h,'seo-update')!==false && strpos($h,'Try it')!==false && strpos($h,'Run a tool')===false && empty($w), ['len'=>strlen($h),'w'=>$w]);
t('O3b editor: no Turn back on / enable forms', strpos($h,'enable_tool')===false, '');
as_user('admin');
list($h,$w)=o_render('Brownie_Admin_Screens_D::render_tools_page',['page'=>'brownie-tools']);
t('O3c admin sees switches + Save + switches form (Run a tool section removed in 2.3.0)', strpos($h,'name="tools[')!==false && strpos($h,'Save Tool Switches')!==false && strpos($h,'brownie_run_tool')===false && strpos($h,'id="brownie-tool-switches"')!==false && strpos($h,'Run a tool')===false && empty($w), ['w'=>$w]);
// run form works from its new location (ping is a read tool)
$s=brownie_get_settings(); $s['tools']['ping']=true; brownie_update_settings($s); reload_registry();
$nonce=wp_create_nonce('brownie_run_tool_ping');
$_POST=['tool'=>'ping','brownie_run_submit'=>'run','_wpnonce'=>$nonce]; $_REQUEST=$_POST+['page'=>'brownie-tools']; $_GET=['page'=>'brownie-tools','tool'=>'ping'];
$_REQUEST=array_merge($_GET,$_POST);
ob_start(); Brownie_Admin_Screens_D::render_tools_page(); $h=ob_get_clean();
t('O3d run form on Tools page executes tool and shows Tool Output', strpos($h,'Tool Output')!==false && strpos($h,'&quot;ok&quot;: true')!==false, '');
$_POST=[]; $_GET=[]; $_REQUEST=[];

/* ---------- O4 redirects ---------- */
$map=[
 ['brownie-run',['tool'=>'seo-list'],['page'=>'brownie-tools','tool'=>'seo-list','try'=>'seo-list']],
 ['brownie-images',['search'=>'a b','missing_alt'=>'1','paged'=>'2'],['page'=>'brownie-seo','tab'=>'images','search'=>'a b','missing_alt'=>'1','paged'=>'2']],
 ['brownie-redirects',['status'=>'active'],['page'=>'brownie-seo','tab'=>'redirects','status'=>'active']],
 ['brownie-health',[],['page'=>'brownie-seo','tab'=>'health']],
 ['brownie-reports',['month'=>'2026-10'],['page'=>'brownie-log','tab'=>'reports','month'=>'2026-10']],
 ['brownie-business',[],['page'=>'brownie-seo','tab'=>'business']],
 ['brownie',['tab'=>'log','job_id'=>'job_x'],['page'=>'brownie-log','tab'=>'changes','job_id'=>'job_x']],
 ['brownie',['tab'=>'tools'],['page'=>'brownie-tools']],
 ['brownie',['tab'=>'settings'],['page'=>'brownie-settings']],
];
foreach($map as $mm){
	$url=Brownie_Admin::legacy_redirect_url(['page'=>$mm[0]]+$mm[1]);
	parse_str((string)parse_url($url,PHP_URL_QUERY),$q);
	t("O4 url {$mm[0]} ".json_encode($mm[1]), strpos($url,admin_url('admin.php?'))===0 && $q==$mm[2], $url);
}
foreach(['brownie','brownie-seo','brownie-tools','brownie-log','brownie-connect','brownie-settings'] as $keep){
	t("O4 no redirect for $keep", Brownie_Admin::legacy_redirect_url(['page'=>$keep,'tab'=>'images'])==='', '');
}
Brownie_Admin::init();
t('O4 hook at admin_menu priority 0 (before WP access check)', has_action('admin_menu',['Brownie_Admin','redirect_legacy_pages'])===0, has_action('admin_menu',['Brownie_Admin','redirect_legacy_pages']));
// end to end through the hook
class O_Stop extends Exception { public $loc; }
add_filter('wp_redirect',function($loc){ $e=new O_Stop('redirect'); $e->loc=$loc; throw $e; },10,1);
foreach([['admin','brownie-health',true],['editor1','brownie-reports',true]] as $e2e){
	as_user($e2e[0]); $_GET=['page'=>$e2e[1],'month'=>'2026-09']; $_REQUEST=$_GET; $loc='';
	try{ Brownie_Admin::redirect_legacy_pages(); }catch(O_Stop $e){ $loc=$e->loc; }
	t("O4 hook redirects {$e2e[0]} {$e2e[1]}", $loc!=='' && strpos($loc,'page=brownie-')!==false && strpos($loc,'month=2026-09')!==false, $loc);
}
// no redirect when logged out / subscriber / POST
wp_set_current_user(0); $_GET=['page'=>'brownie-health']; $loc='none';
try{ Brownie_Admin::redirect_legacy_pages(); }catch(O_Stop $e){ $loc=$e->loc; }
t('O4 no redirect for logged-out', $loc==='none', $loc);
get_or_create_user('sub1','subscriber'); as_user('sub1'); $loc='none';
try{ Brownie_Admin::redirect_legacy_pages(); }catch(O_Stop $e){ $loc=$e->loc; }
t('O4 no redirect for subscriber', $loc==='none', $loc);
as_user('admin'); $_SERVER['REQUEST_METHOD']='POST'; $loc='none';
try{ Brownie_Admin::redirect_legacy_pages(); }catch(O_Stop $e){ $loc=$e->loc; }
t('O4 no redirect on POST', $loc==='none', $loc);
$_SERVER['REQUEST_METHOD']='GET'; $_GET=[]; $_REQUEST=[];
remove_all_filters('wp_redirect');

/* ---------- O5 plugins tab / settings ---------- */
$s=brownie_get_settings(); $s['approved_plugins']=['test-companion/test-companion.php','gone-plugin/gone.php']; brownie_update_settings($s); reload_registry();
set_transient('brownie_revoke_confirm_'.$uid_admin,['plugin'=>'test-companion/test-companion.php','count'=>2],600);
list($h,$w)=o_render('Brownie_Admin_Screens_C::render_connections_page',['page'=>'brownie-connect','tab'=>'plugins']);
t('O5a plugins tab: table, Revoke anyway, Approved not active', strpos($h,'Approved Plugins')!==false && strpos($h,'id="brownie-approved-plugins"')!==false && strpos($h,'Revoke anyway')!==false && strpos($h,'Approved, not active')!==false && strpos($h,'tc-update')!==false && empty($w), $w);
delete_transient('brownie_revoke_confirm_'.$uid_admin);
list($h,$w)=o_render('Brownie_Admin_Screens_D::render_settings_page',['page'=>'brownie-settings']);
t('O5b Settings has no Approved Plugins, still has form', strpos($h,'Approved Plugins')===false && strpos($h,'brownie-approved-plugins')===false && strpos($h,'save_settings')!==false && empty($w), $w);
list($h,$w)=o_render('Brownie_Admin_Screens_C::render_connections_page',['page'=>'brownie-connect']);
// Connections AI tab shows the 'Your connected AIs' section: cards or the empty state, plus the Connect an AI wizard.
t('O5c AI tab has Your connected AIs section', strpos($h,'Your connected AIs')!==false && (strpos($h,'brownie-conn-list')!==false || strpos($h,'brownie-conn-empty')!==false) && strpos($h,'id="brownie-conn-wizard"')!==false, '');
$s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s); reload_registry();

/* ---------- O6 no old slug links ---------- */
$src=file_get_contents(WP_PLUGIN_DIR.'/brownie/brownie.php');
$n=preg_match_all('/page=brownie-(run|images|redirects|health|reports|business)\b/',$src,$mm0);
t('O6 no old-slug links in plugin file', $n===0, $mm0[0]);
$n2=preg_match_all('/name="page" value="brownie-(run|images|redirects|health|reports|business)"/',$src,$mm1);
t('O6b no old-slug hidden page fields', $n2===0, $mm1[0]);

/* ---------- O7 selftest capability ---------- */
add_filter('wp_die_handler',function(){ return function($m){ throw new Exception('DIE'); }; });
foreach([['editor1',false],['admin',true]] as $st){
	as_user($st[0]);
	$_GET=['page'=>'brownie']; $_POST=['brownie_action'=>'run_selftest','_wpnonce'=>wp_create_nonce('brownie_selftest')]; $_REQUEST=array_merge($_GET,$_POST); $_SERVER['REQUEST_METHOD']='POST';
	$died=false; try{ Brownie_Admin::handle_actions(); }catch(Exception $e){ $died=($e->getMessage()==='DIE'); }
	if($st[1]){
		$_POST=[]; $_SERVER['REQUEST_METHOD']='GET';
		list($h,$w)=o_render('Brownie_Admin_Screens_D::render_settings_page',['page'=>'brownie-settings','tab'=>'advanced']);
		t('O7 admin selftest runs (results now on Settings -> Advanced)', !$died && strpos($h,'Self-Test Results')!==false && strpos($h,'ping')!==false, ['died'=>$died]);
	} else {
		t('O7 editor selftest refused', $died, '');
	}
}
$_POST=[]; $_GET=[]; $_REQUEST=[]; $_SERVER['REQUEST_METHOD']='GET';
as_user('editor1'); list($h,$w)=o_render('Brownie_Admin::render_dashboard_page',['page'=>'brownie']);
t('O7 editor Home has no self-test button/results', strpos($h,'Run self-test')===false && strpos($h,'Self-Test Results')===false && empty($w), '');
as_user('admin'); list($h,$w)=o_render('Brownie_Admin::render_dashboard_page',['page'=>'brownie']);
t('O7 admin Home no longer has the self-test button (moved to Settings -> Advanced)', strpos($h,'Run self-test')===false, '');
list($h,$w)=o_render('Brownie_Admin_Screens_D::render_settings_page',['page'=>'brownie-settings','tab'=>'advanced']);
t('O7 admin Settings -> Advanced has self-test button', strpos($h,'Run self-test')!==false, '');
