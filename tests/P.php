<?php
// Part 2 admin reorganization tests (2.3.0): Tools "Try it", preview-first, new Home, Settings tabs, Connections panel order.
require __DIR__.'/lib.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
setup_users();
global $wpdb;
$uid_admin = as_user('admin');
set_current_screen('toplevel_page_brownie');
$_SERVER['REQUEST_METHOD'] = 'GET';
defined('RANK_MATH_VERSION') || define('RANK_MATH_VERSION','1.0');
// Minimal Rank Math redirect stubs so the Redirects tab and redirect-create (dry run) work.
if(!class_exists('\RankMath\Redirections\DB')){ eval('namespace RankMath\Redirections; class DB { public static function get_redirections($a=[]){ return ["redirections"=>[],"count"=>0]; } public static function get_redirection_by_id($i,$s="all"){ return []; } public static function change_status($ids,$s){ return true; } } class Redirection { public static function from($a){ return new self(); } public function save(){ return 0; } }'); }

/* ---------- helpers ---------- */
function p_reset(){
	foreach(['form_notice','undo_notice','selftest'] as $prop){ $r=new ReflectionProperty('Brownie_Admin',$prop); $r->setAccessible(true); $r->setValue(null,null); }
}
function p_globals($get,$post){
	$_GET=$get; $_POST=$post; $_REQUEST=array_merge($get,$post); $_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
}
/** Render a page callback with optional POST. Returns [html, warnings]. */
function p_render($cb,$get,$post=[]){
	$oG=$_GET;$oP=$_POST;$oR=$_REQUEST;$oM=$_SERVER['REQUEST_METHOD']; p_globals($get,$post); $w=[];
	set_error_handler(function($no,$str,$file,$line) use(&$w){ if(strpos($file,'brownie.php')!==false) $w[]="$no $str @$line"; return true; });
	ob_start(); try{ call_user_func($cb); }catch(Throwable $e){ $w[]='EXC '.$e->getMessage(); }
	$h=ob_get_clean(); restore_error_handler();
	$_GET=$oG;$_POST=$oP;$_REQUEST=$oR;$_SERVER['REQUEST_METHOD']=$oM;
	return [$h,$w];
}
/** Run handle_actions (the admin_init handler) for a POST. Returns 'DIE' when wp_die was called. */
add_filter('wp_die_handler',function(){ return function($m){ throw new Exception('DIE'); }; });
function p_action($get,$post){
	$oG=$_GET;$oP=$_POST;$oR=$_REQUEST;$oM=$_SERVER['REQUEST_METHOD']; p_globals($get,$post); $r='';
	try{ Brownie_Admin::handle_actions(); }catch(Exception $e){ $r=$e->getMessage(); }
	$_GET=$oG;$_POST=$oP;$_REQUEST=$oR;$_SERVER['REQUEST_METHOD']=$oM;
	return $r;
}
function p_tools($get,$post=[]){ return p_render('Brownie_Admin_Screens_D::render_tools_page',$get+['page'=>'brownie-tools'],$post); }
function p_home(){ return p_render('Brownie_Admin::render_dashboard_page',['page'=>'brownie']); }
function p_seo($tab,$post=[]){ return p_render('Brownie_Admin::render_seo_health_page',['page'=>'brownie-seo','tab'=>$tab],$post); }
function p_settings($tab,$post=[]){ return p_render('Brownie_Admin_Screens_D::render_settings_page',['page'=>'brownie-settings','tab'=>$tab],$post); }
function p_text($h){ return trim(preg_replace('/\s+/',' ',html_entity_decode(strip_tags($h),ENT_QUOTES))); }
/** Max <form> nesting depth in raw HTML. */
function p_form_depth($h){ $d=0;$max=0; preg_match_all('/<form\b|<\/form>/i',$h,$m); foreach($m[0] as $t){ if($t[1]==='/'){ $d--; } else { $d++; $max=max($max,$d); } } return $max; }
/** Parse the "Apply now" form inside a result box into a POST array (+ button name/value). */
function p_apply_post($h){
	if(!preg_match('/<div class="brownie-apply-now".*?<\/form>/s',$h,$m)) return null;
	$f=$m[0]; $pairs=[];
	preg_match_all('/<input type="hidden"(?: id="[^"]*")? name="([^"]*)" value="([^"]*)"/',$f,$mm,PREG_SET_ORDER);
	foreach($mm as $x){ $pairs[]=urlencode(html_entity_decode($x[1],ENT_QUOTES)).'='.urlencode(html_entity_decode($x[2],ENT_QUOTES)); }
	if(preg_match('/<button type="submit" name="([^"]*)" value="([^"]*)"/',$f,$b)){ $pairs[]=urlencode($b[1]).'='.urlencode($b[2]); }
	parse_str(implode('&',$pairs),$post); return $post;
}
function p_setup($paused=false){
	$s=brownie_get_settings(); $s['approved_plugins']=['test-companion/test-companion.php']; brownie_update_settings($s); reload_registry();
	$s=brownie_get_settings(); foreach(Brownie_Registry::get_tool_ids() as $i) $s['tools'][$i]=true; $s['paused']=$paused; brownie_update_settings($s); reload_registry();
	brownie_update_guard(brownie_default_guard());
}
/** XPath for the tool rows only (class brownie-tool-row, not its inner parts). */
function p_row($id){ return '//div[@id="brownie-tool-'.$id.'"][contains(concat(" ",normalize-space(@class)," ")," brownie-tool-row ")]'; }
/** Reason text shown in a tool row title ('' when none). */
function p_reason($x,$id){ $n=$x->query(p_row($id).'//div[contains(@class,"brownie-tool-row-title")]/span[contains(@class,"description")]'); return $n->length?trim($n->item(0)->textContent):''; }
/** True when the tool row is greyed (unavailable class) and has no working Try it link. */
function p_row_off($x,$id){ return $x->query(p_row($id).'[contains(@class,"is-unavailable")]')->length===1 && $x->query(p_row($id).'//a[contains(@class,"brownie-try-link")]')->length===0; }
// Render Home as a user in a fresh PHP process (Brownie caches the connection count once per request).
function p_home_child($login){ $c=tempnam(sys_get_temp_dir(),'ph').'.php'; file_put_contents($c,'<?php require "/home/claude/wptest/lib.php"; require_once ABSPATH."wp-admin/includes/admin.php"; as_user("'.$login.'"); set_current_screen("toplevel_page_brownie"); $_GET=["page"=>"brownie"]; $_SERVER["REQUEST_METHOD"]="GET"; ob_start(); Brownie_Admin::render_dashboard_page(); echo "\n@@HOME@@".base64_encode(ob_get_clean());'); $o=(string)shell_exec('php '.escapeshellarg($c).' 2>/dev/null'); @unlink($c); return ($q=strpos($o,'@@HOME@@'))!==false ? (string)base64_decode(substr($o,$q+8)) : ''; }
// Find one Getting started step by its title: returns ['done'=>bool,'links'=>[hrefs]] or null.
function p_step($h,$title){ $x=p_dom($h); $li=$x->query('//ul[contains(@class,"brownie-steps")]/li[.//strong[normalize-space(.)="'.$title.'"]]'); if(!$li->length) return null; $n=$li->item(0); $links=[]; foreach($x->query('.//a',$n) as $a){ $links[]=$a->getAttribute('href'); } return ['done'=>strpos(' '.$n->getAttribute('class').' ',' is-done ')!==false,'links'=>$links]; }
function p_dom($h){ libxml_use_internal_errors(true); $d=new DOMDocument(); $d->loadHTML('<?xml encoding="utf-8"?>'.$h); return new DOMXPath($d); }
$p3phone='555-P3-'.wp_generate_password(5,false,false);
$first_page=(int)$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='page' AND post_status='publish' ORDER BY ID LIMIT 1");

p_setup(); p_reset();
$all_tools=Brownie_Registry::get_tools();

/* ---------- P1 Tools page ---------- */
as_user('admin');
list($h,$w)=p_tools([]);
$x=p_dom($h);
$links=$x->query('//a[contains(@class,"brownie-try-link")]')->length;
t('P1a admin: switches form + one Try it link per tool', strpos($h,'id="brownie-tool-switches"')!==false && $links===count($all_tools) && strpos($h,'Save Tool Switches')!==false && empty($w), ['links'=>$links,'tools'=>count($all_tools),'w'=>$w]);
t('P1b admin: every switch belongs to the switches form (form attribute)', $x->query('//input[@form="brownie-tool-switches"][starts-with(@name,"tools[")]')->length===count($all_tools), '');
t('P1c no "Run a tool" section / old select on Tools page', strpos($h,'Run a tool')===false && strpos($h,'brownie_select_tool')===false && strpos($h,'name="brownie_run_submit"')===false, '');
t('P1d no nested forms (list only)', p_form_depth($h)===1, p_form_depth($h));
$sw=$x->query('//form[@id="brownie-tool-switches"]//input[@name="brownie_action"]');
t('P1e switches form carries save_tools + nonce', $sw->length===1 && $sw->item(0)->getAttribute('value')==='save_tools' && strpos($h,'name="_wpnonce"')!==false, '');
foreach([['try','seo-get'],['tool','seo-get']] as $q){
	list($h2,$w2)=p_tools([$q[0]=>$q[1]]);
	$x2=p_dom($h2);
	$ok= $x2->query('//div[@id="brownie-try-seo-get"]//form')->length===1
	  && $x2->query('//details[contains(@class,"brownie-tool-box")][@open]'.p_row('seo-get'))->length===1
	  && $x2->query('//div[@id="brownie-try-seo-get"]//input[@name="tool"][@value="seo-get"]')->length===1
	  && $x2->query('//div[@id="brownie-try-seo-get"]//button[@value="run"]')->length===1
	  && $x2->query('//div[contains(@id,"brownie-try-")]')->length===1; // only one open at a time
	t("P1f ?{$q[0]}=seo-get opens that tool's form inline", $ok && empty($w2), ['w'=>$w2]);
	t("P1g ?{$q[0]}=seo-get: no nested forms", p_form_depth($h2)===1, p_form_depth($h2));
}
// Unknown try id: page still renders, no form
list($h2,$w2)=p_tools(['try'=>'nope-nope']);
t('P1h unknown try id renders list without form', strpos($h2,'id="brownie-try-')===false && empty($w2) && strlen($h2)>2000, '');

// Editor view
$s=brownie_get_settings(); $s['tools']['ping']=false; brownie_update_settings($s); reload_registry();
as_user('editor1');
list($h,$w)=p_tools([]); $x=p_dom($h);
// Switched-off tool row: greyed (is-unavailable), reason text, no Try it link.
t('P1i editor: switched-off tool greyed with "Switched off by admin", no Try it', p_reason($x,'ping')==='Switched off by admin' && p_row_off($x,'ping'), p_reason($x,'ping'));
// Available tool keeps its Try it link; editor sees no switches, Save button or Turn on button.
t('P1j editor: available tool still has Try it; no switches / Save / Turn on', $x->query(p_row('seo-get').'//a[contains(@class,"brownie-try-link")]')->length===1 && strpos($h,'name="tools[')===false && strpos($h,'Save Tool Switches')===false && strpos($h,'enable_tool')===false && strpos($h,'brownie-tool-switches')===false, '');
$n_editor=0; foreach($all_tools as $tl){ if(current_user_can($tl['capability'])) $n_editor++; }
// Only tool rows (class brownie-tool-row) are counted, not the grid/search elements that share the id prefix.
$rows_n=$x->query('//div[starts-with(@id,"brownie-tool-")][contains(concat(" ",normalize-space(@class)," ")," brownie-tool-row ")]')->length;
t('P1k editor: only tools with their capability are listed', $rows_n===$n_editor && $n_editor<=count($all_tools), ['rows'=>$rows_n,'n'=>$n_editor]);
// editor opening a switched-off tool: no form, reason shown
list($h2,$w2)=p_tools(['try'=>'ping']);
t('P1l editor ?try=<switched-off tool> shows the reason, no form', strpos($h2,'brownie-try-ping')===false || (strpos($h2,'cannot be used right now')!==false && p_dom($h2)->query('//div[@id="brownie-try-ping"]//form')->length===0), '');
// Admin sees greyed + disabled button for the switched-off tool
as_user('admin');
list($h,$w)=p_tools([]); $x=p_dom($h);
// Admin view of a switched-off tool: greyed row with the reason and a disabled (non-link) Try it.
t('P1m admin: switched-off tool shown with reason and disabled Try it', p_row_off($x,'ping') && p_reason($x,'ping')==='Switched off by admin' && $x->query(p_row('ping').'//span[contains(concat(" ",@class," ")," disabled ")][@aria-disabled="true"]')->length===1, '');
// Paused: write tools blocked with reason
p_setup(true);
as_user('editor1'); list($h,$w)=p_tools([]); $x=p_dom($h);
$r1=p_reason($x,'seo-update');
$r2=$x->query(p_row('seo-get').'//a[contains(@class,"brownie-try-link")]');
t('P1n paused: editor sees "Brownie is paused" on write tools, read tools still usable', $r1==='Brownie is paused' && p_row_off($x,'seo-update') && $r2->length===1, $r1);
// Guard-disabled
p_setup(false);
$g=brownie_default_guard(); $g['disabled']['ping']=['reason'=>'errors','message'=>'too many errors','time'=>gmdate('Y-m-d H:i:s')]; brownie_update_guard($g);
as_user('editor1'); list($h,$w)=p_tools([]); $x=p_dom($h);
$r=p_reason($x,'ping');
t('P1o guard-disabled: editor sees "Turned off by self-protection", no Try it', $r==='Turned off by self-protection' && p_row_off($x,'ping'), $r);
as_user('admin'); list($h,$w)=p_tools([]);
// Guard row for an admin: a Turn on button tied (form attribute) to its own hidden enable form, forms never nested.
$x=p_dom($h); $eb=$x->query('//button[@form="brownie-enable-ping"]');
t('P1p admin: guard row has Turn on (own enable form outside the switches form, no nesting)', $eb->length===1 && trim($eb->item(0)->textContent)==='Turn on' && $x->query('//form[@id="brownie-enable-ping"]//input[@name="brownie_action"][@value="enable_tool"]')->length===1 && p_form_depth($h)===1, '');
p_setup(false);

/* ---------- P2 Try it execution ---------- */
as_user('admin'); p_reset();
// Read tool
list($h,$w)=p_tools(['try'=>'ping'],['tool'=>'ping','brownie_run_submit'=>'run','_wpnonce'=>wp_create_nonce('brownie_run_tool_ping')]);
t('P2a read tool Run returns Tool Output, no Apply now', strpos($h,'Tool Output')!==false && strpos($h,'&quot;ok&quot;: true')!==false && strpos($h,'brownie-apply-now')===false && empty($w), $w);
// Nonce is enforced
list($h,$w)=p_tools(['try'=>'ping'],['tool'=>'ping','brownie_run_submit'=>'run','_wpnonce'=>'bad']);
t('P2b bad nonce refused (wp_die) and tool not run', in_array('EXC DIE',$w,true) && strpos($h,'Tool Output')===false, $w);
// Write tool: preview first
list($h,$w)=p_tools(['try'=>'business-info-update']);
$x=p_dom($h);
t('P2c write tool form: only Preview (no Apply), job id + extras inside closed "More options"', $x->query('//div[@id="brownie-try-business-info-update"]//button[@value="preview"]')->length===1 && $x->query('//div[@id="brownie-try-business-info-update"]//button[@value="apply"]')->length===0 && $x->query('//div[@id="brownie-try-business-info-update"]//details[contains(@class,"brownie-more-options")][not(@open)]//input[@name="brownie_job_id"]')->length===1, '');
$name='P2 Biz '.wp_generate_password(6,false);
$log_t=brownie_table_log();
$n_dry0=(int)$wpdb->get_var("SELECT COUNT(*) FROM $log_t WHERE tool='business-info-update' AND status='dry_run'");
list($h,$w)=p_tools(['try'=>'business-info-update'],['tool'=>'business-info-update','brownie_run_submit'=>'preview','arg'=>['name'=>$name],'_wpnonce'=>wp_create_nonce('brownie_run_tool_business-info-update')]);
$n_dry1=(int)$wpdb->get_var("SELECT COUNT(*) FROM $log_t WHERE tool='business-info-update' AND status='dry_run'");
$ap=p_apply_post($h);
t('P2d Preview creates dry_run log row and shows Tool Output with Apply now', $n_dry1>$n_dry0 && strpos($h,'Tool Output')!==false && strpos($h,'Apply now')!==false && empty($w), ['dry0'=>$n_dry0,'dry1'=>$n_dry1,'w'=>$w]);
t('P2e Apply now form carries same args, tool, nonce and value=apply', is_array($ap) && ($ap['arg']['name']??null)===$name && ($ap['tool']??null)==='business-info-update' && !empty($ap['_wpnonce']) && ($ap['brownie_run_submit']??null)==='apply' && strpos($h,'Apply this write tool?')!==false && p_form_depth($h)===1, $ap);
t('P2f nothing applied by Preview', (Brownie_Adapters::get_business_info()['name']??'')!==$name, '');
list($h,$w)=p_tools(['try'=>'business-info-update'],$ap);
t('P2g posting Apply now applies the change', (Brownie_Adapters::get_business_info()['name']??'')===$name && strpos($h,'Tool Output')!==false && strpos($h,'Apply now')===false && empty($w), ['name'=>Brownie_Adapters::get_business_info()['name']??'']);
$n_app=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $log_t WHERE tool='business-info-update' AND status='applied' AND new_value=%s",$name));
t('P2h applied change is in the log (Undo possible)', $n_app>=1, $n_app);
// Apply now with a stale nonce is refused
$bad=$ap; $bad['_wpnonce']='x'; $bad['arg']['name']='SHOULD NOT APPLY'; list($h,$w)=p_tools(['try'=>'business-info-update'],$bad);
t('P2i Apply now with a bad nonce refused', in_array('EXC DIE',$w,true) && (Brownie_Adapters::get_business_info()['name']??'')===$name, $w);
// Companion write tool without preview
list($h,$w)=p_tools(['try'=>'tc-raw']); $x=p_dom($h);
$btn=$x->query('//div[@id="brownie-try-tc-raw"]//button[@value="apply"]');
$oc=$btn->length?html_entity_decode($btn->item(0)->getAttribute('onclick'),ENT_QUOTES):'';
t('P2j companion tool without preview: single Apply with the confirm text, no Preview', $btn->length===1 && trim($btn->item(0)->textContent)==='Apply' && strpos($oc,"This tool can't show a preview. Apply anyway?")!==false && $x->query('//div[@id="brownie-try-tc-raw"]//button[@value="preview"]')->length===0, $oc);
delete_option('tc_raw_written');
list($h,$w)=p_tools(['try'=>'tc-raw'],['tool'=>'tc-raw','brownie_run_submit'=>'apply','_wpnonce'=>wp_create_nonce('brownie_run_tool_tc-raw')]);
t('P2k companion Apply runs the tool', (bool)get_option('tc_raw_written') && strpos($h,'Tool Output')!==false, '');
// Companion write tool WITH preview keeps preview-first
list($h,$w)=p_tools(['try'=>'tc-update']); $x=p_dom($h);
t('P2l companion tool with supports_dry_run is preview-first', $x->query('//div[@id="brownie-try-tc-update"]//button[@value="preview"]')->length===1 && $x->query('//div[@id="brownie-try-tc-update"]//button[@value="apply"]')->length===0, '');
// Job tools: one click + confirm
foreach(['job-start','job-finish','undo-change','undo-job'] as $jt){
	list($h,$w)=p_tools(['try'=>$jt]); $x=p_dom($h);
	$b=$x->query('//div[@id="brownie-try-'.$jt.'"]//button[@value="apply"]');
	t("P2m job tool $jt: one button with confirm, no Preview", $b->length===1 && strpos($b->item(0)->getAttribute('onclick'),'confirm(')!==false && $x->query('//div[@id="brownie-try-'.$jt.'"]//button[@value="preview"]')->length===0, '');
}
// Editor cannot run a tool above their capability (server side)
as_user('editor1'); $cap_tool=null; foreach($all_tools as $tl){ if(!current_user_can($tl['capability'])){ $cap_tool=$tl['id']; break; } }
if($cap_tool){
	list($h,$w)=p_tools(['try'=>$cap_tool],['tool'=>$cap_tool,'brownie_run_submit'=>'run','_wpnonce'=>wp_create_nonce('brownie_run_tool_'.$cap_tool)]);
	t("P2n editor POST for a tool above their capability is refused ($cap_tool)", strpos($h,'&quot;ok&quot;: true')===false, '');
} else { t('P2n (no tool above editor capability in registry; skipped)', true, ''); }
as_user('admin');

/* ---------- P3 Preview-first on SEO & Health ---------- */
p_setup(); p_reset();
$seo_item=null; $lr=Brownie_Core::run_tool('seo-list',['post_type'=>'page','page'=>1,'per_page'=>5],['ai_name'=>'T']);
if(!empty($lr['ok']) && !empty($lr['data']['items'])) $seo_item=$lr['data']['items'][0];
$att=wp_insert_post(['post_type'=>'attachment','post_status'=>'inherit','post_mime_type'=>'image/jpeg','post_title'=>'p3 image','post_content'=>'','post_excerpt'=>'']);
$cases=[
 'seo'       => ['name'=>'brownie_seo_submit','nonce'=>'brownie_seo_save','post'=>$seo_item? ['seo'=>[$seo_item['id']=>['title'=>'P3 title','description'=>$seo_item['description'],'focus_keyword'=>$seo_item['focus_keyword'],'robots'=>$seo_item['robots'],'social_image'=>$seo_item['social_image']]],'expected_old'=>[$seo_item['id']=>['title'=>$seo_item['seo_title'],'description'=>$seo_item['description'],'focus_keyword'=>$seo_item['focus_keyword'],'robots'=>$seo_item['robots'],'social_image'=>$seo_item['social_image']]]]:null,'result'=>'SEO Preview'],
 'images'    => ['name'=>'brownie_img_submit','nonce'=>'brownie_images_save','post'=>['img'=>[$att=>['alt'=>'P3 alt','title'=>'p3 image','caption'=>'']],'expected_old'=>[$att=>['alt'=>'','title'=>'p3 image','caption'=>'']]],'result'=>'Image Changes Preview'],
 'redirects' => ['name'=>'brownie_redir_create','nonce'=>'brownie_redir_create','post'=>['source'=>'p3-old-'.wp_generate_password(5,false,false).'/','destination'=>'/p3-new/','type'=>'301','comparison'=>'exact'],'result'=>'Redirect Action Result'],
 'business'  => ['name'=>'brownie_biz_submit','nonce'=>'brownie_biz_save','post'=>['biz'=>['phone'=>$p3phone],'expected_old'=>['phone'=>(string)(Brownie_Adapters::get_business_info()['phone']??'')]],'result'=>'Business Info Update Result'],
];
foreach($cases as $tab=>$c){
	if($c['post']===null){ t("P3 $tab (skipped: no SEO items on test site)", true, ''); continue; }
	list($h,$w)=p_seo($tab);
	$x=p_dom($h);
	$no_apply = strpos($h,'value="apply"')===false && strpos($h,'Apply now')===false && strpos($h,'Save changes')===false && strpos($h,'>Apply<')===false && $x->query('//button[@name="'.$c['name'].'"][@value="preview"]')->length===1;
	t("P3a $tab tab: only Preview before preview, no Apply/Save", $no_apply && empty($w), $w);
	list($h,$w)=p_seo($tab,$c['post']+[$c['name']=>'preview','_wpnonce'=>wp_create_nonce($c['nonce'])]);
	$ap=p_apply_post($h);
	$inbox = preg_match('/<div class="brownie-box">(?:(?!<div class="brownie-box">).)*?brownie-apply-now/s',$h)===1;
	t("P3b $tab: after preview POST, Apply now is inside the result box", $ap!==null && $inbox && strpos($h,$c['result'])!==false && ($ap[$c['name']]??'')==='apply' && !empty($ap['_wpnonce']) && empty($w), ['has_ap'=>$ap!==null,'inbox'=>$inbox,'w'=>$w]);
	t("P3c $tab: Apply now carries the previewed values", $ap!==null && ($tab!=='seo' || ($ap['seo'][$seo_item['id']]['title']??'')==='P3 title') && ($tab!=='images' || ($ap['img'][$att]['alt']??'')==='P3 alt') && ($tab!=='redirects' || ($ap['destination']??'')==='/p3-new/') && ($tab!=='business' || ($ap['biz']['phone']??'')===$p3phone), $ap);
}
// Business apply from the preview box really applies
$ap=p_apply_post(p_seo('business',$cases['business']['post']+['brownie_biz_submit'=>'preview','_wpnonce'=>wp_create_nonce('brownie_biz_save')])[0]);
p_reset(); list($h,$w)=p_seo('business',$ap);
t('P3d business: posting Apply now applies the previewed field', (Brownie_Adapters::get_business_info()['phone']??'')===$p3phone, Brownie_Adapters::get_business_info()['phone']??'');
// Server side: apply posted with a bad nonce refused
list($h,$w)=p_seo('business',['brownie_biz_submit'=>'apply','biz'=>['phone'=>'x'],'expected_old'=>['phone'=>''],'_wpnonce'=>'bad']);
t('P3e business apply with bad nonce refused', in_array('EXC DIE',$w,true) && (Brownie_Adapters::get_business_info()['phone']??'')===$p3phone, $w);
// Images/SEO apply path through the handler (images only: no watchdog URL for attachments)
p_reset(); list($h,$w)=p_seo('images',p_apply_post(p_seo('images',$cases['images']['post']+['brownie_img_submit'=>'preview','_wpnonce'=>wp_create_nonce('brownie_images_save')])[0]));
t('P3f images: Apply now applies (Image Changes Saved)', strpos($h,'Image Changes Saved')!==false && get_post_meta($att,'_wp_attachment_image_alt',true)==='P3 alt', get_post_meta($att,'_wp_attachment_image_alt',true));
wp_delete_post($att,true);
p_reset();

/* ---------- P4 Home ---------- */
// Save and clear Brownie connections so the first-run state is real.
$saved_pw=[]; foreach(get_users(['fields'=>'ID']) as $uid){ $m=get_user_meta($uid,'_application_passwords',true); if($m){ $saved_pw[$uid]=$m; delete_user_meta($uid,'_application_passwords'); } }
p_setup(); p_reset();
$wpdb->query("DELETE FROM ".brownie_table_jobs());
as_user('admin'); list($h,$w)=p_home();
$pos=function($needle) use($h){ return strpos($h,$needle); };
t('P4a admin Home: Status + Pause button, Needs attention green line, tiles with Connected AIs, Manage connections link, Last 5 Jobs', $pos('Pause Brownie')!==false && $pos('Nothing needs attention.')!==false && $pos('brownie-tile-label">Connected AIs')!==false && $pos('Manage connections')!==false && $pos('Last 5 Jobs')!==false && $pos('See all activity')!==false && $pos('Calls today')===false && empty($w), ['w'=>$w]);
t('P4b admin Home: Speed meter, Environment, Self-Test are gone', strpos($h,'Speed meter')===false && strpos($h,'Environment')===false && strpos($h,'Self-Test')===false && strpos($h,'Run self-test')===false, '');
t('P4c admin Home order: Getting started < tiles < Status < Needs attention < Last 5 Jobs', $pos('brownie-getting-started')!==false && $pos('brownie-getting-started')<$pos('brownie-tiles') && $pos('brownie-tiles')<$pos('>Status<') && $pos('>Status<')<$pos('Needs attention') && $pos('Needs attention')<$pos('Last 5 Jobs'), [$pos('brownie-getting-started'),$pos('brownie-tiles'),$pos('>Status<'),$pos('Needs attention'),$pos('Last 5 Jobs')]);
$tx=p_text($h);
t('P4d admin with no AI: Getting started step "Connect an AI" is not done and links to the Connections page; no old first-run card', ($st=p_step(p_home_child('admin'),'Connect an AI'))!==null && $st['done']===false && count(array_filter($st['links'],function($u){ return strpos($u,'page=brownie-connect')!==false; }))===1 && strpos($h,'Connect your first AI')===false, '');
t('P4e Status card: Pause Brownie is a nonce POST form (toggle_pause)', strpos($h,'name="brownie_action" value="toggle_pause"')!==false && strpos($h,'name="_wpnonce"')!==false, '');
as_user('editor1'); list($h,$w)=p_home(); $tx=p_text($h);
t('P4f editor with no AI: no Manage connections link, See all activity link, no old first-run card or line', strpos($h,'Manage connections')===false && strpos($h,'See all activity')!==false && strpos($h,'Connect your first AI')===false && strpos($tx,'No AI is connected yet')===false && empty($w), ['w'=>$w]);
t('P4g editor Home: no Pause/Resume, no Connected AIs block, no self-test, still Needs attention + jobs', strpos($h,'Pause Brownie')===false && strpos($h,'Resume Brownie')===false && strpos($h,'toggle_pause')===false && strpos($h,'Calls today')===false && strpos($h,'Manage connections')===false && strpos($h,'Self-Test')===false && strpos($h,'Nothing needs attention.')!==false && strpos($h,'Last 5 Jobs')!==false && strpos($h,'Working')!==false && empty($w), ['w'=>$w]);
// Needs attention content
$g=brownie_default_guard();
$g['disabled']['ping']=['reason'=>'errors','message'=>'ping broke','time'=>gmdate('Y-m-d H:i:s')];
$g['incidents'][]=['id'=>'inc_p4a','type'=>'watchdog','tool'=>'','job_id'=>'job_p4a','message'=>'Watchdog failed for job job_p4a P4MSG','time'=>gmdate('Y-m-d H:i:s'),'dismissed'=>false];
$g['incidents'][]=['id'=>'inc_p4b','type'=>'watchdog_inconclusive','tool'=>'','job_id'=>'job_p4b','message'=>'Watchdog could not reach P4INC','time'=>gmdate('Y-m-d H:i:s'),'dismissed'=>false];
$g['incidents'][]=['id'=>'inc_p4c','type'=>'alert','tool'=>'','job_id'=>'','message'=>'Dismissed one P4GONE','time'=>gmdate('Y-m-d H:i:s'),'dismissed'=>true];
brownie_update_guard($g);
// failed job in the last 7 days without an open incident, and an old one
$jf=Brownie_Core::create_job('p4 failed','T',1); Brownie_Core::mark_job_finished($jf,['passed'=>false,'inconclusive'=>false,'failures'=>['x']],'watchdog_failed');
$jo=Brownie_Core::create_job('p4 old','T',1); Brownie_Core::mark_job_finished($jo,['passed'=>false],'watchdog_failed'); $wpdb->update(brownie_table_jobs(),['created_at'=>gmdate('Y-m-d H:i:s',time()-9*DAY_IN_SECONDS)],['job_id'=>$jo]);
as_user('admin'); list($h,$w)=p_home();
$na=substr($h,strpos($h,'Needs attention'),strpos($h,'Last 5 Jobs')-strpos($h,'Needs attention'));
$dbg=['turn'=>strpos($h,'Turn back on')!==false,'p4msg'=>strpos($h,'P4MSG')!==false,'p4inc'=>strpos($h,'P4INC')!==false,'dismiss'=>substr_count($h,'brownie_action=dismiss_incident'),'gone'=>strpos($h,'P4GONE')===false,'jf'=>strpos($na,$jf)!==false,'jo'=>strpos($na,$jo)===false,'nothing'=>strpos($h,'Nothing needs attention.')===false,'inc'=>strpos($h,'inc_p4a')!==false];

t('P4h Needs attention (admin): guard-disabled with Turn back on, open incidents with Dismiss, failed watchdog job (7 days), not dismissed/old', strpos($h,'Turn back on')!==false && strpos($h,'P4MSG')!==false && strpos($h,'P4INC')!==false && substr_count($h,'brownie_action=dismiss_incident')===2 && strpos($h,'P4GONE')===false && strpos($na,$jf)!==false && strpos($na,$jo)===false && strpos($h,'Nothing needs attention.')===false && strpos($h,'inc_p4a')!==false, $dbg);
t('P4i Dismiss link keeps page=brownie and nonce', preg_match('/page=brownie&#038;brownie_action=dismiss_incident&#038;incident_id=inc_p4a&#038;_wpnonce=/',$h)===1, '');
as_user('editor1'); list($h,$w)=p_home();
t('P4j Needs attention (editor): rows visible, no Dismiss / Turn back on', strpos($h,'P4MSG')!==false && strpos($h,'dismiss_incident')===false && strpos($h,'Turn back on')===false && strpos(substr($h,strpos($h,'Needs attention')),$jf)!==false, '');
// Brownie Alert admin notice: hidden on Home only
as_user('admin');
$notice=function($page){ $_GET=['page'=>$page]; ob_start(); Brownie_Guard::render_admin_notices(); $o=ob_get_clean(); $_GET=[]; return $o; };
t('P4k "Brownie Alert" notice hidden on Home', strpos($notice('brownie'),'Brownie Alert')===false, '');
foreach(['brownie-seo','brownie-tools','brownie-log','brownie-connect','brownie-settings'] as $pg){ t("P4l \"Brownie Alert\" notice still shown on $pg", strpos($notice($pg),'Brownie Alert')!==false && strpos($notice($pg),'P4MSG')!==false, ''); }
t('P4m notice also shown outside Brownie pages (dashboard)', strpos($notice('') ,'Brownie Alert')!==false, '');
brownie_update_guard(brownie_default_guard());
$wpdb->query($wpdb->prepare("DELETE FROM ".brownie_table_jobs()." WHERE job_id IN (%s,%s)",$jf,$jo));
// Connected AI present: first-run line disappears
$pw_user=get_user_by('login','admin')->ID; $created=WP_Application_Passwords::create_new_application_password($pw_user,['name'=>'Brownie AI','app_id'=>BROWNIE_DSH_APP_ID]);
// Brownie caches the connection count once per request, so Home is rendered in a fresh PHP process (child) after the password exists.
$child=tempnam(sys_get_temp_dir(),'p4n').'.php';
file_put_contents($child,'<?php require "/home/claude/wptest/lib.php"; require_once ABSPATH."wp-admin/includes/admin.php"; as_user("admin"); set_current_screen("toplevel_page_brownie"); $_GET=["page"=>"brownie"]; $_SERVER["REQUEST_METHOD"]="GET"; ob_start(); Brownie_Admin::render_dashboard_page(); echo "\n@@HOME@@".base64_encode(ob_get_clean());');
$out=(string)shell_exec('php '.escapeshellarg($child).' 2>/dev/null'); @unlink($child);
$h=($p=strpos($out,'@@HOME@@'))!==false ? (string)base64_decode(substr($out,$p+8)) : '';
$st=p_step($h,'Connect an AI');
// With a connected AI: Getting started step "Connect an AI" is done (no button) and the Connected AIs tile shows 1.
t('P4n with a connected AI: "Connect an AI" step done, tile Connected AIs shows 1', $h!=='' && $st!==null && $st['done']===true && $st['links']===[] && strpos($h,'Connect your first AI')===false && preg_match('/brownie-tile-num">1<\/span><span class="brownie-tile-label">Connected AIs</',$h)===1, $h===''?'child render failed':'');
if(!is_wp_error($created)) WP_Application_Passwords::delete_application_password($pw_user,$created[1]['uuid']);
foreach($saved_pw as $uid=>$m){ update_user_meta($uid,'_application_passwords',$m); }
p_reset();

/* ---------- P5 Settings tabs ---------- */
p_setup(); as_user('admin');
$fields=['general'=>['alert_email','auto_purge','log_404','editors_php_errors'],'safety'=>['rate_per_minute','rate_per_hour','retention_days'],'advanced'=>['trusted_proxy_header','remove_data_on_uninstall']];
foreach($fields as $tab=>$mine){
	list($h,$w)=p_settings($tab);
	$others=array_diff(array_merge(...array_values($fields)),$mine);
	$has=true; foreach($mine as $f){ if(strpos($h,'name="'.$f.'"')===false) $has=false; }
	$hasno=true; foreach($others as $f){ if(strpos($h,'name="'.$f.'"')!==false) $hasno=false; }
	t("P5a settings/$tab renders only its fields + hidden settings_group", $has && $hasno && strpos($h,'name="settings_group" value="'.$tab.'"')!==false && substr_count($h,'name="settings_group"')===1 && strpos($h,'name="brownie_action" value="save_settings"')!==false && empty($w), ['w'=>$w]);
}
list($h,$w)=p_settings('safety'); t('P5b safety tab has the Speed meter', strpos($h,'Speed meter')!==false && strpos($h,'Changes this minute:')!==false && strpos($h,'Changes this hour:')!==false, '');
list($h,$w)=p_settings('advanced'); t('P5c advanced tab has Environment + Self-Test + Run self-test', strpos($h,'Environment')!==false && strpos($h,'Version:')!==false && strpos($h,BROWNIE_VERSION)!==false && strpos($h,'Self-Test')!==false && strpos($h,'Run self-test')!==false && strpos($h,'Self-Test Results')===false, '');
list($h,$w)=p_settings('general'); t('P5d general tab has no Speed meter/Environment/Self-Test', strpos($h,'Speed meter')===false && strpos($h,'Environment')===false && strpos($h,'Self-Test')===false, '');
foreach([[],['tab'=>'nonsense']] as $_x){ list($h,$w)=p_render('Brownie_Admin_Screens_D::render_settings_page',['page'=>'brownie-settings']+$_x); t('P5e settings default tab is General '.json_encode($_x), strpos($h,'name="alert_email"')!==false && preg_match('/class="nav-tab nav-tab-active"[^>]*>General</',$h)===1, ''); }
// Saves only touch their own group
$S=function(){ return brownie_get_settings(); };
$s=$S(); $s['log_404']=false; $s['auto_purge']=true; $s['editors_php_errors']=true; $s['alert_email']='keep@example.com'; $s['rate_per_minute']=77; $s['rate_per_hour']=777; $s['retention_days']=33; $s['remove_data_on_uninstall']=true; $s['trusted_proxy_header']='x_forwarded_for'; brownie_update_settings($s);
$nonce=wp_create_nonce('brownie_save_settings');
$r=p_action(['page'=>'brownie-settings','tab'=>'general'],['brownie_action'=>'save_settings','settings_group'=>'general','_wpnonce'=>$nonce,'alert_email'=>'','log_404'=>'1']); $a=$S();
t('P5f save general (404 logging on): only general fields change', $r==='' && $a['log_404']===true && $a['auto_purge']===false && $a['editors_php_errors']===false && $a['alert_email']==='' && $a['rate_per_minute']===77 && $a['rate_per_hour']===777 && $a['retention_days']===33 && $a['remove_data_on_uninstall']===true && $a['trusted_proxy_header']==='x_forwarded_for', $a);
$s=$S(); $s['log_404']=true; $s['auto_purge']=true; $s['editors_php_errors']=true; $s['alert_email']='keep@example.com'; brownie_update_settings($s);
$r=p_action(['page'=>'brownie-settings','tab'=>'safety'],['brownie_action'=>'save_settings','settings_group'=>'safety','_wpnonce'=>$nonce,'rate_per_minute'=>'55','rate_per_hour'=>'555','retention_days'=>'44']); $a=$S();
t('P5g save safety: limits change, 404 logging / auto purge / editors / email / uninstall / proxy untouched', $r==='' && $a['rate_per_minute']===55 && $a['rate_per_hour']===555 && $a['retention_days']===44 && $a['log_404']===true && $a['auto_purge']===true && $a['editors_php_errors']===true && $a['alert_email']==='keep@example.com' && $a['remove_data_on_uninstall']===true && $a['trusted_proxy_header']==='x_forwarded_for', $a);
$r=p_action(['page'=>'brownie-settings','tab'=>'advanced'],['brownie_action'=>'save_settings','settings_group'=>'advanced','_wpnonce'=>$nonce,'trusted_proxy_header'=>'cf_connecting_ip']); $a=$S();
t('P5h save advanced (uninstall box unticked): only advanced fields change', $r==='' && $a['trusted_proxy_header']==='cf_connecting_ip' && $a['remove_data_on_uninstall']===false && $a['log_404']===true && $a['auto_purge']===true && $a['rate_per_minute']===55 && $a['alert_email']==='keep@example.com', $a);
$r=p_action(['page'=>'brownie-settings','tab'=>'advanced'],['brownie_action'=>'save_settings','settings_group'=>'advanced','_wpnonce'=>$nonce,'trusted_proxy_header'=>'evil']); $a=$S();
t('P5i invalid proxy header falls back to none', $a['trusted_proxy_header']==='none', $a['trusted_proxy_header']);
// Limits keep their clamping
$r=p_action(['page'=>'brownie-settings','tab'=>'safety'],['brownie_action'=>'save_settings','settings_group'=>'safety','_wpnonce'=>$nonce,'rate_per_minute'=>'99999','rate_per_hour'=>'0','retention_days'=>'abc']); $a=$S();
t('P5j limits are clamped (1000 / 1 / 1)', $a['rate_per_minute']===1000 && $a['rate_per_hour']===1 && $a['retention_days']===1, [$a['rate_per_minute'],$a['rate_per_hour'],$a['retention_days']]);
// Invalid email refused with the notice, nothing saved
p_reset(); $before=$S();
$r=p_action(['page'=>'brownie-settings','tab'=>'general'],['brownie_action'=>'save_settings','settings_group'=>'general','_wpnonce'=>$nonce,'alert_email'=>'not-an-email','log_404'=>'0']);
list($h,$w)=p_settings('general'); $a=$S();
t('P5k invalid alert email refused (notice shown, nothing saved)', strpos($h,'Invalid alert email address. Settings were not saved.')!==false && $a['alert_email']===$before['alert_email'] && $a['log_404']===$before['log_404'], '');
p_reset();
// Missing / unknown group saves nothing
$before=$S(); $r=p_action(['page'=>'brownie-settings'],['brownie_action'=>'save_settings','_wpnonce'=>$nonce,'rate_per_minute'=>'9']); list($h,$w)=p_settings('general'); $a=$S();
t('P5l POST without settings_group saves nothing', $a==$before && strpos($h,'Nothing was saved')!==false, ''); p_reset();
// Bad nonce / editor refused (server side)
$r=p_action(['page'=>'brownie-settings'],['brownie_action'=>'save_settings','settings_group'=>'safety','_wpnonce'=>'bad','rate_per_minute'=>'9']);
t('P5m settings save with bad nonce refused', $r==='DIE' || $S()['rate_per_minute']!==9, $r);
as_user('editor1'); $before=$S();
$r=p_action(['page'=>'brownie-settings'],['brownie_action'=>'save_settings','settings_group'=>'safety','_wpnonce'=>wp_create_nonce('brownie_save_settings'),'rate_per_minute'=>'9']);
t('P5n editor cannot save settings (server side)', $r==='DIE' && $S()['rate_per_minute']===$before['rate_per_minute'], $r);
list($h,$w)=p_settings('general'); t('P5o editor sees nothing on the Settings page', strpos($h,'alert_email')===false, strlen($h));
// Self-test: admin works (on advanced tab), editor refused
as_user('editor1'); p_reset();
$r=p_action(['page'=>'brownie-settings','tab'=>'advanced'],['brownie_action'=>'run_selftest','_wpnonce'=>wp_create_nonce('brownie_selftest')]);
t('P5p editor self-test refused', $r==='DIE' && Brownie_Admin::get_selftest()===null, $r);
as_user('admin'); p_reset();
$r=p_action(['page'=>'brownie-settings','tab'=>'advanced'],['brownie_action'=>'run_selftest','_wpnonce'=>wp_create_nonce('brownie_selftest')]);
list($h,$w)=p_settings('advanced');
t('P5q admin self-test on Advanced tab shows Self-Test Results (ping PASS)', $r==='' && strpos($h,'Self-Test Results')!==false && strpos($h,'<code>ping</code>')!==false && strpos($h,'PASS')!==false && empty($w), ['r'=>$r,'w'=>$w]);
list($h,$w)=p_home(); t('P5r self-test results never appear on Home', strpos($h,'Self-Test Results')===false, '');
p_reset();
// restore sane settings for anything running later
$s=$S(); $s['rate_per_minute']=120; $s['rate_per_hour']=1000; $s['retention_days']=90; $s['alert_email']=''; $s['trusted_proxy_header']='none'; $s['remove_data_on_uninstall']=false; $s['log_404']=true; brownie_update_settings($s);

/* ---------- P6 Connections AI tab: Connected AIs panel first ---------- */
as_user('admin'); p_reset();
list($h,$w)=p_render('Brownie_Admin_Screens_C::render_connections_page',['page'=>'brownie-connect','tab'=>'ai']);
$pp=strpos($h,'Your connected AIs'); $s1=strpos($h,'id="brownie-conn-wizard"');
// The connected-AIs section (heading + cards or empty state) comes first, once, before the Connect an AI wizard.
t('P6a Connections ai tab: Your connected AIs section comes before the Connect an AI wizard', $pp!==false && $s1!==false && $pp<$s1 && substr_count($h,'Your connected AIs')===1 && empty($w), [$pp,$s1,'w'=>$w]);
// Cards or the empty state, the history block with its note, and the proxy hint linking to Settings -> Advanced.
t('P6b connected AIs section has cards or empty state, history, note and the proxy hint links to Settings -> Advanced', (strpos($h,'brownie-conn-list')!==false || strpos($h,'brownie-conn-empty')!==false) && strpos($h,'Recent access history')!==false && strpos($h,'are not verified identities')!==false && strpos($h,'page=brownie-settings&#038;tab=advanced')!==false, '');
// Wizard offers the five AI choices; the Advanced fold holds the manual setup (user picker, token form with old POST names, test form).
$x6=p_dom($h); $choices=[]; foreach($x6->query('//details[@id="brownie-conn-wizard"]//input[@name="brownie_conn_ai"]/@value') as $v) $choices[]=$v->nodeValue;
$adv='//details[@id="brownie-conn-advanced"]';
$pw_form_ok = !(function_exists('wp_is_application_passwords_available') && wp_is_application_passwords_available()) || $x6->query($adv.'//form//input[@name="brownie_connect_action"][@value="create_app_pw"]')->length===1;
t('P6c wizard has the five choices; Advanced fold has the manual setup form (create_app_pw, test_connection)', $choices===['claude-code','claude-desktop','codex','dsh','other'] && $x6->query($adv.'//select[@name="connect_user_id"]')->length===1 && $pw_form_ok && $x6->query($adv.'//form//input[@name="brownie_connect_action"][@value="test_connection"]')->length===1, $choices);
// Secrets / results are rendered in the same response (no redirect). Application Passwords are unavailable over http in the test site,
// so use the Test connection result box (same mechanism: rendered in the POST response, after the panel).
$uid_sel=get_user_by('login','admin')->ID;
list($h,$w)=p_render('Brownie_Admin_Screens_C::render_connections_page',['page'=>'brownie-connect','tab'=>'ai','connect_user_id'=>$uid_sel],['brownie_connect_action'=>'test_connection','connect_user_id'=>$uid_sel,'_wpnonce'=>wp_create_nonce('brownie_connect_test_'.$uid_sel)]);
t('P6d POST result (Connection Test Result) rendered in the same response, after the connected-AIs section', strpos($h,'Connection Test Result')!==false && strpos($h,'&quot;ok&quot;: true')!==false && strpos($h,'Your connected AIs')!==false && strpos($h,'Your connected AIs')<strpos($h,'Connection Test Result') && empty($w), $w);
t('P6e connections ai tab renders no redirect/headers (output present)', strlen($h)>3000, strlen($h));

/* ---------- P7 misc ---------- */
// Plugin header version equals the BROWNIE_VERSION constant.
t('P7a version: header matches BROWNIE_VERSION constant', preg_match('/^ \* Version: (.+)$/m',file_get_contents(WP_PLUGIN_DIR.'/brownie/brownie.php'),$vm)===1 && trim($vm[1])===BROWNIE_VERSION, BROWNIE_VERSION);
t('P7b render_run_page removed (Run a tool lives in Tools)', !method_exists('Brownie_Admin','render_run_page'), '');
// leave the site in a clean, unpaused state
p_setup(false); p_reset();
