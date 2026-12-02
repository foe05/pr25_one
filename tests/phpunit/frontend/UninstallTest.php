<?php
/**
 * uninstall.php laeuft ohne das Plugin: WordPress bindet beim Loeschen nur diese Datei ein (WP_UNINSTALL_PLUGIN).
 * Deshalb eine Sandbox in einem eigenen PHP-Prozess mit minimalen WordPress-Attrappen und ohne Test-Datenbank
 * (die echte Deinstallation wuerde die Tabellen der Testumgebung loeschen). Golden-frei.
 *
 * Geprueft: die Datei laeuft ohne PHP-Meldung durch, loescht die zehn Plugin-Tabellen, und
 * AHGMH_Database_Handler::COUNTED_STATUSES ist danach aufloesbar (verweist auf
 * HGMH_Submission_Repository::COUNTED_STATUSES, das Repository muss also mitgeladen sein).
 */
class UninstallTest extends WP_UnitTestCase {

	const SANDBOX = <<<'PHP'
<?php
error_reporting( E_ALL );
set_error_handler(
	function ( $no, $msg, $file, $line ) {
		echo "PHP-Meldung: $msg in $file:$line\n";
		return true;
	}
);
ini_set( 'error_log', '/dev/null' );
define( 'ABSPATH', sys_get_temp_dir() . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'abschussplan-hgmh/abschussplan-hgmh.php' );
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}
function delete_option( $name ) {
	return false;
}
function wp_cache_flush() {
	return true;
}
class Ahgmh_Sandbox_Wpdb {
	public $prefix   = 'wp_';
	public $options  = 'wp_options';
	public $usermeta = 'wp_usermeta';
	public $queries  = array();
	public function query( $q ) {
		$this->queries[] = $q;
		return true;
	}
	public function prepare( $q, ...$args ) {
		return $q;
	}
	public function get_results( $q ) {
		return array();
	}
	public function delete( $table, $where, $format = null ) {
		return 0;
	}
}
$GLOBALS['wpdb'] = new Ahgmh_Sandbox_Wpdb();
require $argv[1];
echo 'DROP TABLE: ', count( preg_grep( '/^DROP TABLE IF EXISTS wp_hgmh_/', $GLOBALS['wpdb']->queries ) ), "\n";
echo 'COUNTED_STATUSES: ', implode( ',', AHGMH_Database_Handler::COUNTED_STATUSES ), "\n";
PHP;

	public function test_uninstall_runs_without_plugin() {
		$uninstall = WP_PLUGIN_DIR . '/abschussplan-hgmh/uninstall.php';
		$this->assertFileExists( $uninstall );
		$sandbox = (string) tempnam( sys_get_temp_dir(), 'ahgmh-uninstall' );
		file_put_contents( $sandbox, self::SANDBOX );
		try {
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $sandbox ) . ' ' . escapeshellarg( $uninstall ) . ' 2>&1', $out, $rc );
		} finally {
			unlink( $sandbox );
		}
		$this->assertSame( 0, $rc, "Exit-Code der Sandbox:\n" . implode( "\n", $out ) );
		$this->assertSame(
			array( 'DROP TABLE: 10', 'COUNTED_STATUSES: ' . implode( ',', HGMH_Submission_Repository::COUNTED_STATUSES ) ),
			$out
		);
	}
}
