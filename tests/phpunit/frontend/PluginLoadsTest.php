<?php
/**
 * Rauchtest: Plugin laedt und legt seine Tabellen an.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_main_class_and_tables_exist() {
		global $wpdb;
		$this->assertTrue( function_exists( 'abschussplan_hgmh' ) );

		$table = 'wptests_hgmh_submissions_v2';
		$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );

		// plugins_loaded lief vor dem Zuruecksetzen im Bootstrap; Upgrade-Pfad daher explizit ausloesen.
		abschussplan_hgmh()->maybe_upgrade_db();
		$this->assertSame( '12', get_option( 'ahgmh_db_version' ) );
	}
}
