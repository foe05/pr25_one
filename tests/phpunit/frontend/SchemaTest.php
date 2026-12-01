<?php
/**
 * Referenz des Datenbankschemas und der Optionen nach der Aktivierung.
 *
 * `schema` und `options-after-activation` pruefen den Schnappschuss, den der Bootstrap direkt nach
 * der Aktivierung anlegt (unabhaengig von Testreihenfolge und Beispieldaten). `schema-after-seed`
 * prueft das Live-Schema nach dem Laden der Beispieldaten (faengt lazy angelegte Tabellen),
 * `state-after-seed` den kompletten Datenstand der Beispieldaten.
 */
class SchemaTest extends AHGMH_TestCase {

	public function test_schema_matches_golden() {
		$this->assertGolden( 'schema', self::activation_snapshot( 'schema' ) );
	}

	public function test_options_after_activation_match_golden() {
		$this->assertGolden( 'options-after-activation', self::activation_snapshot( 'options' ) );
	}

	public function test_schema_after_seed_matches_golden() {
		$this->assertGolden( 'schema-after-seed', AHGMH_Test_Fixtures::dump_schema() );
	}

	public function test_state_after_seed_matches_golden() {
		$this->assertGolden( 'state-after-seed', AHGMH_Test_Fixtures::dump_state() );
	}

	private static function activation_snapshot( string $key ): string {
		$snapshot = $GLOBALS['ahgmh_activation_snapshot'] ?? null;
		if ( ! is_array( $snapshot ) || ! isset( $snapshot[ $key ] ) ) {
			self::fail( 'Schnappschuss nach der Aktivierung fehlt (tests/phpunit/bootstrap.php).' );
		}
		return $snapshot[ $key ];
	}
}
