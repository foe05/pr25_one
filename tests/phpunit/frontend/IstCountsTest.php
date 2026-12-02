<?php
/**
 * Welche Meldungs-Status zaehlen als IST (Regel AHGMH_Database_Handler::COUNTED_STATUSES, IST-Fix ebf1e29):
 * - approved sowie verifizierte, noch nicht moderierte Meldungen zaehlen
 * - unbestaetigte oeffentliche Meldungen (pending_email) und abgelehnte nicht
 *
 * Portiert aus dem frueheren Skript tests/test-ist-counts.php (wp eval-file). Statt neue Meldungen einzufuegen
 * (INSERTs verschieben den AUTO_INCREMENT-Zaehler auch nach dem Rollback und damit die Meldungs-IDs anderer
 * Goldens), wird der Status einer vorhandenen Fixture-Meldung (Rotwild "Alttier (AK 2)" in Jagdbezirk Bärental,
 * Meldegruppe Süd) in der Test-Transaktion durchgeschaltet; die Erwartung wird unabhaengig per SQL aus den
 * uebrigen Zeilen gerechnet. (Eichenhain waere ungeeignet: der Bezirk ist zwei Meldegruppen zugeordnet,
 * get_category_counts() zaehlt dort doppelt; siehe Golden data-reads-category-counts.)
 *
 * Abgedeckt: get_category_counts() (Formularsperre, Summary, REST, Dashboard) sowie
 * count_submissions_by_species_category() und count_submissions_by_species_category_meldegruppe() (Limits-Ansicht).
 */
class IstCountsTest extends AHGMH_TestCase {

	private const WILDART     = 'Rotwild';
	private const MELDEGRUPPE = 'Süd';
	private const JAGDBEZIRK  = 'Bärental';
	private const CATEGORY    = 'Alttier (AK 2)';

	/** @var AHGMH_Database_Handler */
	private $database;
	/** @var int Fixture-Meldung, deren Status durchgeschaltet wird */
	private $row_id;

	public function set_up() {
		parent::set_up();
		global $wpdb;
		$this->database = new AHGMH_Database_Handler();
		$t              = $this->database->get_table_name();
		// Rotwild / Bärental (Id 2, nur Meldegruppe Süd zugeordnet) / Alttier (AK 2).
		$this->row_id = (int) $wpdb->get_var( "SELECT id FROM $t WHERE wildart_id = 1 AND eigenjagdbezirk_id = 2 AND category = '" . self::CATEGORY . "' ORDER BY id LIMIT 1" );
		$this->assertGreaterThan( 0, $this->row_id, 'Fixture-Meldung nicht gefunden' );
	}

	/** Erwartete IST-Zahl: Zeilen mit zaehlendem Status (SQL, unabhaengig vom Plugin). */
	private function expected( string $extra = '' ): int {
		global $wpdb;
		$t      = $this->database->get_table_name();
		$status = "'" . implode( "','", AHGMH_Database_Handler::COUNTED_STATUSES ) . "'";
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE wildart_id = 1 AND category = '" . self::CATEGORY . "' AND status IN ($status) $extra" );
	}

	private function assert_all_counts( int $species, int $bezirk, string $message = '' ): void {
		$this->assertSame( $species, $this->database->get_category_counts( self::WILDART )[ self::CATEGORY ] ?? 0, 'get_category_counts species ' . $message );
		$this->assertSame( $bezirk, $this->database->get_category_counts( self::WILDART, '', self::JAGDBEZIRK )[ self::CATEGORY ] ?? 0, 'get_category_counts jagdbezirk ' . $message );
		$this->assertSame( $bezirk, $this->database->get_category_counts( self::WILDART, self::MELDEGRUPPE )[ self::CATEGORY ] ?? 0, 'get_category_counts meldegruppe ' . $message );
		$this->assertSame( $species, $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY ), 'count_by_species_category ' . $message );
		$this->assertSame( $bezirk, $this->database->count_submissions_by_species_category_meldegruppe( self::WILDART, self::CATEGORY, self::MELDEGRUPPE ), 'count_by_species_category_meldegruppe ' . $message );
	}

	public function test_counted_statuses_constant() {
		$this->assertSame( array( 'approved', 'pending', 'pending_approval', 'email_verified', 'verified' ), AHGMH_Database_Handler::COUNTED_STATUSES );
	}

	public function test_fixture_counts_match_rule() {
		$this->assert_all_counts( $this->expected(), $this->expected( 'AND eigenjagdbezirk_id = 2' ), 'Ausgangslage' );
	}

	/**
	 * Jeder Status der Reihe: nur approved/pending/pending_approval/email_verified/verified zaehlen.
	 */
	public function test_each_status() {
		global $wpdb;
		$t = $this->database->get_table_name();
		foreach ( array( 'approved' => true, 'pending' => true, 'pending_approval' => true, 'email_verified' => true, 'verified' => true, 'pending_email' => false, 'rejected' => false ) as $status => $counts ) {
			$wpdb->update( $t, array( 'status' => $status ), array( 'id' => $this->row_id ) );
			$others_species = $this->expected( 'AND id <> ' . $this->row_id );
			$others_bezirk  = $this->expected( 'AND eigenjagdbezirk_id = 2 AND id <> ' . $this->row_id );
			$this->assert_all_counts( $others_species + ( $counts ? 1 : 0 ), $others_bezirk + ( $counts ? 1 : 0 ), $status );
		}
	}

	public function test_status_changes_move_the_ist_value() {
		global $wpdb;
		$t = $this->database->get_table_name();
		$wpdb->update( $t, array( 'status' => 'pending' ), array( 'id' => $this->row_id ) );
		$base = $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY );

		// Freigabe einer ausstehenden Meldung aendert IST nicht.
		$wpdb->update( $t, array( 'status' => 'approved' ), array( 'id' => $this->row_id ) );
		$this->assertSame( $base, $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY ) );

		// Ablehnen senkt IST um eins.
		$wpdb->update( $t, array( 'status' => 'rejected' ), array( 'id' => $this->row_id ) );
		$this->assertSame( $base - 1, $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY ) );

		// Bestaetigen einer pending_email-Meldung hebt IST um eins.
		$wpdb->update( $t, array( 'status' => 'pending_email' ), array( 'id' => $this->row_id ) );
		$this->assertSame( $base - 1, $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY ) );
		$wpdb->update( $t, array( 'status' => 'pending' ), array( 'id' => $this->row_id ) );
		$this->assertSame( $base, $this->database->count_submissions_by_species_category( self::WILDART, self::CATEGORY ) );
	}
}
