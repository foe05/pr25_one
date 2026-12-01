<?php
/**
 * Haelt die echten Plugin-Tabellen waehrend eines Tests sichtbar (R9).
 *
 * Die Falle: Die WP-Testbibliothek haengt in jedem Test einen `query`-Filter ein
 * (WP_UnitTestCase_Base::_create_temporary_tables, Prioritaet 10), der jedes `CREATE TABLE` in
 * `CREATE TEMPORARY TABLE` umschreibt (damit DDL die Test-Transaktion nicht implizit committet).
 * Plugin-Code ruft im Betrieb dbDelta mit `CREATE TABLE IF NOT EXISTS {prefix}hgmh_*` auf
 * (create_table/maybe_upgrade_db, AHGMH_Jagdbezirk_Repository::ensure_junction_table, Migrationen).
 * dbDelta erkennt "IF" als Tabellennamen und fuehrt die Anweisung roh aus. Im Test entsteht dadurch
 * eine LEERE temporaere Tabelle gleichen Namens, die die echte, mit Beispieldaten gefuellte Tabelle
 * bis zum Ende der DB-Verbindung (= Ende der Testklasse) verdeckt: Handler sehen keine Daten mehr,
 * dump_state() zeigt nur neue Zeilen, Folgetests derselben Klasse ebenso.
 *
 * Abhilfe: Dieser Filter laeuft VOR dem der Testbibliothek (Prioritaet 5) und macht aus
 * `CREATE TABLE [IF NOT EXISTS] {prefix}hgmh_*` ein harmloses `SELECT 1`, wenn die Tabelle bereits
 * existiert – genau wie im Betrieb, wo die Anweisung dann nichts bewirkt. Fehlt die Tabelle, bleibt
 * das Verhalten der Testbibliothek (temporaere Tabelle) unveraendert.
 *
 * Nutzung: im set_up() der Basisklasse nach parent::set_up() `$this->keep_real_plugin_tables();`
 * aufrufen. Der Filter wird von WP_UnitTestCase_Base::tear_down() (Hook-Wiederherstellung) entfernt.
 */
trait AHGMH_Real_Tables {

	protected function keep_real_plugin_tables(): void {
		add_filter( 'query', array( $this, 'filter_keep_real_plugin_tables' ), 5 );
	}

	/**
	 * @param string $query SQL.
	 * @return string SQL (unveraendert oder "SELECT 1").
	 */
	public function filter_keep_real_plugin_tables( $query ) {
		global $wpdb;

		$pattern = '/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(' . preg_quote( $wpdb->prefix . 'hgmh_', '/' ) . '[A-Za-z0-9_]+)`?/i';
		if ( ! is_string( $query ) || ! preg_match( $pattern, $query, $m ) ) {
			return $query;
		}

		// SHOW TABLES listet nur echte (keine temporaeren) Tabellen.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $m[1] ) ) );
		return $exists === $m[1] ? 'SELECT 1' : $query;
	}
}
