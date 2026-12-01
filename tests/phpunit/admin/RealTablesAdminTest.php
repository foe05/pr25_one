<?php
/**
 * R9 im Admin-Kontext: AHGMH_Jagdbezirk_Repository::ensure_junction_table() (dbDelta, aufgerufen von
 * ahgmh_save_meldegruppe_jagdbezirke / ahgmh_assign_jagdbezirk_meldegruppe) laesst die echte,
 * gefuellte Zuordnungstabelle sichtbar.
 */
class RealTablesAdminTest extends AHGMH_TestCase {

	public function test_ensure_junction_table_keeps_seeded_rows() {
		global $wpdb;
		$table = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
		$repo  = new AHGMH_Jagdbezirk_Repository();

		$repo->ensure_junction_table();
		$this->assertSame( '4', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );

		// Speichern ueber das Repository landet in der echten Tabelle neben den Beispieldaten.
		$this->assertTrue( $repo->save_jagdbezirke_for_meldegruppe( 5, array( 2 ) ) );
		$this->assertSame( '5', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
		$this->assertStringStartsWith( 'CREATE TABLE ', $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N )[1] ); // phpcs:ignore
	}
}
