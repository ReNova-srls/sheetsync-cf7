<?php
/**
 * Activation tests: loads the main plugin file as WordPress does and runs the
 * activation, deactivation and bootstrap hooks with every PHP notice, warning
 * and deprecation turned into an error (like WP_DEBUG), checking that nothing
 * is printed.
 *
 * Usage: php tests/activation.php [plugin-dir]
 *
 * @package SheetSync_CF7
 */

// phpcs:disable -- test harness with minimal WordPress stubs.

error_reporting( E_ALL );
set_error_handler(
	static function ( $no, $str, $file, $line ) {
		throw new ErrorException( $str, 0, $no, $file, $line );
	}
);

$plugin = rtrim( $argv[1] ?? dirname( __DIR__ ), '/\\' );

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['wp_version'] = '6.9';
$GLOBALS['opts']       = array();
$GLOBALS['transients'] = array();
$GLOBALS['cron']       = array();
$GLOBALS['hooks']      = array();
$GLOBALS['log']        = array();

function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.com/wp-content/plugins/sheetsync-cf7/'; }
function plugin_basename( $f ) { return 'sheetsync-cf7/sheetsync-cf7.php'; }
function register_activation_hook( $f, $cb ) { $GLOBALS['hooks']['activate'] = $cb; }
function register_deactivation_hook( $f, $cb ) { $GLOBALS['hooks']['deactivate'] = $cb; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; return true; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; return true; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_next_scheduled( $h ) { return $GLOBALS['cron'][ $h ] ?? false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['cron'][ $h ] = $t; return true; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['cron'][ $h ] ); return 0; }
function deactivate_plugins( $p ) { $GLOBALS['log'][] = 'deactivated'; }
function wp_die( $m = '', $t = '', $a = array() ) { throw new RuntimeException( 'wp_die: ' . $m ); }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function wp_kses_post( $s ) { return $s; }
function is_admin() { return true; }
function current_user_can( $c ) { return true; }

// dbDelta() on a fake database: "creates" the table unless CREATE is denied.
function dbDelta( $sql ) {
	$db = $GLOBALS['wpdb'];
	if ( ! str_contains( $sql, 'CREATE TABLE wp_ss_cf7_entries' ) || ! str_contains( $sql, 'DEFAULT CHARSET=utf8mb4' ) ) {
		throw new RuntimeException( 'unexpected dbDelta SQL' );
	}
	if ( $db->deny_create ) {
		$db->last_error = 'CREATE command denied to user';
		return array();
	}
	$db->tables[] = 'wp_ss_cf7_entries';
	return array();
}

class Fake_WPDB {
	public $prefix      = 'wp_';
	public $last_error  = '';
	public $deny_create = false;
	public $tables      = array();
	private $suppress   = false;
	public function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci'; }
	public function suppress_errors( $s = true ) { $old = $this->suppress; $this->suppress = $s; return $old; }
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $q, ...$a ) { return array( $q, $a ); }
	public function get_var( $p ) {
		[ $q, $a ] = $p;
		$exists = in_array( 'wp_ss_cf7_entries', $this->tables, true );
		if ( str_starts_with( $q, 'SHOW TABLES' ) ) {
			return $exists ? 'wp_ss_cf7_entries' : null;
		}
		if ( str_starts_with( $q, 'SHOW COLUMNS' ) ) {
			return $exists ? 'last_attempt_at' : null;
		}
		throw new RuntimeException( 'unexpected query: ' . $q );
	}
}
$GLOBALS['wpdb'] = new Fake_WPDB();

/* ---------------------------------------------------------------- mini runner */
$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	if ( $ok ) {
		$pass++;
		echo "  ok   $name\n";
	} else {
		$fail++;
		echo "  FAIL $name\n";
	}
}
// Runs a hook callback, returning [printed output, exception message or ''].
function run( $cb ) {
	ob_start();
	$error = '';
	try {
		$cb();
	} catch ( Throwable $e ) {
		$error = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
	}
	return array( ob_get_clean(), $error );
}

echo "[load]\n";
[ $out, $err ] = run( static function () use ( $plugin ) { require $plugin . '/sheetsync-cf7.php'; } );
check( 'main file loads silently, no notices: ' . $err, '' === $out && '' === $err );
check( 'activation hook registered', 'ss_cf7_activate' === ( $GLOBALS['hooks']['activate'] ?? '' ) );

echo "\n[activation]\n";
[ $out, $err ] = run( $GLOBALS['hooks']['activate'] );
check( 'activates silently, no notices: ' . $err, '' === $out && '' === $err );
check( 'table created with prefix + charset, version saved', array( 'wp_ss_cf7_entries' ) === $GLOBALS['wpdb']->tables && '2' === get_option( 'ss_cf7_db_version' ) );
check( 'cron events scheduled', isset( $GLOBALS['cron']['ss_cf7_daily_cleanup'], $GLOBALS['cron']['ss_cf7_retry_failed'] ) );
check( 'no install error', false === get_option( 'ss_cf7_install_error' ) );

echo "\n[deactivation]\n";
[ $out, $err ] = run( $GLOBALS['hooks']['deactivate'] );
check( 'deactivates silently, cron cleared: ' . $err, '' === $out && '' === $err && array() === $GLOBALS['cron'] );

echo "\n[activation, CREATE denied]\n";
$GLOBALS['opts']            = array();
$GLOBALS['wpdb']->tables      = array();
$GLOBALS['wpdb']->deny_create = true;
[ $out, $err ] = run( $GLOBALS['hooks']['activate'] );
check( 'still silent, plugin stays active: ' . $err, '' === $out && '' === $err && ! in_array( 'deactivated', $GLOBALS['log'], true ) );
check( 'version not saved, error kept, retry delayed', false === get_option( 'ss_cf7_db_version' ) && 'CREATE command denied to user' === get_option( 'ss_cf7_install_error' ) && false !== get_transient( 'ss_cf7_install_retry' ) );
check( 'no cron events without the table', array() === $GLOBALS['cron'] );

echo "\n[bootstrap without Contact Form 7]\n";
[ $out, $err ] = run( 'ss_cf7_bootstrap' );
check( 'silent, only an admin notice is registered: ' . $err, '' === $out && '' === $err && in_array( 'ss_cf7_missing_cf7_notice', $GLOBALS['hooks']['admin_notices'] ?? array(), true ) );

echo "\n[activation on an unsupported WordPress]\n";
$GLOBALS['wp_version'] = '6.1';
[ $out, $err ] = run( $GLOBALS['hooks']['activate'] );
check( 'refused with an explanation, plugin deactivated', str_contains( $err, 'requires WordPress 6.2' ) && in_array( 'deactivated', $GLOBALS['log'], true ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
