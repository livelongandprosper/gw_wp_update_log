<?php
// Tests the plugin logic without a WordPress installation (WordPress functions are stubbed).
// Usage: php tests/run.php [path/to/gw_wp_update_log.php]
error_reporting( E_ALL );
set_error_handler( function( $no, $str, $file, $line ) { throw new ErrorException( $str, 0, $no, $file, $line ); } );

$base = sys_get_temp_dir() . '/gw_wp_update_log_test_' . getmypid();
foreach( array( '/content/plugins/a', '/content/plugins/b', '/content/themes/t1', '/content/gw_wp_update_logs' ) as $d ) {
	mkdir( $base . $d, 0777, true );
}
function remove_dir( $dir ) {
	foreach( array_diff( scandir( $dir ), array( '.', '..' ) ) as $n ) {
		$p = $dir . '/' . $n;
		( is_dir( $p ) && !is_link( $p ) ) ? remove_dir( $p ) : unlink( $p );
	}
	rmdir( $dir );
}
register_shutdown_function( function() use ( $base ) { if( is_dir( $base ) ) { chmod( $base . '/content', 0777 ); remove_dir( $base ); } } );

define( 'WPINC', 'wp-includes' );
define( 'ABSPATH', $base . '/' );
define( 'WP_CONTENT_DIR', $base . '/content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
$GLOBALS['opt'] = array(); $GLOBALS['site_opt'] = array(); $GLOBALS['transients'] = array(); $GLOBALS['hooks'] = array(); $GLOBALS['wp_version'] = '6.8.1'; $GLOBALS['user'] = 'admin'; $GLOBALS['remote_get_cb'] = null; $GLOBALS['multisite'] = false; $GLOBALS['network_active'] = false; $GLOBALS['network_caps'] = true; $GLOBALS['menus'] = array();

class Redirect extends Exception {}
class WP_Error {}
function register_activation_hook() {} function register_deactivation_hook() {}
function add_action( $h, $cb ) { $GLOBALS['hooks'][ $h ] = $cb; } function add_filter( $h, $cb ) { $GLOBALS['hooks'][ $h ] = $cb; }
function get_option( $k, $d = false ) { return isset( $GLOBALS['opt'][ $k ] ) ? $GLOBALS['opt'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; } function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); }
function is_multisite() { return !empty( $GLOBALS['multisite'] ); }
function is_plugin_active_for_network( $p ) { return !empty( $GLOBALS['network_active'] ); }
function get_site_option( $k, $d = false ) { return isset( $GLOBALS['site_opt'][ $k ] ) ? $GLOBALS['site_opt'][ $k ] : $d; }
function update_site_option( $k, $v ) { $GLOBALS['site_opt'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['site_opt'][ $k ] ); return true; }
function get_current_network_id() { return 1; }
function network_home_url() { return 'https://network.example.org/'; }
function network_admin_url( $s ) { return '/wp-admin/network/' . $s; }
function add_management_page( $pt, $mt, $cap, $slug, $cb ) { $GLOBALS['menus'][] = array( 'admin', $slug, $cap ); }
function add_submenu_page( $p, $pt, $mt, $cap, $slug, $cb ) { $GLOBALS['menus'][] = array( $p, $slug, $cap ); }
function get_site_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_site_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_site_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_remote_get( $u, $a = array() ) { return is_callable( $GLOBALS['remote_get_cb'] ) ? call_user_func( $GLOBALS['remote_get_cb'], $u, $a ) : array( 'response' => array( 'code' => 500 ), 'body' => '' ); }
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) && isset( $r['response']['code'] ) ? $r['response']['code'] : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) && isset( $r['body'] ) ? $r['body'] : ''; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function wp_cache_delete() {}
function validate_file( $f ) { return ( strpos( $f, '..' ) !== false || substr( $f, 0, 1 ) === '/' ) ? 1 : 0; }
function get_file_data( $p, $h ) { $c = file_get_contents( $p ); $o = array(); foreach( $h as $k => $r ) { $o[ $k ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $r, '/' ) . ':(.*)$/mi', $c, $m ) ? trim( $m[1] ) : ''; } return $o; }
function get_plugin_data( $p ) { return get_file_data( $p, array( 'Name' => 'Plugin Name', 'Version' => 'Version' ) ); }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function home_url() { return 'https://www.example.org/'; } function wp_parse_url( $u, $c ) { return parse_url( $u, $c ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t === null ? 1796300000 : $t ); } // fixed "now": 2026-12-03
function wp_get_current_user() { return (object) array( 'display_name' => $GLOBALS['user'] ); }
function current_user_can( $cap = '' ) { return $cap === 'manage_network_options' ? !empty( $GLOBALS['network_caps'] ) : true; } function check_admin_referer() { return 1; }
function __( $s ) { return $s; } function esc_html__( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); } function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); } function esc_textarea( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_url( $s ) { return $s; } function esc_url_raw( $s, $p = null ) { $s = trim( (string) $s ); if( is_array( $p ) ) { $scheme = parse_url( $s, PHP_URL_SCHEME ); return ( is_string( $scheme ) && in_array( strtolower( $scheme ), $p, true ) ) ? $s : ''; } return $s; } function admin_url( $s ) { return '/wp-admin/' . $s; } function wp_json_encode( $x, $o = 0 ) { return json_encode( $x, $o ); }
function wp_nonce_field() { echo '<nonce>'; } function wp_unslash( $s ) { return $s; } function absint( $n ) { return abs( (int) $n ); }
function sanitize_key( $s ) { return is_scalar( $s ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ) : ''; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function sanitize_email( $s ) { if( strlen( $s ) < 6 ) { return ''; } return preg_replace( '/[^a-z0-9@._+\-]/i', '', $s ); } // like WordPress: fatal on arrays
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function wp_safe_redirect( $u ) { throw new Redirect( $u ); }

function plug( $d, $v ) { file_put_contents( WP_PLUGIN_DIR . "/$d/$d.php", "<?php\n/*\nPlugin Name: Plug " . strtoupper( $d ) . "\nVersion: $v\n*/" ); }
function theme( $v ) { file_put_contents( WP_CONTENT_DIR . '/themes/t1/style.css', "/*\nTheme Name: Thema Eins\nVersion: $v\n*/" ); }
function ok( $c, $m ) { echo ( $c ? 'ok   ' : 'FAIL ' ) . $m . "\n"; $GLOBALS[ $c ? 'passed' : 'failed' ]++; }
$GLOBALS['passed'] = 0; $GLOBALS['failed'] = 0;

require isset( $argv[1] ) ? $argv[1] : dirname( __DIR__ ) . '/gw_wp_update_log/gw_wp_update_log.php';
$h = $GLOBALS['hooks']; $E = 'gw_wp_update_log_entries'; $S = 'gw_wp_update_log_settings';
$o = new gw_wp_update_log(); $r = new ReflectionClass( $o );
$call = function( $n ) use ( $o, $r ) { $a = array_slice( func_get_args(), 1 ); $m = $r->getMethod( $n ); if( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); } return $m->invokeArgs( $o, $a ); };
$post = function( $data ) use ( $o ) { $_POST = $data; try { $o->handle_admin_action(); } catch( Redirect $e ) { return $e->getMessage(); } return ''; };
$page = function() use ( $o ) { ob_start(); $o->gw_wp_display_update_log_page(); return ob_get_clean(); };
$entry = function( $slug, $old, $new, $success = true, $reported = false, $time = 100 ) { return array( 'time' => $time, 'type' => 'plugin', 'slug' => $slug, 'name' => 'Plug ' . $slug, 'old' => $old, 'new' => $new, 'success' => $success, 'reported' => $reported ); };

echo "# recording\n";
// bulk: a succeeds, b fails (version unchanged), c was up to date (never attempted)
plug( 'a', '1.0' ); plug( 'b', '2.0' );
$h['upgrader_pre_download']( false, 'pkg', null, array( 'plugin' => 'a/a.php' ) ); $h['upgrader_pre_install']( true, array( 'plugin' => 'a/a.php' ) ); plug( 'a', '1.1' );
$h['upgrader_pre_download']( false, 'pkg', null, array( 'plugin' => 'b/b.php' ) );
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'plugin', 'bulk' => true, 'plugins' => array( 'a/a.php', 'b/b.php', 'c/c.php' ) ) );
$e = $GLOBALS['opt'][ $E ];
ok( count( $e ) === 2, 'bulk: 2 entries, plugin without update attempt skipped' );
ok( $e[0]['name'] === 'Plug A' && $e[0]['old'] === '1.0' && $e[0]['new'] === '1.1' && $e[0]['success'] === true, 'bulk: a 1.0 -> 1.1 success' );
ok( $e[1]['success'] === false && $e[1]['old'] === '2.0', 'bulk: b failed' );
// single (automatic) update, pre_install only
$h['upgrader_pre_install']( true, array( 'plugin' => 'a/a.php' ) ); plug( 'a', '1.2' );
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'plugin', 'plugin' => 'a/a.php' ) );
theme( '3.0' ); $h['upgrader_pre_download']( false, 'pkg', null, array( 'theme' => 't1' ) ); theme( '3.1' );
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'theme', 'themes' => array( 't1' ) ) );
$h['_core_updated_successfully']( '6.9' );
$h['_core_updated_successfully']( '6.8.1' ); $h['_core_updated_successfully']( '' );
$h['upgrader_pre_install']( true, array( 'type' => 'plugin', 'action' => 'install' ) );
$h['upgrader_process_complete']( null, array( 'action' => 'install', 'type' => 'plugin' ) );
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'translation', 'translations' => array() ) );
$h['upgrader_pre_download']( false, 'pkg', null, array( 'plugin' => '../evil.php' ) ); $h['upgrader_pre_download']( false, 'pkg' ); $h['upgrader_pre_install']( true, 'nonsense' );
$h['upgrader_process_complete']( null, 'nonsense' ); $h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( array( 'x' ), 5 ) ) );
$e = $GLOBALS['opt'][ $E ];
ok( count( $e ) === 5, '5 entries: install, translation, same/empty core version and malformed hook data ignored' );
ok( $e[3]['type'] === 'theme' && $e[3]['name'] === 'Thema Eins' && $e[3]['old'] === '3.0' && $e[3]['new'] === '3.1', 'theme logged' );
ok( $e[4]['type'] === 'core' && $e[4]['old'] === '6.8.1' && $e[4]['new'] === '6.9', 'core logged with old and new version' );
// single update that fails while downloading: WordPress never fires upgrader_process_complete
$h['shutdown'](); // flushes ../evil.php (unreadable, counts as failed)
$n = count( $GLOBALS['opt'][ $E ] );
$h['upgrader_pre_download']( false, 'pkg', null, array( 'plugin' => 'b/b.php' ) );
$h['shutdown'](); $h['shutdown']();
$e = $GLOBALS['opt'][ $E ]; $last = end( $e );
ok( count( $e ) === $n + 1 && $last['slug'] === 'b/b.php' && $last['success'] === false, 'failed single update logged once at shutdown' );

echo "# e-mail\n";
$GLOBALS['opt'][ $E ] = array( $e[0], $e[1], $e[2], $e[3], $e[4] );
$u = $call( 'get_unreported_updates' );
ok( count( $u ) === 3 && $u[0]['old'] === '1.0' && $u[0]['new'] === '1.2', 'two updates of a merged to 1.0 -> 1.2, failed b excluded' );
ok( $call( 'get_mail_subject' ) === 'Update Check für Homepage example.org Dezember 2026', 'subject: host without www, German month' );
$GLOBALS['opt'][ $S ] = array( 'recipient' => 'kundin@example.org', 'salutation' => 'Guten Tag Frau Muster,', 'sender' => 'Max Beispiel' );
$expected = "Guten Tag Frau Muster,\n\nIhre Website example.org ist wieder auf dem aktuellen Stand.\n\nFolgende Schritte sind erfolgt:\n"
	. "- erstellen einer vollständigen Sicherheitskopie Ihrer Website\n"
	. "- Updates durchführen (Plugin Plug A von Version 1.0 auf Version 1.2, Theme Thema Eins von Version 3.0 auf Version 3.1, WordPress Basissoftware von Version 6.8.1 auf Version 6.9)\n"
	. "- Funktionstest\n\n\nViele Grüße\n\nMax Beispiel";
ok( $call( 'get_mail_body', $u, $call( 'get_settings' ) ) === $expected, 'body: exact text' );
unset( $GLOBALS['opt'][ $S ] );
$body = $call( 'get_mail_body', array( array( 'type' => 'plugin', 'name' => 'X', 'old' => '', 'new' => '2.0' ) ), $call( 'get_settings' ) );
ok( strpos( $body, "Guten Tag,\n" ) === 0 && substr( $body, -5 ) === 'admin' && strpos( $body, '(Plugin X auf Version 2.0)' ) !== false, 'body: defaults, sender falls back to user, no old version' );
$GLOBALS['opt'][ $S ] = array( 'formality' => 'du', 'salutation' => '', 'sender' => 'Max' );
$du_settings = $call( 'get_settings' );
$du_body = $call( 'get_mail_body', array( array( 'type' => 'plugin', 'name' => 'X', 'old' => '1.0', 'new' => '2.0' ) ), $du_settings );
ok( $du_settings['salutation'] === 'Hallo,' && strpos( $du_body, "Hallo,\n\nDeine Website example.org ist wieder auf dem aktuellen Stand." ) === 0 && strpos( $du_body, 'Sicherheitskopie deiner Website' ) !== false, 'body: du formality with default salutation' );
$GLOBALS['opt'][ $S ] = array( 'formality' => 'du', 'salutation' => 'Hallo Max,', 'sender' => 'Anna' );
$du_custom = $call( 'get_mail_body', array( array( 'type' => 'plugin', 'name' => 'X', 'old' => '1.0', 'new' => '2.0' ) ), $call( 'get_settings' ) );
ok( strpos( $du_custom, "Hallo Max,\n\nDeine Website example.org" ) === 0, 'body: du formality keeps custom salutation' );
$GLOBALS['opt'][ $S ] = array( 'formality' => 'eure', 'salutation' => '', 'sender' => 'Max' );
$eure_settings = $call( 'get_settings' );
$eure_body = $call( 'get_mail_body', array( array( 'type' => 'plugin', 'name' => 'X', 'old' => '1.0', 'new' => '2.0' ) ), $eure_settings );
ok( $eure_settings['salutation'] === 'Hallo,' && strpos( $eure_body, "Hallo,\n\nEure Website example.org ist wieder auf dem aktuellen Stand." ) === 0 && strpos( $eure_body, 'Sicherheitskopie eurer Website' ) !== false, 'body: eure formality with default salutation' );
$GLOBALS['opt'][ $E ] = array( $entry( 'a', '1.0', '2.0', true, false, 100 ), $entry( 'a', '2.0', '1.0', true, false, 200 ) );
ok( $call( 'get_unreported_updates' ) === array(), 'update + rollback to the same version is not reported' );

echo "# storage\n";
$many = array(); for( $i = 0; $i < 1005; $i++ ) { $many[] = $entry( 'p' . $i, '1', '2', true, true, $i ); }
$call( 'save_entries', $many ); $st = $GLOBALS['opt'][ $E ];
ok( count( $st ) === 1000 && $st[0]['slug'] === 'p5' && $st[999]['slug'] === 'p1004', 'MAX_ENTRIES: oldest entries dropped' );
$GLOBALS['opt'][ $E ] = array( array( 'time' => 123 ), 'broken', null, $entry( 'a', '1.0', '2.0' ) );
$html = $page();
ok( count( $call( 'get_entries' ) ) === 2 && strpos( $html, 'Plug a' ) !== false, 'damaged entries: no warnings, page renders' );
$GLOBALS['opt'][ $E ] = 'not an array'; $html = $page();
ok( strpos( $html, 'No updates logged yet.' ) !== false, 'damaged option: treated as empty' );

echo "# backend forms\n";
$GLOBALS['opt'][ $E ] = array( $entry( 'a', '1.0', '2.0', true, false, 100 ), $entry( 'b', '1.0', '1.0', false, false, 100 ) );
$html = $page();
ok( preg_match( '/name="gw_entries" value="([a-f0-9,]+)"/', $html, $m ) === 1, 'page carries the keys of the entries the e-mail was built from' );
ok( substr_count( $html, '<form' ) === substr_count( $html, '</form>' ) && substr_count( $html, '<form' ) === 3, 'page: forms are closed' );
// an automatic update arrives between loading the page and clicking the button
$GLOBALS['opt'][ $E ][] = $entry( 'c', '3.0', '3.1', true, false, 300 );
$url = $post( array( 'gw_do' => 'mark_reported', 'gw_entries' => $m[1] ) ); $st = $GLOBALS['opt'][ $E ];
ok( $st[0]['reported'] === true && $st[1]['reported'] === false && $st[2]['reported'] === false && strpos( $url, 'gw_msg=reported' ) !== false, 'mark as reported: only the shown entries, not the one that arrived later' );
$post( array( 'gw_do' => 'mark_reported', 'gw_entries' => array( 'x' ) ) ); $post( array( 'gw_do' => 'mark_reported' ) );
ok( $GLOBALS['opt'][ $E ][2]['reported'] === false, 'mark as reported: missing/array field marks nothing' );
$GLOBALS['opt'][ $E ] = array( $entry( '<script>alert(1)</script>', '1', '2' ) ); $html = $page();
ok( strpos( $html, '<script>alert' ) === false && strpos( $html, '&lt;script&gt;alert' ) !== false, 'page: names are escaped' );
$post( array( 'gw_do' => 'save_settings', 'gw_recipient' => ' kundin@example.org ', 'gw_cc' => 'cc1@example.org; cc2@example.org, cc1@example.org', 'gw_bcc' => 'bcc@example.org', 'gw_salutation' => 'Hallo <b>Frau Muster</b>,', 'gw_sender' => 'Max Beispiel' ) );
ok( $GLOBALS['opt'][ $S ] === array( 'recipient' => 'kundin@example.org', 'cc' => 'cc1@example.org, cc2@example.org', 'bcc' => 'bcc@example.org', 'formality' => 'sie', 'salutation' => 'Hallo Frau Muster,', 'sender' => 'Max Beispiel' ), 'save settings' );
$post( array( 'gw_do' => 'save_settings', 'gw_recipient' => 'du@example.org', 'gw_cc' => "evil@example.org\r\nBcc:hack@example.org, not-an-email, valid@example.org?subject=x", 'gw_bcc' => '<script>alert(1)</script>@example.org, clean@example.org', 'gw_formality' => 'du', 'gw_salutation' => '', 'gw_sender' => 'Max' ) );
ok( $GLOBALS['opt'][ $S ] === array( 'recipient' => 'du@example.org', 'cc' => 'evil@example.org', 'bcc' => 'clean@example.org', 'formality' => 'du', 'salutation' => 'Hallo,', 'sender' => 'Max' ), 'save settings: cc/bcc sanitized, invalid/malformed addresses filtered, du formality sets Hallo,' );
$post( array( 'gw_do' => 'save_settings', 'gw_recipient' => 'eure@example.org', 'gw_formality' => 'eure', 'gw_salutation' => '', 'gw_sender' => 'Max' ) );
ok( $GLOBALS['opt'][ $S ]['formality'] === 'eure' && $GLOBALS['opt'][ $S ]['salutation'] === 'Hallo,', 'save settings: eure formality sets Hallo,' );
$post( array( 'gw_do' => 'save_settings', 'gw_recipient' => 'sie@example.org', 'gw_formality' => 'invalid', 'gw_salutation' => '', 'gw_sender' => '' ) );
ok( $GLOBALS['opt'][ $S ]['formality'] === 'sie' && $GLOBALS['opt'][ $S ]['salutation'] === 'Guten Tag,', 'save settings: invalid formality falls back to sie' );
$url = $post( array( 'gw_do' => 'save_settings', 'gw_recipient' => array( 'a@b.de' ), 'gw_cc' => array( 'cc@b.de' ), 'gw_bcc' => array( 'bcc@b.de' ), 'gw_salutation' => array( 'x' ), 'gw_sender' => array() ) );
ok( $GLOBALS['opt'][ $S ]['recipient'] === '' && $GLOBALS['opt'][ $S ]['cc'] === '' && $GLOBALS['opt'][ $S ]['bcc'] === '' && strpos( $url, 'gw_msg=saved' ) !== false, 'save settings: array input does not crash' );
$GLOBALS['opt'][ $E ] = array( $entry( 'a', '1.0', '2.0' ) );
$GLOBALS['opt'][ $S ] = array( 'recipient' => 'to@example.org', 'cc' => array( 'bad' ), 'bcc' => "bad\r\n, ok@example.org" );
$html = $page();
ok( strpos( $html, 'id="gw-mail-cc"' ) !== false && strpos( $html, 'id="gw-mail-bcc"' ) !== false && strpos( $html, 'id="gw-cc"' ) !== false && strpos( $html, 'id="gw-bcc"' ) !== false && strpos( $html, 'value="ok@example.org"' ) !== false && strpos( $html, '<option value="eure"' ) !== false, 'page: cc/bcc fields rendered, eure option present, and corrupted settings normalized' );
$before = $GLOBALS['opt']; $url = $post( array( 'gw_do' => array( 'x' ) ) ); $post( array( 'gw_do' => 'unknown' ) );
ok( $GLOBALS['opt'] === $before && strpos( $url, 'gw_msg' ) === false, 'unknown action changes nothing' );
$post( array( 'gw_do' => 'delete_entries' ) );
ok( !isset( $GLOBALS['opt'][ $E ] ) && isset( $GLOBALS['opt'][ $S ] ), 'delete entries: entries gone, settings kept' );

echo "# legacy log files\n";
$d = WP_CONTENT_DIR . '/gw_wp_update_logs/';
foreach( array( '2026-11-01_gw_wp_update_log.txt', '2026-11-01_gw_wp_update_log_raw.txt', '2026-11-01_gw_wp_update_log_short.txt', '2026-11-01_gw_wp_update_log_raw_other.txt', 'notes.txt', '2026-11-01_gw_wp_update_log.txt.bak', 'x2026-11-01_gw_wp_update_log.txt' ) as $f ) { file_put_contents( $d . $f, 'x' ); }
mkdir( $d . '2026-11-02_gw_wp_update_log.txt' ); symlink( __FILE__, $d . '2026-11-03_gw_wp_update_log.txt' );
file_put_contents( $d . 'index.php', "<?php\n// silence!\n" ); file_put_contents( $d . '.htaccess', "Require all denied\n\nOrder allow,deny\nDeny from all\n" );
if( function_exists( 'posix_geteuid' ) && posix_geteuid() !== 0 ) {
	chmod( $d, 0000 ); $n = $call( 'delete_legacy_log_files' ); $html = $page(); chmod( $d, 0777 );
	ok( $n === 0 && count( scandir( $d ) ) === 13, 'unreadable directory: no warning, nothing deleted' );
} else {
	echo "skip unreadable directory (running as root)\n"; $GLOBALS['skipped'] = 1;
}
$url = $post( array( 'gw_do' => 'delete_legacy_files' ) );
$left = array_values( array_diff( scandir( $d ), array( '.', '..' ) ) ); sort( $left );
ok( strpos( $url, 'gw_n=4' ) !== false, '4 legacy log files deleted' );
ok( $left === array( '.htaccess', '2026-11-01_gw_wp_update_log.txt.bak', '2026-11-02_gw_wp_update_log.txt', '2026-11-03_gw_wp_update_log.txt', 'index.php', 'notes.txt', 'x2026-11-01_gw_wp_update_log.txt' ) && is_file( __FILE__ ), 'foreign files, directory, symlink (and its target) and helper files kept' );
rmdir( $d . '2026-11-02_gw_wp_update_log.txt' ); foreach( array( '2026-11-03_gw_wp_update_log.txt', 'notes.txt', '2026-11-01_gw_wp_update_log.txt.bak', 'x2026-11-01_gw_wp_update_log.txt' ) as $f ) { unlink( $d . $f ); }
file_put_contents( $d . '2026-11-05_gw_wp_update_log.txt', 'x' ); file_put_contents( $d . 'index.php', "<?php\n// changed\n" );
ok( $call( 'delete_legacy_log_files' ) === 1 && is_file( $d . 'index.php' ) && is_file( $d . '.htaccess' ), 'changed helper file: directory left alone' );
file_put_contents( $d . 'index.php', "<?php\n// silence!\n" );
ok( $call( 'delete_legacy_log_files' ) === 0 && !is_dir( $d ), 'only own helper files left: directory removed' );
ok( $call( 'delete_legacy_log_files' ) === 0 && $call( 'get_legacy_log_files' ) === array(), 'missing directory: nothing happens' );

echo "# github updater\n";
$pf = 'gw_wp_update_log/gw_wp_update_log.php';
$tk = gw_wp_update_log::UPDATE_TRANSIENT;
// available update (0.6.0 > 0.5.1)
$GLOBALS['transients'] = array();
$GLOBALS['remote_get_cb'] = function() {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'tag_name'     => 'v0.6.0',
			'html_url'     => 'https://github.com/example/repo/releases/tag/v0.6.0',
			'body'         => "New release\n- Feature A",
			'published_at' => '2026-12-11T12:00:00Z',
			'assets'       => array(
				array( 'name' => 'other.zip', 'browser_download_url' => 'https://example.org/other.zip' ),
				array( 'name' => 'gw_wp_update_log.zip', 'browser_download_url' => 'https://example.org/gw_wp_update_log.zip' ),
			),
		) ),
	);
};
$tr = (object) array( 'checked' => array( $pf => '0.5.1' ), 'response' => array() );
$res = $o->check_for_plugin_update( $tr );
ok( isset( $res->response[ $pf ] ) && $res->response[ $pf ]->new_version === '0.6.0' && $res->response[ $pf ]->package === 'https://example.org/gw_wp_update_log.zip', 'updater: newer GitHub release injected into transient' );
ok( isset( $GLOBALS['transients'][ $tk ]['version'] ) && $GLOBALS['transients'][ $tk ]['version'] === '0.6.0', 'updater: release cached in site transient' );
// already up to date (uses cached 0.6.0)
$tr2 = (object) array( 'checked' => array( $pf => '0.6.0' ), 'response' => array() );
$res2 = $o->check_for_plugin_update( $tr2 );
ok( empty( $res2->response ), 'updater: same version does not trigger update' );
// plugins_api modal info
$info = $o->plugin_update_info( false, 'plugin_information', (object) array( 'slug' => 'gw_wp_update_log' ) );
ok( is_object( $info ) && $info->version === '0.6.0' && $info->download_link === 'https://example.org/gw_wp_update_log.zip' && strpos( $info->sections['changelog'], 'Feature A' ) !== false, 'updater: plugin_information modal populated' );
ok( $o->plugin_update_info( false, 'plugin_information', (object) array( 'slug' => 'other-plugin' ) ) === false, 'updater: unrelated plugin slug untouched' );
// clearing cache on self-update
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'plugin', 'plugin' => $pf ) );
ok( !isset( $GLOBALS['transients'][ $tk ] ), 'updater: transient cleared after self-update' );
// release without gw_wp_update_log.zip asset
$GLOBALS['transients'] = array();
$GLOBALS['remote_get_cb'] = function() {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'tag_name' => 'v0.7.0', 'assets' => array( array( 'name' => 'wrong.zip', 'browser_download_url' => 'https://example.org/wrong.zip' ) ) ) ),
	);
};
$res3 = $o->check_for_plugin_update( (object) array( 'checked' => array( $pf => '0.5.1' ), 'response' => array() ) );
ok( empty( $res3->response ) && !empty( $GLOBALS['transients'][ $tk ]['error'] ), 'updater: missing zip asset offers no update and caches error' );
// release with non-HTTPS asset URL rejected
$GLOBALS['transients'] = array();
$GLOBALS['remote_get_cb'] = function() {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'tag_name' => 'v0.8.0',
			'html_url' => 'http://example.org/release',
			'assets'   => array( array( 'name' => 'gw_wp_update_log.zip', 'browser_download_url' => 'http://example.org/gw_wp_update_log.zip' ) ),
		) ),
	);
};
$res_http = $o->check_for_plugin_update( (object) array( 'checked' => array( $pf => '0.5.1' ), 'response' => array() ) );
ok( empty( $res_http->response ) && !empty( $GLOBALS['transients'][ $tk ]['error'] ), 'updater: non-https asset url rejected' );
// API error (WP_Error) and malformed transient
$GLOBALS['transients'] = array();
$GLOBALS['remote_get_cb'] = function() { return new WP_Error(); };
$res4 = $o->check_for_plugin_update( (object) array( 'checked' => array( $pf => '0.5.1' ), 'response' => array() ) );
ok( empty( $res4->response ) && !empty( $GLOBALS['transients'][ $tk ]['error'] ), 'updater: WP_Error handled gracefully and cached' );
ok( $o->check_for_plugin_update( 'invalid' ) === 'invalid' && is_object( $o->check_for_plugin_update( (object) array() ) ), 'updater: malformed transient returned unchanged' );

echo "# multisite\n";
$GLOBALS['multisite'] = true; $GLOBALS['network_active'] = true;
$GLOBALS['site_opt'] = array(); $GLOBALS['opt'] = array(); $GLOBALS['menus'] = array();
$o->add_admin_menu(); $o->add_network_admin_menu();
ok( count( $GLOBALS['menus'] ) === 1 && $GLOBALS['menus'][0] === array( 'settings.php', gw_wp_update_log::PAGE_SLUG, 'manage_network_options' ), 'multisite: menu registered under network settings only' );
$url_ms = $post( array( 'gw_do' => 'save_settings', 'gw_recipient' => 'net@example.org', 'gw_formality' => 'du', 'gw_salutation' => '', 'gw_sender' => 'NetAdmin' ) );
ok( isset( $GLOBALS['site_opt'][ $S ] ) && empty( $GLOBALS['opt'][ $S ] ) && strpos( $url_ms, '/wp-admin/network/settings.php' ) !== false, 'multisite: settings saved to site_option and redirected to network admin' );
$h['upgrader_pre_download']( false, 'pkg', null, array( 'plugin' => 'a/a.php' ) ); plug( 'a', '1.3' );
$h['upgrader_process_complete']( null, array( 'action' => 'update', 'type' => 'plugin', 'plugin' => 'a/a.php' ) );
ok( !empty( $GLOBALS['site_opt'][ $E ] ) && empty( $GLOBALS['opt'][ $E ] ), 'multisite: update entries stored in site_option' );
ok( $call( 'get_mail_subject' ) === 'Update Check für Homepage network.example.org Dezember 2026', 'multisite: mail subject uses network_home_url' );
$GLOBALS['multisite'] = false; $GLOBALS['network_active'] = false;

echo "\npassed: {$GLOBALS['passed']}, failed: {$GLOBALS['failed']}, skipped: " . ( empty( $GLOBALS['skipped'] ) ? 0 : 1 ) . "\n";
exit( $GLOBALS['failed'] ? 1 : 0 );
