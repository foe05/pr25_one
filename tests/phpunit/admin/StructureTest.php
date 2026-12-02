<?php
/**
 * Zielstruktur der Admin-Seite (Phase C, Task 20): class-admin-page-modern.php enthaelt nur noch Menue und Assets;
 * Seiten und AJAX liegen in admin/controllers/ und admin/views/. Zielstruktur des Datenbank-Handlers (Phase D,
 * Task 24): nur Schema-Methoden und Weiterleitungen. Golden-frei.
 */
class StructureTest extends AHGMH_TestCase {

	private function admin_page_file(): string {
		return WP_PLUGIN_DIR . '/abschussplan-hgmh/admin/class-admin-page-modern.php';
	}

	/** Kein Schema-Wechsel durch das Aufraeumen (Release 26.12.0). */
	public function test_db_version_unchanged() {
		$this->assertSame( '12', AHGMH_DB_VERSION );
	}

	public function test_admin_page_is_slim() {
		$src = file_get_contents( $this->admin_page_file() );
		$this->assertLessThan( 500, count( explode( "\n", $src ) ), 'Admin-Seite zu lang' );
		$this->assertStringNotContainsString( 'wp_ajax_', $src );
		// Keine Reste der ausgelagerten Bereiche (Abschnittsmarker, Platzhalter-Kommentare, Leerzeilen-Bloecke).
		$this->assertStringNotContainsString( 'AJAX HANDLERS', $src );
		$this->assertStringNotContainsString( 'REMOVED', $src );
		$this->assertStringNotContainsString( 'Render export settings tab', $src );
		$this->assertDoesNotMatchRegularExpression( '/\n[ \t]*\n[ \t]*\n[ \t]*\n/', $src, 'Mehr als zwei Leerzeilen in Folge' );
	}

	public function test_admin_page_has_only_menu_and_assets() {
		require_once WP_PLUGIN_DIR . '/abschussplan-hgmh/admin/class-admin-page-modern.php';
		$rc      = new ReflectionClass( 'AHGMH_Admin_Page_Modern' );
		$methods = array();
		foreach ( $rc->getMethods() as $m ) {
			$methods[] = $m->getName();
		}
		sort( $methods );
		$this->assertSame( array( '__construct', 'add_admin_menu', 'enqueue_admin_scripts' ), $methods );
	}

	/**
	 * Zielstruktur des Datenbank-Handlers (Phase D, Task 24): nur noch Schema-Methoden und kurze
	 * @deprecated-Weiterleitungen (erreichbar ueber abschussplan_hgmh()->database).
	 */
	public function test_database_handler_is_facade() {
		$schema = array(
			'__construct',
			'create_table',
			'create_v2_schema_tables',
			'create_meldegruppen_config_table',
			'create_meldegruppen_limits_table',
			'get_table_name',
			'cleanup_database',
		);
		$rc     = new ReflectionClass( 'AHGMH_Database_Handler' );
		$errors = array();
		foreach ( $rc->getMethods() as $m ) {
			if ( in_array( $m->getName(), $schema, true ) ) {
				continue;
			}
			if ( ! $m->isPublic() ) {
				$errors[] = $m->getName() . ': nicht oeffentlich, keine Schema-Methode';
				continue;
			}
			// Rumpf = Zeilen zwischen Signatur-Zeile und schliessender Klammer.
			$body_lines = $m->getEndLine() - $m->getStartLine() - 1;
			if ( $body_lines > 3 ) {
				$errors[] = $m->getName() . ': Rumpf ' . $body_lines . ' Zeilen';
			}
			if ( false === strpos( (string) $m->getDocComment(), '@deprecated' ) ) {
				$errors[] = $m->getName() . ': ohne @deprecated';
			}
		}
		$this->assertSame( array(), $errors, 'AHGMH_Database_Handler ist keine reine Fassade' );
	}
}
