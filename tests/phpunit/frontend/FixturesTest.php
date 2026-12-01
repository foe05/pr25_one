<?php
/**
 * Beispieldaten: Benutzer-Schluessel und Wiederholbarkeit von seed().
 */
class FixturesTest extends AHGMH_TestCase {

	public function test_user_ids() {
		$this->assertSame( 0, AHGMH_Test_Fixtures::user_id( 'anonym' ) );
		$this->assertSame( 1001, AHGMH_Test_Fixtures::user_id( 'admin' ) );
		$this->assertSame( 1006, AHGMH_Test_Fixtures::user_id( 'obmann_sonder' ) );
		$this->assertSame( 1014, AHGMH_Test_Fixtures::user_id( 'obmann_legacy4' ) );

		$this->assertTrue( user_can( AHGMH_Test_Fixtures::user_id( 'admin' ), 'manage_options' ) );
		$this->assertTrue( user_can( AHGMH_Test_Fixtures::user_id( 'moderator' ), 'moderate_submissions' ) );
		$this->assertFalse( user_can( AHGMH_Test_Fixtures::user_id( 'moderator' ), 'manage_options' ) );
		$this->assertFalse( user_can( AHGMH_Test_Fixtures::user_id( 'besucher' ), 'moderate_submissions' ) );
	}

	public function test_unknown_user_key_throws() {
		$this->expectException( InvalidArgumentException::class );
		AHGMH_Test_Fixtures::user_id( 'gibt_es_nicht' );
	}

	public function test_seed_restores_identical_state() {
		global $wpdb;
		$before = AHGMH_Test_Fixtures::dump_state();

		// Zustand verändern, dann neu laden: Ergebnis muss byte-gleich sein.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}hgmh_submissions_v2 WHERE id = 1" );
		update_option( 'ahgmh_species', array( 'Rotwild' ) );
		update_user_meta( 1, 'ahgmh_assigned_meldegruppe_rotwild', 'Süd' );
		self::factory()->user->create( array( 'role' => 'subscriber' ) );

		AHGMH_Test_Fixtures::seed();
		$this->assertSame( $before, AHGMH_Test_Fixtures::dump_state() );
	}
}
