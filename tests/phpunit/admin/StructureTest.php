<?php
/**
 * Zielstruktur der Admin-Seite (Phase C, Task 20): class-admin-page-modern.php enthaelt nur noch Menue und Assets;
 * Seiten und AJAX liegen in admin/controllers/ und admin/views/. Golden-frei.
 */
class StructureTest extends AHGMH_TestCase {

	private function admin_page_file(): string {
		return WP_PLUGIN_DIR . '/abschussplan-hgmh/admin/class-admin-page-modern.php';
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
}
