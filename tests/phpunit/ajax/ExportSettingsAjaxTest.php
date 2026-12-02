<?php
/**
 * Referenz der AJAX-Aktionen fuer Export, Einstellungen und Migrationen (Golden Master, Task 7).
 *
 * Nonce und Recht je Handler:
 * - export_abschuss_csv (AHGMH_Form_Handler::export_csv, auch nopriv): weder Nonce noch Rechtepruefung; Filter
 *   kommen per $_GET (species, from, to, filename). Antwort ist der CSV-Text (BOM + Kopfzeile + Zeilen), das Ende
 *   ein wp_die() ohne Argument. Die Header (Content-Type/-Disposition) sind in PHPUnit nicht beobachtbar
 *   (Ausgabe hat schon begonnen) und stehen deshalb nicht im Golden.
 * - ahgmh_save_log_api_key, ahgmh_quick_export: check_ajax_referer(..., false) mit 'ahgmh_admin_nonce' -> JSON-Fehler,
 *   dann manage_options. Der Schluessel (Option hege_log_api_key) steht nie im Golden, nur <GESETZT>/<LEER>.
 * - ahgmh_run_migration, ahgmh_rollback_migration: check_ajax_referer('ahgmh_admin_nonce', 'nonce') mit Standard-die
 *   (-1/403), dann manage_options.
 *
 * ahgmh_quick_export: Der Erfolgspfad ruft wp_send_json_success (beendet also per wp_die); das bare "exit" bei
 * class-export-controller.php:232 gehoert zu handle_url_export (GET ahgmh_export=1 auf admin_init, wp_redirect + exit).
 * Beide Pfade schreiben echte Exportdateien bzw. beenden den Prozess; Erfolgspfade sind fuer Task 11 (HTTP) vermerkt.
 *
 * ACHTUNG Migrationen: Sie fuehren DDL aus (TRUNCATE committet implizit und leert die echten Fixture-Tabellen).
 * Nach jedem Test dieser Klasse mit Migrationsfall wird daher seed() neu ausgefuehrt (tear_down).
 */
class ExportSettingsAjaxTest extends AHGMH_Ajax_TestCase {

	/** Ob tear_down() die Beispieldaten neu anlegen muss (nach Migrationen). */
	private $needs_reseed = false;

	/** Offensichtlich falsche Zugangsdaten fuer die Faelle. */
	const FAKE_KEY = 'TEST-KEIN-ECHTER-SCHLUESSEL';

	public function tear_down() {
		parent::tear_down();
		// Option ausserhalb der Praefixe von seed()/reset(): ein impliziter Commit (Migration) wuerde sie sonst
		// dauerhaft machen, und spaetere Tests/Klassen sendeten Log-Anfragen (hege_send_log).
		delete_option( 'hege_log_api_key' );
		if ( $this->needs_reseed ) {
			// Nach dem Rollback der Test-Transaktion (autocommit): TRUNCATE/ALTER haben die Tabellen real veraendert.
			AHGMH_Test_Fixtures::seed();
			$this->needs_reseed = false;
		}
	}

	private function cases(): array {
		$w   = self::WRONG_NONCE;
		$n   = $this->nonce( 'ahgmh_admin_nonce' );
		$mod = 'moderator';

		$c     = array();
		$three = function ( string $a, array $post, ?string $nonce = null, array $extra = array() ) use ( &$c, $w, $n, $mod ) {
			$nonce                    = $nonce ?? $n;
			$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w ) + $post ) + $extra;
			$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $nonce ) + $post, 'user' => $mod ) + $extra;
			$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $nonce ) + $post ) + $extra;
		};

		// --- CSV-Export (Link im Admin-Bereich und oeffentlich aufrufbar) ----------------------------
		$a = 'export_abschuss_csv';
		$c[ "$a-eingeloggt" ]       = array( 'action' => $a, 'post' => array() );
		$c[ "$a-nopriv" ]           = array( 'action' => $a, 'post' => array(), 'user' => 'anonym', 'nopriv' => true );
		$c[ "$a-besucher" ]         = array( 'action' => $a, 'post' => array(), 'user' => 'besucher' );
		$c[ "$a-filter_wildart" ]   = array( 'action' => $a, 'post' => array(), 'prepare' => 'prepare_get_wildart' );
		$c[ "$a-filter_datum" ]     = array( 'action' => $a, 'post' => array(), 'prepare' => 'prepare_get_datum' );
		$c[ "$a-ohne_treffer" ]     = array( 'action' => $a, 'post' => array(), 'prepare' => 'prepare_get_ohne_treffer' );
		$c[ "$a-nopriv_filter" ]    = array( 'action' => $a, 'post' => array(), 'user' => 'anonym', 'nopriv' => true, 'prepare' => 'prepare_get_wildart' );

		// --- Logging-API-Key (nur gesetzt/leer im Golden) -------------------------------------------
		$three( 'ahgmh_save_log_api_key', array( 'api_key' => self::FAKE_KEY ), null, array( 'mask' => 'log_api_key' ) );
		$c['ahgmh_save_log_api_key-leer']        = array( 'action' => 'ahgmh_save_log_api_key', 'post' => array( 'nonce' => $n, 'api_key' => '' ), 'mask' => 'log_api_key', 'prepare' => 'prepare_log_api_key' );
		$c['ahgmh_save_log_api_key-unveraendert'] = array( 'action' => 'ahgmh_save_log_api_key', 'post' => array( 'nonce' => $n, 'api_key' => self::FAKE_KEY ), 'mask' => 'log_api_key', 'prepare' => 'prepare_log_api_key' );

		// --- Schnell-Export: nur Fehlerpfade (Erfolg: HTTP-Check in Task 11) -------------------------
		$a = 'ahgmh_quick_export';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'species' => 'Rotwild', 'format' => 'csv' ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'species' => 'Rotwild', 'format' => 'csv' ), 'user' => $mod );

		// --- Migrationen (DDL: siehe Klassenkommentar und Bericht) ------------------------------------
		$a = 'ahgmh_run_migration';
		$c[ "$a-falscher_nonce" ]  = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'target_version' => '1' ) );
		$c[ "$a-ohne_recht" ]      = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '1' ), 'user' => $mod );
		$c[ "$a-erfolg" ]          = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '1' ) );
		$c[ "$a-bis_version_3" ]   = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '3' ) );
		$c[ "$a-alle_ohne_ziel" ]  = array( 'action' => $a, 'post' => array( 'nonce' => $n ) );
		$c[ "$a-ziel_leer" ]       = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '' ) );
		$c[ "$a-bereits_aktuell" ] = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '4' ), 'prepare' => 'prepare_schema_version_4' );

		$a = 'ahgmh_rollback_migration';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'target_version' => '3' ), 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '3' ), 'user' => $mod, 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '3' ), 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-bis_version_0" ]  = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '0' ), 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-ohne_ziel" ]      = array( 'action' => $a, 'post' => array( 'nonce' => $n ), 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-negatives_ziel" ] = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '-1' ), 'prepare' => 'prepare_schema_version_4' );
		$c[ "$a-nichts_angewendet" ] = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'target_version' => '0' ) );

		return $c;
	}

	/**
	 * export_csv() schliesst per ob_end_clean() den obersten Ausgabepuffer und schreibt danach direkt in den
	 * naechsten (php://output). Ein eigener Puffer unterhalb des Aufrufs faengt den CSV-Text auf; er wird der
	 * Antwort vorangestellt (wie ein Client ihn erhaelt).
	 */
	protected function run_case( array $case ): array {
		if ( 'export_abschuss_csv' !== $case['action'] ) {
			return parent::run_case( $case );
		}
		if ( ! empty( $case['prepare'] ) ) {
			$this->{$case['prepare']}();
			unset( $case['prepare'] );
		}
		ob_start();
		try {
			$result = parent::run_case( $case );
		} finally {
			$csv = (string) ob_get_clean();
		}
		$result['output'] = $csv . $result['output'];
		return $result;
	}

	// --- prepare-Schritte --------------------------------------------------------------------------

	protected function prepare_get_wildart(): void {
		$_GET = array( 'species' => 'Rotwild' );
	}

	protected function prepare_get_datum(): void {
		$_GET = array( 'from' => '2026-05-02', 'to' => '2026-05-09', 'filename' => 'mein export' );
	}

	protected function prepare_get_ohne_treffer(): void {
		$_GET = array( 'species' => 'Gamswild' );
	}

	protected function prepare_log_api_key(): void {
		update_option( 'hege_log_api_key', self::FAKE_KEY );
	}

	protected function prepare_schema_version_4(): void {
		update_option( 'hgmh_db_schema_version', 4 );
	}

	// --- Hilfen --------------------------------------------------------------------------------------

	/** Golden-Text eines Falls; "mask" haengt den Zustand des Logging-Schluessels als <GESETZT>/<LEER> an. */
	private function golden_text( array $case, array $result ): string {
		$text = $this->ajax_golden_text( $result );
		if ( 'log_api_key' === ( $case['mask'] ?? '' ) ) {
			$key   = get_option( 'hege_log_api_key', '' );
			$text .= "\n== Logging-Schluessel (Option hege_log_api_key, Wert maskiert)\n" . ( '' === (string) $key ? '<LEER>' : '<GESETZT>' ) . "\n";
		}
		return $text;
	}

	private function is_migration_case( array $case ): bool {
		return in_array( $case['action'], array( 'ahgmh_run_migration', 'ahgmh_rollback_migration' ), true );
	}

	public function provide_cases(): array {
		$out = array();
		foreach ( array_keys( $this->cases() ) as $name ) {
			$out[ $name ] = array( $name );
		}
		return $out;
	}

	/**
	 * @dataProvider provide_cases
	 */
	public function test_ajax_case( string $name ) {
		$case = $this->cases()[ $name ];
		if ( $this->is_migration_case( $case ) ) {
			$this->needs_reseed = true;
		}
		$result = $this->run_case( $case );
		$this->assertGolden( $name, $this->golden_text( $case, $result ) );
	}

	/** PHP-Meldungen und error_log()-Zeilen aller Faelle, getrennt von den Antworten (R10). */
	public function test_php_notices() {
		$this->needs_reseed = true;
		$results            = array();
		foreach ( $this->cases() as $name => $case ) {
			$this->reset_to_seed();
			delete_option( 'hege_log_api_key' );
			$results[ $name ] = $this->run_case( $case );
		}
		// PHP 8.4 meldet fputcsv() ohne $escape als Deprecated, PHP 7.4 kennt die Meldung nicht (siehe Bericht).
		$text = preg_replace( '/ made by .*?, WP_Ajax_UnitTestCase->_handleAjax, /', ' made by ..., WP_Ajax_UnitTestCase->_handleAjax, ', $this->notices_golden( $results ) );
		$text = preg_replace( '/^export_abschuss_csv-[a-z_]+: fputcsv\(\): the \$escape parameter[^\n]*\n/m', '', $text );
		$this->assertGolden( 'ajax-export-settings-php-notices', $text );
	}
}
