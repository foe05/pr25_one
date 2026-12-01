<?php
/**
 * Referenz der AJAX-Aktionen fuer Meldungen, Moderation und Formulare (Golden Master, Task 5).
 *
 * Je Aktion mindestens: falscher Nonce, Benutzer ohne Recht, berechtigter Benutzer mit gueltigen Daten
 * (POST-Daten wie die Oberflaeche sie schickt: admin/assets/modules/quick-actions.js,
 * frontend/assets/js/table-moderation.js, assets/js/form-validation.js, assets/js/public-form-validation.js).
 * Aktionen mit nopriv-Hook zusaetzlich anonym. Nonce-Feld/-Aktion und Rechtepruefung je Handler:
 *
 * - ahgmh_delete_submission: nonce / 'ahgmh_delete_submission' (Validation_Service), manage_options.
 * - ahgmh_edit_submission, ahgmh_admin_approve_submission, ahgmh_admin_reject_submission:
 *   nonce / 'ahgmh_admin_nonce' (Validation_Service), manage_options.
 * - ahgmh_get_submission_data, ahgmh_admin_get_jagdbezirke_by_meldegruppe: nonce / 'ahgmh_admin_nonce'
 *   (check_ajax_referer, bricht mit -1 ab), manage_options.
 * - ahgmh_table_approve, ahgmh_table_reject: nonce / 'ahgmh_table_moderation_nonce' (Validation_Service),
 *   manage_options.
 * - ahgmh_table_update, ahgmh_table_delete: nonce / 'ahgmh_table_moderation_nonce' (check_ajax_referer),
 *   angemeldet; ohne manage_options nur eigene Meldungen.
 * - ahgmh_table_get_options, ahgmh_table_get_jagdbezirke: nonce / 'ahgmh_table_moderation_nonce'
 *   (check_ajax_referer), nur angemeldet.
 * - submit_abschuss_form: zuerst angemeldet?, dann ahgmh_nonce / 'ahgmh_form_nonce'; keine Rollenpruefung.
 * - submit_abschuss_form_public: ahgmh_nonce / 'ahgmh_form_nonce'; Zugangsgrenze ist nur das Rate-Limit
 *   (5 Meldungen je IP und Stunde) – "ohne Recht" = anonym mit ausgeschoepftem Limit.
 * - ahgmh_refresh_table: nonce / 'ahgmh_form_nonce'; Rechte prueft erst render_table (Shortcode-Logik).
 * - ahgmh_get_jagdbezirke_by_meldegruppe: prueft weder Nonce noch Rechte.
 *
 * "Ohne Recht": moderator (Cap moderate_submissions, aber kein manage_options) fuer Admin- und
 * Moderationsaktionen; obmann_dam an einer Rotwild-Meldung von obmann_rot fuer table_update/-delete;
 * besucher (angemeldet, ohne Zuweisung) fuer die nur-angemeldet-Aktionen und die Formulare.
 */
class SubmissionsAjaxTest extends AHGMH_Ajax_TestCase {

	/** Fall-Name (= Golden-Name) => Fall (siehe AHGMH_Ajax_TestCase::run_case). */
	private function cases(): array {
		$w            = self::WRONG_NONCE;
		$delete_nonce = $this->nonce( 'ahgmh_delete_submission' );
		$admin_nonce  = $this->nonce( 'ahgmh_admin_nonce' );
		$table_nonce  = $this->nonce( 'ahgmh_table_moderation_nonce' );
		$form_nonce   = $this->nonce( 'ahgmh_form_nonce' );

		// Bearbeiten im Admin (quick-actions.js): Meldung 2 (Rotwild, Eichenhain, obmann_rot) korrigieren.
		$edit = array(
			'id'            => '2',
			'wildart'       => 'Rotwild',
			'kategorie'     => 'Schmaltier (AK 1)',
			'wus_nummer'    => '1000102',
			'interne_notiz' => 'Kategorie nach Rücksprache korrigiert',
			'bemerkung'     => 'Nachsuche mit Hund "Hasso"',
			'jagdbezirk'    => 'Bärental',
			'datum'         => '2026-05-09T06:30',
			'user_id'       => '1002',
		);
		// Inline-Bearbeitung in [abschuss_table] (table-moderation.js): eigene Meldung 1 von obmann_rot.
		$table_update = array(
			'submission_id'      => '1',
			'harvest_date'       => '2026-05-03',
			'category'           => 'Alttier (AK 2)',
			'wus_number'         => '1000101',
			'notes'              => 'Gewicht 52 kg aufgebrochen',
			'internal_note'      => '',
			'eigenjagdbezirk_id' => '1',
		);
		// [abschuss_form] (form-validation.js), Rotwild/Nord/Eichenhain.
		$form = array(
			'game_species' => 'Rotwild',
			'field1'       => '2026-11-30',
			'field2'       => 'Alttier (AK 2)',
			'field3'       => '1000201',
			'field4'       => 'Nachsuche mit Hund "Hasso", 200 m',
			'field5'       => 'Nord',
			'field6'       => 'Rücksprache mit Jagdpächter',
			'field7'       => 'Eichenhain',
		);
		// [abschuss_form_public] (public-form-validation.js), Damwild/Ost.
		$public = array(
			'game_species' => 'Damwild',
			'email'        => 'h.mueller@example.org',
			'field1'       => '2026-11-29',
			'field2'       => 'Schaufler (AK 2)',
			'field3'       => '2000201',
			'field4'       => 'Bei Schnee, Nachsuche nicht nötig',
			'field5'       => 'Ost',
			'field6'       => '',
		);

		$c = array();

		// --- Admin-Seite "Meldungen verwalten" -------------------------------------------------
		$a = 'ahgmh_delete_submission'; // abgelehnte Doppelmeldung 7 (mit Moderationsverlauf)
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'id' => '7', 'nonce' => $w ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'id' => '7', 'nonce' => $delete_nonce ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'id' => '7', 'nonce' => $delete_nonce ) );

		$a = 'ahgmh_edit_submission';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => $edit + array( 'nonce' => $w ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => $edit + array( 'nonce' => $admin_nonce ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => $edit + array( 'nonce' => $admin_nonce ) );

		$a = 'ahgmh_get_submission_data'; // Meldung 12: Umlaute in Bemerkung und interner Notiz
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'id' => '12', 'nonce' => $w ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'id' => '12', 'nonce' => $admin_nonce ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'id' => '12', 'nonce' => $admin_nonce ) );

		$a = 'ahgmh_admin_get_jagdbezirke_by_meldegruppe';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'meldegruppe' => 'Nord' ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $admin_nonce, 'meldegruppe' => 'Nord' ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $admin_nonce, 'meldegruppe' => 'Nord' ) );

		$a = 'ahgmh_admin_approve_submission'; // Meldung 6: pending, oeffentlich (E-Mail gesetzt)
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'id' => '6', 'nonce' => $w ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'id' => '6', 'nonce' => $admin_nonce ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'id' => '6', 'nonce' => $admin_nonce ) );

		$a = 'ahgmh_admin_reject_submission'; // Meldung 19: pending Damwild, oeffentlich
		$reject = array( 'id' => '19', 'comment' => 'Alttier im August nicht freigegeben – bitte Kategorie prüfen' );
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => $reject + array( 'nonce' => $w ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => $reject + array( 'nonce' => $admin_nonce ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => $reject + array( 'nonce' => $admin_nonce ) );

		// --- [abschuss_table] (Frontend-Moderation) ---------------------------------------------
		$a = 'ahgmh_table_approve'; // Meldung 9: email_verified (Altstatus, moderierbar)
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'submission_id' => '9' ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'submission_id' => '9' ), 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'submission_id' => '9' ) );

		$a = 'ahgmh_table_reject'; // Meldung 10: pending_approval (Altstatus, moderierbar)
		$table_reject = array( 'submission_id' => '10', 'comment' => 'Doppelt gemeldet, siehe WUS 1000101' );
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w ) + $table_reject );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce ) + $table_reject, 'user' => 'moderator' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce ) + $table_reject );

		$a = 'ahgmh_table_update';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w ) + $table_update, 'user' => 'obmann_rot' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce ) + $table_update, 'user' => 'obmann_dam' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce ) + $table_update, 'user' => 'obmann_rot' );

		$a = 'ahgmh_table_delete'; // eigene Meldung 2 von obmann_rot
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'submission_id' => '2' ), 'user' => 'obmann_rot' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'submission_id' => '2' ), 'user' => 'obmann_dam' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'submission_id' => '2' ), 'user' => 'obmann_rot' );

		$a = 'ahgmh_table_get_options';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'wildart' => 'Rotwild' ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'wildart' => 'Rotwild' ), 'user' => 'besucher' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'wildart' => 'Rotwild' ) );

		$a = 'ahgmh_table_get_jagdbezirke';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'meldegruppe' => 'Nord' ) );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'meldegruppe' => 'Nord' ), 'user' => 'besucher' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $table_nonce, 'meldegruppe' => 'Nord' ) );

		// --- Formulare und oeffentliche Hilfsaktionen -------------------------------------------
		$a = 'submit_abschuss_form';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $w ) + $form, 'user' => 'obmann_rot' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $form, 'user' => 'besucher' );
		$c[ "$a-nopriv" ]         = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $form, 'user' => 'anonym', 'nopriv' => true );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $form, 'user' => 'obmann_rot' );

		$a = 'submit_abschuss_form_public';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $w ) + $public, 'user' => 'anonym', 'nopriv' => true );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $public, 'user' => 'anonym', 'nopriv' => true, 'prepare' => 'prepare_rate_limit_exhausted' );
		$c[ "$a-angemeldet" ]     = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $public, 'user' => 'besucher' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'ahgmh_nonce' => $form_nonce ) + $public, 'user' => 'anonym', 'nopriv' => true );

		$a = 'ahgmh_refresh_table';
		$refresh = array( 'page' => '1', 'species' => 'Rotwild' );
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w ) + $refresh, 'user' => 'obmann_rot' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce ) + $refresh, 'user' => 'besucher' );
		$c[ "$a-nopriv" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce ) + $refresh, 'user' => 'anonym', 'nopriv' => true );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce ) + $refresh, 'user' => 'obmann_rot' );

		$a = 'ahgmh_get_jagdbezirke_by_meldegruppe';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'meldegruppe' => 'Nord' ), 'user' => 'obmann_rot' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce, 'meldegruppe' => 'Nord' ), 'user' => 'besucher' );
		$c[ "$a-nopriv" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce, 'meldegruppe' => 'Nord' ), 'user' => 'anonym', 'nopriv' => true );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $form_nonce, 'meldegruppe' => 'Nord' ), 'user' => 'obmann_rot' );

		return $c;
	}

	/** Rate-Limit der Test-IP (REMOTE_ADDR 127.0.0.1) ausgeschoepft: 5 Meldungen in der laufenden Stunde. */
	protected function prepare_rate_limit_exhausted(): void {
		set_transient( 'ahgmh_rate_limit_' . md5( '127.0.0.1' ), 5, HOUR_IN_SECONDS );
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
		$this->assertAjaxGolden( $name, $this->run_case( $this->cases()[ $name ] ) );
	}

	/** PHP-Meldungen und error_log()-Zeilen aller Faelle, getrennt von den Antworten (R10). */
	public function test_php_notices() {
		$results = array();
		foreach ( $this->cases() as $name => $case ) {
			$this->reset_to_seed();
			$results[ $name ] = $this->run_case( $case );
		}
		$this->assertGolden( 'ajax-submissions-php-notices', $this->notices_golden( $results ) );
	}

	/** Ausgangszustand dieser Klasse = state-after-seed aus Task 2 (gleiche Beispieldaten im AJAX-Kontext). */
	public function test_seeded_state_matches_frontend_golden() {
		$file = dirname( __DIR__, 3 ) . '/tests/golden/frontend/state-after-seed.txt';
		$this->assertFileExists( $file );
		$this->assertSame( file_get_contents( $file ), AHGMH_Test_Normalizer::normalize( self::$seeded_state ) );
	}
}
