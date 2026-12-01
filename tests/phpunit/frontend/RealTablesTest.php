<?php
/**
 * R9: Plugin-DDL im Test darf die echten (mit Beispieldaten gefuellten) Tabellen nicht verdecken.
 * Siehe AHGMH_Real_Tables.
 */
class RealTablesTest extends AHGMH_TestCase {

	public function test_create_table_keeps_seeded_tables_visible() {
		global $wpdb;
		$before = AHGMH_Test_Fixtures::dump_state();

		// Lazy-Pfad im Frontend: dbDelta mit "CREATE TABLE IF NOT EXISTS" fuer alle v2-Tabellen.
		abschussplan_hgmh()->database->create_table();

		$this->assertSame( '26', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}hgmh_submissions_v2" ) );
		$this->assertSame( '4', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}hgmh_jagdbezirk_meldegruppen" ) );
		$this->assertSame( $before, AHGMH_Test_Fixtures::dump_state() );
		$this->assertStringStartsWith( 'CREATE TABLE ', self::show_create( 'hgmh_submissions_v2' ) );
	}

	/**
	 * Gegenprobe: ohne den Filter entsteht die Falle wirklich (leere TEMPORARY-Schattentabelle).
	 */
	public function test_trap_exists_without_filter() {
		global $wpdb;
		remove_filter( 'query', array( $this, 'filter_keep_real_plugin_tables' ), 5 );

		abschussplan_hgmh()->database->create_table();

		$this->assertStringStartsWith( 'CREATE TEMPORARY TABLE ', self::show_create( 'hgmh_submissions_v2' ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}hgmh_submissions_v2" ) );

		// Aufraeumen, damit folgende Tests dieser Klasse wieder die echten Tabellen sehen.
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'hgmh_' ) . '%' ) ) as $table ) {
			$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS `{$table}`" ); // phpcs:ignore
		}
		$this->assertSame( '26', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}hgmh_submissions_v2" ) );
	}

	private static function show_create( string $table ): string {
		global $wpdb;
		return $wpdb->get_row( "SHOW CREATE TABLE `{$wpdb->prefix}{$table}`", ARRAY_N )[1]; // phpcs:ignore
	}
}
