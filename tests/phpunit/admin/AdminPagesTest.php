<?php
/**
 * Referenz der Admin-Seiten und des Dashboard-Widgets (Admin-Kontext, WP_ADMIN), als Administrator.
 *
 * Jede Seite wird ueber den WordPress-eigenen Seiten-Hook gerendert (do_action( get_plugin_page_hookname() )),
 * nie durch direkten Methodenaufruf: So bleiben die Goldens gueltig, wenn die Render-Methoden verschoben werden.
 * Das Widget wird ueber $wp_meta_boxes['dashboard'] (Widget-ID ahgmh_dashboard_widget) und
 * $wp_dashboard_control_callbacks gefunden.
 *
 * Pro Fall: frischer Zustand ($_GET/$_POST/$_REQUEST, Benutzer, Screen, Skript-/Style-Queues).
 * PHP-Meldungen und wpdb-Fehler (R10/R11) stehen nicht im HTML, sondern in einem eigenen Notices-Golden.
 *
 * Befund zu "wildart": Die Seiten lesen KEINEN GET-Parameter "wildart" (die ausgewaehlte Wildart kommt aus der
 * Option ahgmh_current_wildart; "species"/"paged" liest nur die Meldungen-Tabelle). Die Faelle mit wildart=… sind
 * trotzdem erfasst (zeigen, dass der Parameter ohne Wirkung ist); zusaetzlich gibt es Faelle mit gesetzter Option.
 */
class AdminPagesTest extends AHGMH_TestCase {

	/**
	 * Fall => [Seiten-Slug, GET-Parameter (ohne page), Option ahgmh_current_wildart oder null].
	 */
	private static function cases(): array {
		$wa  = array( 'wildart' => 'Rotwild' );
		$wr  = array( 'wildart' => 'Rehwild Süd' );
		$out = array(
			'dashboard'                    => array( 'abschussplan-hgmh', array(), null ),
			'import'                       => array( 'abschussplan-hgmh-import', array(), null ),
			'data'                         => array( 'abschussplan-hgmh-data', array(), null ),
			'data-submissions'             => array( 'abschussplan-hgmh-data', array( 'tab' => 'submissions' ), null ),
			'data-species-rotwild'         => array( 'abschussplan-hgmh-data', array( 'species' => 'Rotwild' ), null ),
			'data-species-rehwild-sued'    => array( 'abschussplan-hgmh-data', array( 'species' => 'Rehwild Süd' ), null ),
			'data-paged-2'                 => array( 'abschussplan-hgmh-data', array( 'paged' => '2' ), null ),
			'data-tab-unbekannt'           => array( 'abschussplan-hgmh-data', array( 'tab' => 'unbekannt' ), null ),
			'settings'                     => array( 'abschussplan-hgmh-settings', array(), null ),
			'settings-database'            => array( 'abschussplan-hgmh-settings', array( 'tab' => 'database' ), null ),
			'settings-logging'             => array( 'abschussplan-hgmh-settings', array( 'tab' => 'logging' ), null ),
			'settings-migrations'          => array( 'abschussplan-hgmh-settings', array( 'tab' => 'migrations' ), null ),
			'settings-tab-unbekannt'       => array( 'abschussplan-hgmh-settings', array( 'tab' => 'unbekannt' ), null ),
			'wildarten'                    => array( 'abschussplan-hgmh-wildarten', array(), null ),
			'wildarten-tab-unbekannt'      => array( 'abschussplan-hgmh-wildarten', array( 'tab' => 'unbekannt' ), null ),
		);
		foreach ( array( 'config', 'jagdbezirke' ) as $tab ) {
			$out[ "wildarten-$tab" ]                    = array( 'abschussplan-hgmh-wildarten', array( 'tab' => $tab ), null );
			$out[ "wildarten-$tab-wildart-rotwild" ]    = array( 'abschussplan-hgmh-wildarten', array( 'tab' => $tab ) + $wa, null );
			$out[ "wildarten-$tab-wildart-rehwild-sued" ] = array( 'abschussplan-hgmh-wildarten', array( 'tab' => $tab ) + $wr, null );
			$out[ "wildarten-$tab-aktiv-rotwild" ]      = array( 'abschussplan-hgmh-wildarten', array( 'tab' => $tab ), 'Rotwild' );
			$out[ "wildarten-$tab-aktiv-rehwild-sued" ] = array( 'abschussplan-hgmh-wildarten', array( 'tab' => $tab ), 'Rehwild Süd' );
		}
		return $out;
	}

	public function provide_cases(): array {
		$out = array();
		foreach ( array_keys( self::cases() ) as $case ) {
			$out[ $case ] = array( $case );
		}
		return $out;
	}

	private function fresh_state(): void {
		global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages, $wp_meta_boxes, $wp_dashboard_control_callbacks;
		$_GET = $_POST = $_REQUEST = array();
		$menu                           = array();
		$submenu                        = array();
		$admin_page_hooks               = array();
		$_registered_pages              = array();
		$_parent_pages                  = array();
		$wp_meta_boxes                  = array();
		$wp_dashboard_control_callbacks = array();
		$GLOBALS['wp_scripts']          = new WP_Scripts();
		$GLOBALS['wp_styles']           = new WP_Styles();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		do_action( 'admin_menu' );
	}

	/**
	 * Fuehrt $fn mit gesammelten PHP-Meldungen/wpdb-Fehlern/error_log aus.
	 *
	 * @return string[] Meldungen (ohne Zeilennummer, PHP-Version-neutral)
	 */
	private function collect_notices( callable $fn ): array {
		global $wpdb;
		$notices   = array();
		$log_file  = (string) tempnam( sys_get_temp_dir(), 'ahgmh-page-log' );
		$old_log   = ini_set( 'error_log', $log_file );
		$old_level = error_reporting( E_ALL );
		$old_show  = $wpdb->hide_errors();
		$wpdb->last_error = '';
		set_error_handler(
			static function ( $no, $msg, $file ) use ( &$notices ) {
				if ( ! ( error_reporting() & $no ) || 0 === strpos( $msg, 'Cannot modify header information - headers already sent' ) ) {
					return true;
				}
				// Nur PHP >= 8.1 meldet "Passing null to parameter" (strtotime(null)); unter 7.4 still. Damit die Goldens
				// auf beiden Versionen gleich sind, wird diese Meldung nicht erfasst (Befund im Report).
				if ( E_DEPRECATED === $no && false !== strpos( $msg, 'Passing null to parameter' ) ) {
					return true;
				}
				$msg  = preg_replace(
					array( '/^Undefined index: (.*)$/s', '/^Undefined offset: (-?\d+)$/', '/^Undefined variable: (\w+)$/' ),
					array( 'Undefined array key "$1"', 'Undefined array key $1', 'Undefined variable $$1' ),
					(string) $msg
				);
				$file = wp_normalize_path( (string) $file );
				$file = false !== strpos( $file, '/abschussplan-hgmh/' )
					? preg_replace( '#^.*/abschussplan-hgmh/#', '', $file )
					: str_replace( wp_normalize_path( ABSPATH ), '', $file );
				$notices[] = $msg . ' in ' . $file;
				return true;
			}
		);
		try {
			$fn();
		} finally {
			restore_error_handler();
			$wpdb->show_errors( $old_show );
			error_reporting( $old_level );
			ini_set( 'error_log', false === $old_log ? '' : $old_log );
			$log = (string) file_get_contents( $log_file );
			unlink( $log_file );
		}
		foreach ( preg_split( '/^\[[^\]\n]*\] /m', $log, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$notices[] = 'error_log: ' . preg_replace( '/ made by .*$/', '', trim( preg_replace( '/\s+/', ' ', $entry ) ) ); // Aufrufkette (Zeilen-/Testnamen) weglassen
		}
		if ( '' !== $wpdb->last_error ) {
			$notices[] = 'wpdb last_error: ' . $wpdb->last_error;
		}
		return $notices;
	}

	/** @return array{0:string,1:string[]} HTML, Meldungen */
	private function render_case( string $case ): array {
		list( $slug, $get, $wildart_option ) = self::cases()[ $case ];
		$this->fresh_state();
		if ( null !== $wildart_option ) {
			update_option( 'ahgmh_current_wildart', $wildart_option );
		}
		$_GET            = array( 'page' => $slug ) + $get;
		$_REQUEST        = $_GET;
		$GLOBALS['plugin_page'] = $slug;
		$GLOBALS['pagenow']     = 'admin.php';
		$hook = get_plugin_page_hookname( $slug, 'abschussplan-hgmh' );
		$this->assertNotEmpty( has_action( $hook ), 'Kein Callback am Seiten-Hook ' . $hook );
		set_current_screen( $hook );

		$html    = '';
		$notices = $this->collect_notices(
			function () use ( $hook, &$html ) {
				$level = ob_get_level();
				ob_start();
				try {
					do_action( $hook );
				} finally {
					while ( ob_get_level() > $level + 1 ) {
						ob_end_flush();
					}
					$html = (string) ob_get_clean();
				}
			}
		);
		// Die Dashboard-Seite zeigt die PHP-Version; fuer versionsneutrale Goldens ersetzen.
		$html = str_replace( PHP_VERSION, '<PHP_VERSION>', $html );
		return array( $html, $notices );
	}

	/**
	 * @dataProvider provide_cases
	 */
	public function test_page( string $case ) {
		list( $slug, $get, $wildart_option ) = self::cases()[ $case ];
		list( $html )                         = $this->render_case( $case );
		$head = '== Seite ' . $slug . ' GET ' . ( $get ? http_build_query( $get ) : '(keine)' )
			. ( null !== $wildart_option ? ' Option ahgmh_current_wildart=' . $wildart_option : '' ) . ' als admin';
		$this->assertGolden( 'admin-' . $case, $head . "\n" . $html . "\n" );
	}

	/** @return array{0:string,1:string,2:string,3:string[]} Widget-Titel, Widget-HTML, Control-HTML (oder Hinweis), Meldungen */
	private function render_widget(): array {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		global $wp_meta_boxes, $wp_dashboard_control_callbacks;
		$this->fresh_state();
		set_current_screen( 'dashboard' );
		$GLOBALS['pagenow'] = 'index.php';
		$title = '';
		$body  = '(Widget nicht registriert)';
		$ctrl  = '(keine Konfiguration)';

		$notices = $this->collect_notices(
			function () use ( &$title, &$body, &$ctrl ) {
				global $wp_meta_boxes, $wp_dashboard_control_callbacks;
				do_action( 'wp_dashboard_setup' );
				$found = null;
				foreach ( $wp_meta_boxes['dashboard'] ?? array() as $context => $priorities ) {
					foreach ( $priorities as $priority => $boxes ) {
						if ( isset( $boxes['ahgmh_dashboard_widget'] ) && $boxes['ahgmh_dashboard_widget'] ) {
							$found = $boxes['ahgmh_dashboard_widget'];
							$title = $context . '/' . $priority . ': ' . $found['title'];
						}
					}
				}
				if ( $found ) {
					ob_start();
					call_user_func( $found['callback'], null, $found );
					$body = ob_get_clean();
					if ( ! empty( $wp_dashboard_control_callbacks['ahgmh_dashboard_widget'] ) ) {
						ob_start();
						call_user_func( $wp_dashboard_control_callbacks['ahgmh_dashboard_widget'] );
						$ctrl = ob_get_clean();
					}
				}
			}
		);
		return array( $title, $body, $ctrl, $notices );
	}

	public function test_dashboard_widget() {
		list( $title, $body, $ctrl ) = $this->render_widget();
		$this->assertGolden(
			'admin-dashboard-widget',
			"== Widget ahgmh_dashboard_widget (Kontext/Prioritaet: Titel)\n" . $title . "\n== Widget-Inhalt\n" . $body . "\n== Konfiguration\n" . $ctrl . "\n"
		);
	}

	public function test_dashboard_widget_ohne_recht() {
		global $wp_meta_boxes;
		$this->fresh_state();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'obmann_rot' ) );
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );
		$wp_meta_boxes = array();
		do_action( 'wp_dashboard_setup' );
		$ids = array();
		foreach ( $wp_meta_boxes['dashboard'] ?? array() as $context => $priorities ) {
			foreach ( $priorities as $boxes ) {
				foreach ( $boxes as $id => $box ) {
					if ( $box && 0 === strpos( (string) $id, 'ahgmh_' ) ) {
						$ids[] = $id;
					}
				}
			}
		}
		$this->assertGolden( 'admin-dashboard-widget-ohne-recht', "Plugin-Widgets fuer obmann_rot (ohne manage_options): " . ( $ids ? implode( ',', $ids ) : '(keine)' ) . "\n" );
	}

	/** PHP-Meldungen und wpdb-Fehler beim Rendern, getrennt vom HTML (Produktion: display_errors aus). */
	public function test_php_notices() {
		$lines = array();
		foreach ( array_keys( self::cases() ) as $case ) {
			list( , $notices ) = $this->render_case( $case );
			foreach ( array_count_values( $notices ) as $msg => $n ) {
				$lines[] = sprintf( '%s: %s (%dx)', $case, $msg, $n );
			}
		}
		list( , , , $notices ) = $this->render_widget();
		foreach ( array_count_values( $notices ) as $msg => $n ) {
			$lines[] = sprintf( 'dashboard-widget: %s (%dx)', $msg, $n );
		}
		sort( $lines, SORT_STRING );
		$this->assertGolden( 'admin-php-notices', implode( "\n", $lines ) . "\n" );
	}
}
