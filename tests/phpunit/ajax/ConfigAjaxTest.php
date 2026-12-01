<?php
/**
 * Referenz der AJAX-Aktionen fuer Einrichtung/Konfiguration (Golden Master, Task 6):
 * Wildarten, Kategorien, Meldegruppen, Limits, Obmann-Zuweisungen, Jagdbezirke.
 *
 * Je Aktion: falscher Nonce, Benutzer ohne Recht (moderator: Cap moderate_submissions, aber kein
 * manage_options), berechtigter Benutzer (admin) mit Daten wie die Oberflaeche sie schickt
 * (admin/assets/modules/wildart-config.js, obmann-management.js, Inline-JS in
 * admin/controllers/class-jagdbezirk-controller.php und templates/admin-template-modern.php).
 *
 * Nonce und Recht je Handler:
 * - Alle ahgmh_*-Aktionen der Wildart-Einrichtung, der Obmann-Verwaltung (admin-page-modern) und
 *   ahgmh_assign_obmann/_remove_obmann: AHGMH_Validation_Service::verify_ajax_request(): nonce /
 *   'ahgmh_admin_nonce' per check_ajax_referer(..., false) -> JSON-Fehler; danach manage_options.
 * - Jagdbezirk-Aktionen (ahgmh_get/create/update/delete/restore_jagdbezirk): eigener verify_request():
 *   dieselbe Pruefung (nonce / 'ahgmh_admin_nonce', manage_options), Fehler als {message}.
 * - save_limits (AHGMH_Form_Handler): zuerst manage_options, dann nonce / 'limits_nonce' (wp_verify_nonce).
 */
class ConfigAjaxTest extends AHGMH_Ajax_TestCase {

	/** Neue IDs stehen in JSON-Antworten unter "id" (create_jagdbezirk) bzw. "jagdbezirk_id". */
	protected function new_id_columns(): array {
		return parent::new_id_columns() + array( 'id' => 'hgmh_eigenjagdbezirke' );
	}

	private function cases(): array {
		$w      = self::WRONG_NONCE;
		$n      = $this->nonce( 'ahgmh_admin_nonce' );
		$limitn = $this->nonce( 'limits_nonce' );
		$mod    = 'moderator';

		$c = array();
		// Hilfe: drei Faelle je Aktion (falscher Nonce, ohne Recht, Erfolg).
		$three = function ( string $a, array $post, string $nonce = null ) use ( &$c, $w, $n, $mod ) {
			$nonce                    = $nonce ?? $n;
			$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w ) + $post );
			$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $nonce ) + $post, 'user' => $mod );
			$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $nonce ) + $post );
		};

		// --- Wildarten (wildart-config.js) -------------------------------------------------------
		$three( 'ahgmh_create_wildart', array( 'name' => 'Schwarzwild' ) );
		$c['ahgmh_create_wildart-leerer_name'] = array( 'action' => 'ahgmh_create_wildart', 'post' => array( 'nonce' => $n, 'name' => '' ) );

		$three( 'ahgmh_delete_wildart', array( 'wildart' => 'Rehwild Süd' ) );
		$c['ahgmh_delete_wildart-mit_meldungen'] = array( 'action' => 'ahgmh_delete_wildart', 'post' => array( 'nonce' => $n, 'wildart' => 'Rotwild' ) );

		$three( 'ahgmh_load_wildart_config', array( 'wildart' => 'Rotwild' ) );

		$three( 'ahgmh_save_wildart_categories', array(
			'wildart'    => 'Damwild',
			'categories' => array( 'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)', 'Schmalspießer (AK1)', 'Schaufler (AK 2)', 'Hirsch & Spießer' ),
		) );

		// Neue Meldegruppe "Mitte" (loest ahgmh_meldegruppen_updated und damit den DB-Abgleich aus).
		$three( 'ahgmh_save_wildart_meldegruppen', array(
			'wildart'      => 'Rotwild',
			'meldegruppen' => array( 'Nord', 'Süd', 'Nord (alt)', 'Mitte' ),
		) );

		$three( 'ahgmh_toggle_limit_mode', array( 'wildart' => 'Damwild', 'mode' => 'meldegruppen_specific' ) );
		$c['ahgmh_toggle_limit_mode-ungueltiger_modus'] = array( 'action' => 'ahgmh_toggle_limit_mode', 'post' => array( 'nonce' => $n, 'wildart' => 'Damwild', 'mode' => 'alles' ) );

		// limits[meldegruppe][kategorie] wie saveLimits() in wildart-config.js (Rotwild, meldegruppen_specific).
		$limits = array(
			'Nord'       => array( 'Wildkalb (AK0)' => '4', 'Schmaltier (AK 1)' => '4', 'Alttier (AK 2)' => '3', 'Hirschkalb (AK 0)' => '3', 'Schmalspießer (AK1)' => '2', 'Junger Hirsch (AK 2)' => '1', 'Mittelalter Hirsch (AK 3)' => '1', 'Alter Hirsch (AK 4)' => '0' ),
			'Süd'        => array( 'Wildkalb (AK0)' => '2', 'Schmaltier (AK 1)' => '2', 'Alttier (AK 2)' => '3', 'Hirschkalb (AK 0)' => '2', 'Schmalspießer (AK1)' => '1', 'Junger Hirsch (AK 2)' => '1', 'Mittelalter Hirsch (AK 3)' => '0', 'Alter Hirsch (AK 4)' => '1' ),
			'Nord (alt)' => array( 'Wildkalb (AK0)' => '1', 'Schmaltier (AK 1)' => '0', 'Alttier (AK 2)' => '0', 'Hirschkalb (AK 0)' => '0', 'Schmalspießer (AK1)' => '1', 'Junger Hirsch (AK 2)' => '0', 'Mittelalter Hirsch (AK 3)' => '0', 'Alter Hirsch (AK 4)' => '0' ),
		);
		$three( 'ahgmh_save_limits', array( 'wildart' => 'Rotwild', 'limits' => $limits ) );

		// --- Obmann-Zuweisung (Einrichtung) ------------------------------------------------------
		$three( 'ahgmh_assign_obmann', array( 'wildart' => 'Rotwild', 'meldegruppe' => 'Süd', 'user_id' => '1004' ) );
		$three( 'ahgmh_remove_obmann', array( 'wildart' => 'Rotwild', 'user_id' => '1002' ) );

		// --- Meldegruppe <-> Jagdbezirke --------------------------------------------------------
		$three( 'ahgmh_save_meldegruppe_jagdbezirke', array( 'meldegruppe_id' => '1', 'jagdbezirk_ids' => array( '1', '2' ) ) );

		// --- Jagdbezirke (Inline-JS im Jagdbezirk-Controller) -----------------------------------
		$three( 'ahgmh_get_jagdbezirk', array( 'id' => '1' ) );
		$three( 'ahgmh_create_jagdbezirk', array( 'id' => '', 'name' => 'Wolfsschlucht', 'description' => 'Neuer Bezirk am "Wolfsbach" & Umgebung', 'meldegruppe_ids' => array( '1', '2' ) ) );
		$three( 'ahgmh_update_jagdbezirk', array( 'id' => '2', 'name' => 'Bärental Nord', 'description' => 'Wald, Feld & Wiese', 'meldegruppe_ids' => array( '2', '5' ) ) );
		// Alle drei Fixture-Bezirke haben Meldungen: Bezirk 1 ohne/mit force. Erfolg ohne force nur fuer
		// einen zusaetzlichen Bezirk 99 ohne Meldungen (prepare_jagdbezirk_ohne_meldungen).
		$a                        = 'ahgmh_delete_jagdbezirk';
		$c[ "$a-falscher_nonce" ] = array( 'action' => $a, 'post' => array( 'nonce' => $w, 'id' => '99' ), 'prepare' => 'prepare_jagdbezirk_ohne_meldungen' );
		$c[ "$a-ohne_recht" ]     = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'id' => '99' ), 'user' => $mod, 'prepare' => 'prepare_jagdbezirk_ohne_meldungen' );
		$c[ "$a-erfolg" ]         = array( 'action' => $a, 'post' => array( 'nonce' => $n, 'id' => '99' ), 'prepare' => 'prepare_jagdbezirk_ohne_meldungen' );
		$c['ahgmh_delete_jagdbezirk-mit_meldungen'] = array( 'action' => 'ahgmh_delete_jagdbezirk', 'post' => array( 'nonce' => $n, 'id' => '1' ) );
		$c['ahgmh_delete_jagdbezirk-mit_meldungen_force'] = array( 'action' => 'ahgmh_delete_jagdbezirk', 'post' => array( 'nonce' => $n, 'id' => '1', 'force' => 'true' ) );
		$three( 'ahgmh_restore_jagdbezirk', array( 'id' => '3' ) );

		// --- Obmann-Verwaltung (admin-page-modern, obmann-management.js) ------------------------
		$three( 'ahgmh_get_meldegruppen_for_wildart', array( 'wildart' => 'Rotwild' ) );
		$three( 'ahgmh_assign_obmann_meldegruppe', array( 'user_id' => '1004', 'wildart' => 'Damwild', 'meldegruppe' => 'West' ) );
		$c['ahgmh_assign_obmann_meldegruppe-bereits_zugewiesen'] = array( 'action' => 'ahgmh_assign_obmann_meldegruppe', 'post' => array( 'nonce' => $n, 'user_id' => '1002', 'wildart' => 'Rotwild', 'meldegruppe' => 'Nord' ) );
		$three( 'ahgmh_remove_obmann_assignment', array( 'user_id' => '1003', 'wildart' => 'Damwild' ) );
		// Alte Meta-Schluessel (Wildart-Ausdruck wie im Fixture): legacy1 '_rotwild', legacy2 'Rehwild Süd',
		// legacy3 'damwild', legacy4 '_rotwild'.
		$legacy = array( 'legacy1' => array( '1011', '_rotwild' ), 'legacy2' => array( '1012', 'Rehwild Süd' ), 'legacy3' => array( '1013', 'damwild' ), 'legacy4' => array( '1014', '_rotwild' ) );
		foreach ( $legacy as $k => $d ) {
			$c[ "ahgmh_remove_obmann_assignment-erfolg_obmann_$k" ] = array( 'action' => 'ahgmh_remove_obmann_assignment', 'post' => array( 'nonce' => $n, 'user_id' => $d[0], 'wildart' => $d[1] ) );
		}
		$three( 'ahgmh_reset_all_assignments', array() );
		$three( 'ahgmh_get_obmann_assignments', array() );

		// --- save_limits (AHGMH_Form_Handler, Inline-JS in admin-template-modern.php) -------------
		// Das Formular schickt limits[Kategorie]; der Handler liest aber "limit-<slug>" (siehe Bericht).
		$form = array( 'limits' => array( 'Rehkitz' => '7', 'Schmalreh' => '5', 'Bock & Jährling' => '6' ) );
		$c['save_limits-falscher_nonce'] = array( 'action' => 'save_limits', 'post' => array( 'nonce' => $w ) + $form );
		$c['save_limits-ohne_recht']     = array( 'action' => 'save_limits', 'post' => array( 'nonce' => $limitn ) + $form, 'user' => $mod );
		$c['save_limits-erfolg']         = array( 'action' => 'save_limits', 'post' => array( 'nonce' => $limitn ) + $form );
		$c['save_limits-erfolg_limit_felder'] = array( 'action' => 'save_limits', 'post' => array( 'nonce' => $limitn, 'limit-rehkitz' => '7', 'limit-schmalreh' => '5', 'limit-bock-jahrling' => '6', 'limit-alttier-ak-2' => '2' ) );

		return $c;
	}

	/** Zusaetzlicher Jagdbezirk 99 ohne Meldungen (feste ID, weil AUTO_INCREMENT Rollbacks ueberlebt). */
	protected function prepare_jagdbezirk_ohne_meldungen(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'hgmh_eigenjagdbezirke', array( 'id' => 99, 'meldegruppe_id' => 0, 'name' => 'Brachfeld', 'description' => 'Ohne Meldungen', 'is_active' => 1, 'created_at' => '2026-05-01 09:00:00' ) );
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
		// Die "made by"-Aufrufkette der $wpdb-Fehlermeldung beginnt mit Frames des PHPUnit-Starts (PHP 7.4 und
		// 8.4 unterscheiden sich dort: phpvfscomposer://); nur der Teil ab dem Handler ist plugin-eigen.
		$text = preg_replace( '/ made by .*?, WP_Ajax_UnitTestCase->_handleAjax, /', ' made by ..., WP_Ajax_UnitTestCase->_handleAjax, ', $this->notices_golden( $results ) );
		$this->assertGolden( 'ajax-config-php-notices', $text );
	}
}
