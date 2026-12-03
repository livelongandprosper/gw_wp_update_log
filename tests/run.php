<?php
// Simple test of the plugin logic without a WordPress installation (WordPress functions are stubbed).
// Usage: php tests/run.php
$base = sys_get_temp_dir() . '/gw_wp_update_log_test_' . getmypid();
foreach( array( '/content/plugins/a', '/content/plugins/b', '/content/themes/t1', '/content/gw_wp_update_logs' ) as $d ) { mkdir( $base . $d, 0777, true ); }
define('WPINC','wp-includes'); define('ABSPATH',$base.'/'); define('WP_CONTENT_DIR',$base.'/content'); define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
$GLOBALS['opt']=[]; $GLOBALS['hooks']=[]; $GLOBALS['wp_version']='6.8.1';
function plugin_dir_path($f){return dirname($f).'/';} function plugins_url(){return '';}
function register_activation_hook(){} function register_deactivation_hook(){}
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h]=$cb;} function add_filter($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h]=$cb;}
function get_option($k,$d=false){return $GLOBALS['opt'][$k]??$d;} function update_option($k,$v,$a=null){$GLOBALS['opt'][$k]=$v;} function delete_option($k){unset($GLOBALS['opt'][$k]);}
function validate_file($f){return (strpos($f,'..')!==false||substr($f,0,1)==='/')?1:0;}
function get_file_data($p,$h){$c=file_get_contents($p);$o=[];foreach($h as $k=>$r){$o[$k]=preg_match('/^[ \t\/*#@]*'.preg_quote($r,'/').':(.*)$/mi',$c,$m)?trim($m[1]):'';}return $o;}
function get_plugin_data($p){return get_file_data($p,['Name'=>'Plugin Name','Version'=>'Version']);}
function get_theme_root($s){return WP_CONTENT_DIR.'/themes';}
function home_url(){return 'https://www.libske-stb.de/';} function wp_parse_url($u,$c){return parse_url($u,$c);}
function wp_date($f,$t=null){return date($f,$t??time());}
function wp_get_current_user(){return (object)['display_name'=>'admin'];}
function current_user_can(){return true;} function __($s){return $s;} function esc_html__($s){return $s;} function esc_html($s){return htmlspecialchars($s);} function esc_attr($s){return htmlspecialchars($s);} function esc_textarea($s){return htmlspecialchars($s);} function esc_url($s){return $s;} function admin_url($s){return '/wp-admin/'.$s;} function wp_json_encode($x){return json_encode($x);} function wp_nonce_field(){echo '<nonce>';} function sanitize_key($s){return $s;} function wp_unslash($s){return $s;} function absint($n){return abs((int)$n);}
function plug($d,$v){file_put_contents(WP_PLUGIN_DIR."/$d/$d.php","<?php\n/*\nPlugin Name: Plug ".strtoupper($d)."\nVersion: $v\n*/");}
function theme($v){file_put_contents(WP_CONTENT_DIR.'/themes/t1/style.css',"/*\nTheme Name: Thema Eins\nVersion: $v\n*/");}
function ok($c,$m){echo ($c?'ok   ':'FAIL ').$m."\n"; if(!$c)$GLOBALS['fail']=1;}
require isset($argv[1]) ? $argv[1] : dirname(__DIR__).'/gw_wp_update_log/gw_wp_update_log.php';
$h=$GLOBALS['hooks']; $E='gw_wp_update_log_entries';

// bulk: a succeeds, b fails (version unchanged), c was up to date (never attempted)
plug('a','1.0'); plug('b','2.0');
$h['upgrader_pre_download'](false,'pkg',null,['plugin'=>'a/a.php']); $h['upgrader_pre_install'](true,['plugin'=>'a/a.php']); plug('a','1.1');
$h['upgrader_pre_download'](false,'pkg',null,['plugin'=>'b/b.php']);
$h['upgrader_process_complete'](null,['action'=>'update','type'=>'plugin','bulk'=>true,'plugins'=>['a/a.php','b/b.php','c/c.php']]);
$e=$GLOBALS['opt'][$E];
ok(count($e)===2,'bulk: 2 entries, untouched plugin skipped');
ok($e[0]['name']==='Plug A'&&$e[0]['old']==='1.0'&&$e[0]['new']==='1.1'&&$e[0]['success']===true,'bulk: a 1.0 -> 1.1 success');
ok($e[1]['success']===false&&$e[1]['old']==='2.0','bulk: b failed');
// single (automatic) update of a again, pre_install only
$h['upgrader_pre_install'](true,['plugin'=>'a/a.php']); plug('a','1.2');
$h['upgrader_process_complete'](null,['action'=>'update','type'=>'plugin','plugin'=>'a/a.php']);
// theme
theme('3.0'); $h['upgrader_pre_download'](false,'pkg',null,['theme'=>'t1']); theme('3.1');
$h['upgrader_process_complete'](null,['action'=>'update','type'=>'theme','themes'=>['t1']]);
// core, install action, translation
$h['_core_updated_successfully']('6.9');
$h['upgrader_pre_install'](true,['type'=>'plugin','action'=>'install']);
$h['upgrader_process_complete'](null,['action'=>'install','type'=>'plugin']);
$h['upgrader_process_complete'](null,['action'=>'update','type'=>'translation','translations'=>[]]);
$e=$GLOBALS['opt'][$E]; ok(count($e)===5,'5 entries total, install/translation ignored');
ok($e[3]['type']==='theme'&&$e[3]['name']==='Thema Eins'&&$e[3]['old']==='3.0'&&$e[3]['new']==='3.1','theme logged');
ok($e[4]['type']==='core'&&$e[4]['old']==='6.8.1'&&$e[4]['new']==='6.9','core logged');

$o=new gw_wp_update_log(); $r=new ReflectionClass($o);
$call=function($n,...$a)use($o,$r){$m=$r->getMethod($n);$m->setAccessible(true);return $m->invoke($o,...$a);};
$u=$call('get_unreported_updates'); ok(count($u)===3&&$u[0]['old']==='1.0'&&$u[0]['new']==='1.2','merged a 1.0 -> 1.2, failed b excluded');
$GLOBALS['opt']['gw_wp_update_log_settings']=['recipient'=>'n@example.org','salutation'=>'Hallo Frau Libske,','sender'=>'Gregor Wendland'];
echo "---\n".$call('get_mail_subject')."\n---\n".$call('get_mail_body',$u,$call('get_settings'))."\n---\n";

// legacy cleanup
$d=WP_CONTENT_DIR.'/gw_wp_update_logs/';
foreach(['2026-11-01_gw_wp_update_log.txt','2026-11-01_gw_wp_update_log_raw.txt','2026-11-01_gw_wp_update_log_short.txt','2026-11-01_gw_wp_update_log_raw_other.txt','notes.txt','2026-11-01_gw_wp_update_log.txt.bak','x2026-11-01_gw_wp_update_log.txt'] as $f) file_put_contents($d.$f,'x');
mkdir($d.'2026-11-02_gw_wp_update_log.txt'); symlink(__FILE__,$d.'2026-11-03_gw_wp_update_log.txt');
file_put_contents($d.'index.php',"<?php\n// silence!\n"); file_put_contents($d.'.htaccess',"Require all denied\n\nOrder allow,deny\nDeny from all\n");
ok($call('delete_legacy_log_files')===4,'4 legacy files deleted');
$left=array_values(array_diff(scandir($d),['.','..'])); sort($left); echo implode(' | ',$left)."\n";
ok(count($left)===7&&is_file(__FILE__),'foreign files, dir, symlink (and its target) and helpers kept');
rmdir($d.'2026-11-02_gw_wp_update_log.txt'); unlink($d.'2026-11-03_gw_wp_update_log.txt'); unlink($d.'notes.txt'); unlink($d.'2026-11-01_gw_wp_update_log.txt.bak'); unlink($d.'x2026-11-01_gw_wp_update_log.txt');
file_put_contents($d.'2026-11-05_gw_wp_update_log.txt','x');
ok($call('delete_legacy_log_files')===1&&!is_dir($d),'empty directory with own helper files removed');

ob_start(); $o->gw_wp_display_update_log_page(); $html=ob_get_clean();
ok(strpos($html,'Plug A')!==false&&substr_count($html,'<form')===3&&substr_count($html,'</form>')===3,'page renders');
exit(!empty($GLOBALS['fail'])?1:0);
