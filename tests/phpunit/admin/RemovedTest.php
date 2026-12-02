<?php
/**
 * Zielzustand nach dem Entfernen funktionsloser und schaedlicher Teile (Spec "Gewollte Verhaltensaenderungen",
 * Entscheidung Johannes 01.12.2026): AJAX-Aktionen ohne Aufrufer, Schein-Auswahl SQLite/PostgreSQL samt
 * Verbindungstest und Konfigurationsformular, Tabellen-Umbenennung, Bedienelemente ohne Funktion; dazu (Ruling R27)
 * die Obmann-Verwaltung ohne erreichbare Oberflaeche (Seite -obleute gab es nicht, obmann-management.js fand ihr
 * Formular nie).
 *
 * Golden-frei: geprueft wird nur, dass die Aktionen nicht mehr registriert sind und die Bedienelemente nicht mehr
 * ausgegeben werden. Laeuft im Admin-Kontext (WP_ADMIN), weil die Admin-Klassen nur dort geladen werden.
 * Jede verbotene Zeichenkette kam im Ausgangsstand (d294e0c) in der jeweiligen Ausgabe vor.
 */
class RemovedTest extends AHGMH_TestCase {

	/** Die 43 AJAX-Aktionen, die kein JS/Template des Plugins (mehr) aufruft. */
	const REMOVED_ACTIONS = array(
		'ahgmh_add_category',
		'ahgmh_add_species',
		'ahgmh_change_wildart',
		'ahgmh_danger_action',
		'ahgmh_delete_category',
		'ahgmh_delete_species',
		'ahgmh_edit_category',
		'ahgmh_edit_obmann_assignment',
		'ahgmh_get_migration_status',
		'ahgmh_load_jagdbezirk_limits',
		'ahgmh_load_wildart_jagdbezirke',
		'ahgmh_rename_table',
		'ahgmh_save_category_settings',
		'ahgmh_save_jagdbezirk_limits',
		'ahgmh_save_species_default_limits',
		'ahgmh_toggle_wildart_specific',
		'ahgmh_assign_jagdbezirk_meldegruppe',
		'ahgmh_assign_jagdbezirk_meldegruppen',
		'ahgmh_get_jagdbezirke',
		'ahgmh_get_jagdbezirk_meldegruppen',
		'ahgmh_get_jagdbezirk_statistics',
		'ahgmh_export_data',
		'ahgmh_export_filtered',
		'ahgmh_get_export_options',
		'ahgmh_save_meldegruppe_limits',
		'ahgmh_toggle_meldegruppe_custom_limits',
		'delete_all_jagdbezirke',
		'delete_jagdbezirk',
		'load_species_limits',
		'save_categories',
		'save_jagdbezirk',
		'save_species',
		'save_species_limits',
		'test_db_connection',
		'update_jagdbezirk',
		// Formular "Datenbank-Konfiguration" in [abschuss_admin] (schrieb nur ungelesene Optionen).
		'save_db_config',
		// Karte "Export-Konfiguration" auf der Import/Export-Seite (Knopf ohne JS).
		'save_export_config',
		'ahgmh_export_settings',
		// Obmann-Verwaltung (AHGMH_Obmann_Controller, obmann-management.js): keine registrierte Seite -obleute,
		// das Markup #obmann-assignment-form/#obmann-assignments-table gab nie eine Seite aus (Ruling R27).
		'ahgmh_get_meldegruppen_for_wildart',
		'ahgmh_assign_obmann_meldegruppe',
		'ahgmh_remove_obmann_assignment',
		'ahgmh_get_obmann_assignments',
		'ahgmh_reset_all_assignments',
	);

	public function test_removed_actions_are_not_registered() {
		$this->assertCount( 43, array_unique( self::REMOVED_ACTIONS ) );
		// Gegenprobe: Admin-Kontext ist aktiv, lebende Aktionen sind registriert.
		$this->assertNotFalse( has_action( 'wp_ajax_ahgmh_save_limits' ), 'Admin-Controller nicht geladen' );
		$this->assertNotFalse( has_action( 'wp_ajax_save_limits' ), 'Form-Handler nicht geladen' );
		// Die Obmann-Zuweisung der Einrichtung (Wildart-Controller) bleibt.
		$this->assertNotFalse( has_action( 'wp_ajax_ahgmh_assign_obmann' ), 'ahgmh_assign_obmann fehlt' );
		$this->assertNotFalse( has_action( 'wp_ajax_ahgmh_remove_obmann' ), 'ahgmh_remove_obmann fehlt' );

		foreach ( self::REMOVED_ACTIONS as $a ) {
			$this->assertFalse( has_action( "wp_ajax_$a" ), "wp_ajax_$a ist noch registriert" );
			$this->assertFalse( has_action( "wp_ajax_nopriv_$a" ), "wp_ajax_nopriv_$a ist noch registriert" );
		}
	}

	/** Obmann-Verwaltung: Klassen, Skript und Enqueue-Zweig fuer den (nie registrierten) Seiten-Hook -obleute. */
	public function test_obmann_management_is_gone() {
		$this->assertFalse( class_exists( 'AHGMH_Obmann_Controller' ), 'AHGMH_Obmann_Controller existiert noch' );
		$this->assertFalse( class_exists( 'AHGMH_Obmann_View' ), 'AHGMH_Obmann_View existiert noch' );
		$this->assertFileDoesNotExist( WP_PLUGIN_DIR . '/abschussplan-hgmh/admin/assets/modules/obmann-management.js' );

		$old_scripts           = $GLOBALS['wp_scripts'] ?? null;
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		try {
			set_current_screen( 'abschussplan_page_abschussplan-hgmh-obleute' );
			do_action( 'admin_enqueue_scripts', 'abschussplan_page_abschussplan-hgmh-obleute' );
			// Gegenprobe: der Hook enthaelt "abschussplan-hgmh", die gemeinsamen Assets kommen also weiter.
			$this->assertTrue( wp_script_is( 'ahgmh-core', 'enqueued' ), 'ahgmh-core nicht eingereiht' );
			$this->assertFalse( wp_script_is( 'ahgmh-obmann-management', 'registered' ), 'obmann-management.js noch registriert' );
		} finally {
			$GLOBALS['wp_scripts'] = $old_scripts;
		}
	}

	/**
	 * Fall => [Ausgabe-Erzeuger, Zeichenketten, die bleiben (Gegenprobe), Zeichenketten, die fehlen muessen].
	 */
	private function ui_cases(): array {
		return array(
			'Einstellungen/Datenbank'    => array(
				function () {
					return $this->render_admin_page( 'abschussplan-hgmh-settings', array( 'tab' => 'database' ) );
				},
				array( 'Datenbank-Status', 'ahgmh-export-btn' ),
				array(
					// Tabellen-Umbenennung
					'ahgmh-rename-table-form', 'Datenbankentabelle umbenennen', 'new_table_name',
					// Danger-Zone (Buttons ohne JS)
					'ahgmh-danger-zone', 'ahgmh-danger-btn', 'delete_all_submissions', 'delete_species_submissions',
					'delete_daterange_submissions',
					// Nie gezeigtes Limits-Modal
					'limits-config-modal', 'save-limits-config',
				),
			),
			'[abschuss_admin] als admin' => array(
				function () {
					return $this->render_abschuss_admin();
				},
				array( 'Abschussplan-Verwaltung', 'id="limits-form"' ),
				array( 'db-config-form', 'db_type', 'db_nonce', 'save_db_config', 'export_filename', 'Datenbank-Konfiguration' ),
			),
			'Import/Export'              => array(
				function () {
					return $this->render_admin_page( 'abschussplan-hgmh-import', array() );
				},
				array( 'generateExportURL', 'export_abschuss_csv' ),
				array( 'save_export_config', 'export_filename_pattern', 'export_include_time', 'Export-Einstellungen speichern' ),
			),
			'Dashboard'                  => array(
				function () {
					return $this->render_admin_page( 'abschussplan-hgmh', array() );
				},
				array( 'shortcode-code' ),
				array( 'copy-shortcode' ),
			),
			'Meldungen'                  => array(
				function () {
					return $this->render_admin_page( 'abschussplan-hgmh-data', array() );
				},
				array( 'Aktuelle Auswahl exportieren', 'wp-list-table' ),
				array( 'bulk-action-selector-top', 'bulk_delete', 'bulk_assign', 'id="doaction"', 'bulk-selected-count' ),
			),
			'Wildarten/Konfiguration'    => array(
				function () {
					return $this->render_admin_page( 'abschussplan-hgmh-wildarten', array( 'tab' => 'config' ) );
				},
				array( 'add-new-wildart' ),
				array( 'new-wildart-form', 'save-new-wildart', 'cancel-new-wildart' ),
			),
		);
	}

	public function test_admin_ui_has_no_dead_controls() {
		foreach ( $this->ui_cases() as $label => list( $render, $kept, $forbidden ) ) {
			$html = $render();
			foreach ( $kept as $needle ) {
				$this->assertStringContainsString( $needle, $html, "$label: Gegenprobe $needle fehlt" );
			}
			$this->assertDoesNotMatchRegularExpression( '/sqlite|postgres/i', $html, "$label enthaelt noch SQLite/PostgreSQL" );
			foreach ( $forbidden as $needle ) {
				$this->assertStringNotContainsString( $needle, $html, "$label enthaelt noch $needle" );
			}
		}
	}

	/** Admin-Seite als Administrator ueber den Seiten-Hook (wie AdminPagesTest). */
	private function render_admin_page( string $slug, array $get ): string {
		global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages;
		$menu              = array();
		$submenu           = array();
		$admin_page_hooks  = array();
		$_registered_pages = array();
		$_parent_pages     = array();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		do_action( 'admin_menu' );

		$_GET     = array( 'page' => $slug ) + $get;
		$_POST    = array();
		$_REQUEST = $_GET;
		$GLOBALS['plugin_page'] = $slug;
		$GLOBALS['pagenow']     = 'admin.php';
		$hook = get_plugin_page_hookname( $slug, 'abschussplan-hgmh' );
		$this->assertNotEmpty( has_action( $hook ), 'Kein Callback am Seiten-Hook ' . $hook );
		set_current_screen( $hook );

		return $this->quietly(
			function () use ( $hook ) {
				do_action( $hook );
			}
		);
	}

	/** Shortcode [abschuss_admin] als Administrator. */
	private function render_abschuss_admin(): string {
		$_GET = $_POST = $_REQUEST = array();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		return $this->quietly(
			function () {
				echo do_shortcode( '[abschuss_admin]' );
			}
		);
	}

	/**
	 * Fuehrt $fn aus und liefert die Ausgabe. PHP-Meldungen, wpdb-Fehler und error_log werden verworfen
	 * (sie sind in den Notices-Goldens der Referenztests erfasst, hier geht es nur um das Markup).
	 */
	private function quietly( callable $fn ): string {
		global $wpdb;
		$log_file = (string) tempnam( sys_get_temp_dir(), 'ahgmh-removed-log' );
		$old_log  = ini_set( 'error_log', $log_file );
		$old_show = $wpdb->hide_errors();
		set_error_handler(
			static function () {
				return true;
			}
		);
		$level = ob_get_level();
		ob_start();
		try {
			$fn();
		} finally {
			while ( ob_get_level() > $level + 1 ) {
				ob_end_flush();
			}
			$html = (string) ob_get_clean();
			restore_error_handler();
			$wpdb->show_errors( $old_show );
			ini_set( 'error_log', false === $old_log ? '' : $old_log );
			unlink( $log_file );
		}
		return $html;
	}
}
