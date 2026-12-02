<?php
/**
 * Zielzustand nach dem Entfernen funktionsloser und schaedlicher Teile (Spec "Gewollte Verhaltensaenderungen",
 * Entscheidung Johannes 01.12.2026): AJAX-Aktionen ohne Aufrufer, Schein-Auswahl SQLite/PostgreSQL samt
 * Verbindungstest, Tabellen-Umbenennung, Danger-Zone-Buttons ohne JS.
 *
 * Golden-frei: geprueft wird nur, dass die Aktionen nicht mehr registriert sind und die Bedienelemente nicht mehr
 * ausgegeben werden. Laeuft im Admin-Kontext (WP_ADMIN), weil die Admin-Klassen nur dort geladen werden.
 */
class RemovedTest extends AHGMH_TestCase {

	/** Die 35 AJAX-Aktionen, die kein JS/Template des Plugins aufruft. */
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
	);

	public function test_removed_actions_are_not_registered() {
		$this->assertCount( 35, array_unique( self::REMOVED_ACTIONS ) );
		// Gegenprobe: Admin-Kontext ist aktiv, lebende Aktionen sind registriert.
		$this->assertNotFalse( has_action( 'wp_ajax_ahgmh_save_limits' ), 'Admin-Controller nicht geladen' );
		$this->assertNotFalse( has_action( 'wp_ajax_save_limits' ), 'Form-Handler nicht geladen' );

		foreach ( self::REMOVED_ACTIONS as $a ) {
			$this->assertFalse( has_action( "wp_ajax_$a" ), "wp_ajax_$a ist noch registriert" );
			$this->assertFalse( has_action( "wp_ajax_nopriv_$a" ), "wp_ajax_nopriv_$a ist noch registriert" );
		}
	}

	public function test_admin_ui_has_no_dead_controls() {
		$outputs = array(
			'Einstellungen/Datenbank'   => $this->render_settings_database(),
			'[abschuss_admin] als admin' => $this->render_abschuss_admin(),
		);

		// Gegenprobe: es wurde wirklich die jeweilige Seite gerendert, und was eine Funktion hat, bleibt.
		$this->assertStringContainsString( 'Datenbank-Status', $outputs['Einstellungen/Datenbank'] );
		$this->assertStringContainsString( 'ahgmh-export-btn', $outputs['Einstellungen/Datenbank'] );
		$this->assertStringContainsString( 'Abschussplan-Verwaltung', $outputs['[abschuss_admin] als admin'] );
		$this->assertStringContainsString( 'id="limits-form"', $outputs['[abschuss_admin] als admin'] );
		// Export-Dateiname wird ueber save_db_config gespeichert und von export_abschuss_csv gelesen -> bleibt.
		$this->assertStringContainsString( 'name="export_filename"', $outputs['[abschuss_admin] als admin'] );

		$forbidden = array(
			// Tabellen-Umbenennung
			'rename_table',
			'new_table_name',
			// Danger-Zone (Buttons ohne JS, Umfeld von ajax_danger_action)
			'danger_action',
			'ahgmh-danger-btn',
			'delete_all_submissions',
			'delete_species_submissions',
			'delete_daterange_submissions',
			// Schein-DB-Auswahl und Verbindungstest
			'db_type',
			'test_db_connection',
		);
		foreach ( $outputs as $label => $html ) {
			$this->assertDoesNotMatchRegularExpression( '/sqlite|postgres/i', $html, "$label enthaelt noch SQLite/PostgreSQL" );
			foreach ( $forbidden as $needle ) {
				$this->assertStringNotContainsString( $needle, $html, "$label enthaelt noch $needle" );
			}
		}
	}

	/** Einstellungsseite, Tab "database", als Administrator ueber den Seiten-Hook (wie AdminPagesTest). */
	private function render_settings_database(): string {
		global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages;
		$menu              = array();
		$submenu           = array();
		$admin_page_hooks  = array();
		$_registered_pages = array();
		$_parent_pages     = array();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		do_action( 'admin_menu' );

		$slug     = 'abschussplan-hgmh-settings';
		$_GET     = array( 'page' => $slug, 'tab' => 'database' );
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
