<?php
/**
 * Eingefrorene Uhr (R8): bin/test.sh startet phpunit mit libfaketime (FAKETIME="2026-12-01 10:00:00",
 * TZ=UTC); der Bootstrap setzt fuer jede DB-Verbindung "SET timestamp" auf dieselbe Zeit.
 * Damit bleiben Goldens mit Monats-/Jagdjahr-Grenzen und Zeitdifferenzen dauerhaft gueltig.
 */
class ClockTest extends WP_UnitTestCase {

	public function test_clock_is_frozen() {
		global $wpdb;
		$this->assertSame( '2026-12-01 10:00:00', gmdate( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-12-01 10:00:00', current_time( 'mysql' ) );
		$this->assertSame( '2026-12-01 10:00:00', $wpdb->get_var( 'SELECT NOW()' ) );
	}

	public function test_mysql_clock_survives_reconnect() {
		global $wpdb;
		// WP_UnitTestCase::set_up_before_class() verbindet je Testklasse neu.
		$wpdb->db_connect();
		$this->assertSame( '2026-12-01 10:00:00', $wpdb->get_var( 'SELECT CURRENT_TIMESTAMP' ) );
	}
}
