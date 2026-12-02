<?php
/**
 * Referenz der Daten-Lesemethoden (Zaehlungen, Limits, Zusammenfassung) und der Berechtigungen.
 *
 * Aufgerufen wird ueber die Objekte, die die Methoden heute besitzen (abschussplan_hgmh()->database,
 * AHGMH_Permissions_Service::…); so bleiben die Goldens gueltig, wenn die Methoden spaeter in Repositories
 * wandern und nur noch als Fassade erreichbar sind.
 *
 * Rueckgabewerte sind die Goldens (stabile JSON-Kodierung, Reihenfolge wie vom Plugin geliefert). PHP-Meldungen
 * und wpdb-Fehler (R10/R11) stehen in einem eigenen Notices-Golden (data-reads-notices), nie in den Wert-Goldens.
 *
 * Befund: count_submissions_last_month(), count_submissions_this_month_by_status() und get_status_counts_by_species()
 * lesen die Spalten created_at bzw. game_species, die in hgmh_submissions_v2 nicht existieren: wpdb-Fehler,
 * Ergebnis 0 bzw. leeres Array (siehe Notices-Golden). Erfasst, nicht behoben.
 */
class DataReadsTest extends AHGMH_TestCase {

	private const WILDARTEN     = array( 'Rotwild', 'Damwild', 'Rehwild Süd' );
	private const MELDEGRUPPEN  = array( 'Nord', 'Süd', 'Nord (alt)', 'Ost', 'West', 'Höhenzug', 'Talgrund' );
	private const JAGDBEZIRKE   = array( 'Eichenhain', 'Bärental', 'Alte Mühle' );

	/** @var string[] */
	private static $notices = array();

	private function db(): AHGMH_Database_Handler {
		return abschussplan_hgmh()->database;
	}

	/** Kategorien einer Wildart (Option) plus eine unbekannte. */
	private function categories( string $wildart ): array {
		$cats = (array) get_option( 'ahgmh_categories_' . sanitize_key( $wildart ), array() );
		$cats[] = 'Unbekannte Kategorie';
		return $cats;
	}

	/** Meldegruppen, die zur Wildart gehoeren, plus leer, plus eine fremde und eine unbekannte. */
	private function meldegruppen_for( string $wildart ): array {
		$own = (array) ( get_option( 'ahgmh_wildart_meldegruppen', array() )[ $wildart ] ?? array() );
		$foreign = 'Rotwild' === $wildart ? 'Ost' : 'Nord';
		return array_merge( array( '' ), $own, array( $foreign, 'Unbekannt' ) );
	}

	/**
	 * Ordnet assoziative Arrays nach Schluessel (Listen bleiben). Mehrere Plugin-Abfragen haben kein ORDER BY
	 * (GROUP BY in get_category_counts() / count-Abfragen, get_meldegruppen_limits(), get_meldegruppen_allow_exceeding()
	 * und darauf aufbauende get_public_summary_data()): die Schluesselreihenfolge haengt von der physischen Zeilenfolge
	 * und damit von den vorher gelaufenen Tests ab. Die Goldens sind deshalb reihenfolgeunabhaengig serialisiert.
	 *
	 * @param mixed $v
	 * @return mixed
	 */
	private static function canonical( $v ) {
		if ( is_object( $v ) ) {
			$v = (array) $v;
		}
		if ( ! is_array( $v ) ) {
			return $v;
		}
		foreach ( $v as $k => $item ) {
			$v[ $k ] = self::canonical( $item );
		}
		if ( array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
			ksort( $v, SORT_STRING );
		}
		return $v;
	}

	/**
	 * Fuehrt $fn aus, sammelt Meldungen unter $label und liefert den Wert als JSON-Zeile.
	 */
	private function rec( string $label, callable $fn ): string {
		global $wpdb;
		$notices   = array();
		$log_file  = (string) tempnam( sys_get_temp_dir(), 'ahgmh-reads-log' );
		$old_log   = ini_set( 'error_log', $log_file );
		$old_level = error_reporting( E_ALL );
		$old_show  = $wpdb->hide_errors();
		$old_sup   = $wpdb->suppress_errors( true );
		$wpdb->last_error = '';
		set_error_handler(
			static function ( $no, $msg, $file ) use ( &$notices ) {
				if ( ! ( error_reporting() & $no ) ) {
					return true;
				}
				if ( E_DEPRECATED === $no && false !== strpos( $msg, 'Passing null to parameter' ) ) {
					return true; // nur PHP >= 8.1
				}
				$msg = preg_replace(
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
		$value = null;
		try {
			$value = $fn();
		} finally {
			restore_error_handler();
			if ( '' !== $wpdb->last_error ) {
				$notices[] = 'wpdb last_error: ' . $wpdb->last_error;
			}
			$wpdb->suppress_errors( $old_sup );
			$wpdb->show_errors( $old_show );
			error_reporting( $old_level );
			ini_set( 'error_log', false === $old_log ? '' : $old_log );
			$log = (string) file_get_contents( $log_file );
			unlink( $log_file );
		}
		foreach ( preg_split( '/^\[[^\]\n]*\] /m', $log, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$notices[] = 'error_log: ' . preg_replace( '/ made by .*$/', '', trim( preg_replace( '/\s+/', ' ', $entry ) ) );
		}
		foreach ( $notices as $n ) {
			self::$notices[] = $label . ' :: ' . $n;
		}
		return $label . ' => ' . json_encode( self::canonical( $value ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ) . "\n";
	}

	/** Wert-Golden und (eigenes) Notices-Golden zu einem Test; leert die gesammelten Meldungen. */
	private function finish( string $name, string $out ): void {
		$notices       = self::$notices;
		self::$notices = array();
		$this->assertGolden( $name, $out );
		$this->assertGolden( $name . '-notices', $notices ? implode( "\n", array_unique( $notices ) ) . "\n" : "(keine)\n" );
	}

	// ------------------------------------------------------------------------------------------------
	// Zaehlungen
	// ------------------------------------------------------------------------------------------------

	public function test_category_counts() {
		$out = '';
		$out .= $this->rec( 'get_category_counts()', function () { return $this->db()->get_category_counts(); } );
		foreach ( self::WILDARTEN as $w ) {
			$out .= $this->rec( "get_category_counts('$w')", function () use ( $w ) { return $this->db()->get_category_counts( $w ); } );
			foreach ( $this->meldegruppen_for( $w ) as $m ) {
				if ( '' === $m ) {
					continue;
				}
				$out .= $this->rec( "get_category_counts('$w','$m')", function () use ( $w, $m ) { return $this->db()->get_category_counts( $w, $m ); } );
			}
			foreach ( self::JAGDBEZIRKE as $j ) {
				$out .= $this->rec( "get_category_counts('$w','','$j')", function () use ( $w, $j ) { return $this->db()->get_category_counts( $w, '', $j ); } );
			}
		}
		foreach ( self::MELDEGRUPPEN as $m ) {
			$out .= $this->rec( "get_category_counts('','$m')", function () use ( $m ) { return $this->db()->get_category_counts( '', $m ); } );
		}
		foreach ( self::JAGDBEZIRKE as $j ) {
			$out .= $this->rec( "get_category_counts('','','$j')", function () use ( $j ) { return $this->db()->get_category_counts( '', '', $j ); } );
		}
		$out .= $this->rec( "get_category_counts('Rotwild','Nord','Eichenhain')", function () { return $this->db()->get_category_counts( 'Rotwild', 'Nord', 'Eichenhain' ); } );
		$out .= $this->rec( "get_category_counts('Unbekannt')", function () { return $this->db()->get_category_counts( 'Unbekannt' ); } );
		$this->finish( 'data-reads-category-counts', $out );
	}

	public function test_species_category_counts() {
		$out = '';
		foreach ( self::WILDARTEN as $w ) {
			foreach ( $this->categories( $w ) as $c ) {
				$out .= $this->rec( "count_submissions_by_species_category('$w','$c')", function () use ( $w, $c ) { return $this->db()->count_submissions_by_species_category( $w, $c ); } );
				foreach ( $this->meldegruppen_for( $w ) as $m ) {
					if ( '' === $m ) {
						continue;
					}
					$out .= $this->rec( "count_submissions_by_species_category_meldegruppe('$w','$c','$m')", function () use ( $w, $c, $m ) { return $this->db()->count_submissions_by_species_category_meldegruppe( $w, $c, $m ); } );
				}
			}
		}
		$this->finish( 'data-reads-species-category-counts', $out );
	}

	public function test_status_counts() {
		$out  = $this->rec( 'get_status_counts_by_species()', function () { return $this->db()->get_status_counts_by_species(); } );
		$out .= $this->rec( 'count_submissions_this_month_by_status()', function () { return $this->db()->count_submissions_this_month_by_status(); } );
		$out .= $this->rec( 'count_submissions_this_month()', function () { return $this->db()->count_submissions_this_month(); } );
		$out .= $this->rec( 'count_submissions_last_month()', function () { return $this->db()->count_submissions_last_month(); } );
		$out .= $this->rec( 'count_submissions()', function () { return $this->db()->count_submissions(); } );
		$out .= $this->rec( 'count_submissions(true)', function () { return $this->db()->count_submissions( true ); } );
		foreach ( self::WILDARTEN as $w ) {
			$out .= $this->rec( "check_wildart_has_submissions('$w')", function () use ( $w ) { return $this->db()->check_wildart_has_submissions( $w ); } );
		}
		$this->finish( 'data-reads-status-counts', $out );
	}

	// ------------------------------------------------------------------------------------------------
	// Limits
	// ------------------------------------------------------------------------------------------------

	public function test_limits() {
		$out = '';
		foreach ( self::WILDARTEN as $w ) {
			$out .= $this->rec( "get_wildart_limit_mode('$w')", function () use ( $w ) { return $this->db()->get_wildart_limit_mode( $w ); } );
			$out .= $this->rec( "get_meldegruppen_limits('$w')", function () use ( $w ) { return $this->db()->get_meldegruppen_limits( $w ); } );
			$out .= $this->rec( "get_meldegruppen_allow_exceeding('$w')", function () use ( $w ) { return $this->db()->get_meldegruppen_allow_exceeding( $w ); } );
			foreach ( $this->meldegruppen_for( $w ) as $m ) {
				if ( '' === $m ) {
					continue;
				}
				$out .= $this->rec( "get_meldegruppen_limits('$w','$m')", function () use ( $w, $m ) { return $this->db()->get_meldegruppen_limits( $w, $m ); } );
				$out .= $this->rec( "meldegruppe_has_custom_limits('$w','$m')", function () use ( $w, $m ) { return $this->db()->meldegruppe_has_custom_limits( $w, $m ); } );
			}
			foreach ( $this->categories( $w ) as $c ) {
				$out .= $this->rec( "get_hegegemeinschaft_limit('$w','$c')", function () use ( $w, $c ) { return $this->db()->get_hegegemeinschaft_limit( $w, $c ); } );
				foreach ( $this->meldegruppen_for( $w ) as $m ) {
					$out .= $this->rec( "get_applicable_limit('$w','$m','$c')", function () use ( $w, $m, $c ) { return $this->db()->get_applicable_limit( $w, $m, $c ); } );
					$out .= $this->rec( "get_applicable_limits('$w','$m','$c')", function () use ( $w, $m, $c ) { return $this->db()->get_applicable_limits( $w, $m, $c ); } );
				}
			}
		}
		$out .= $this->rec( "get_wildart_limit_mode('Unbekannt')", function () { return $this->db()->get_wildart_limit_mode( 'Unbekannt' ); } );
		$out .= $this->rec( "get_applicable_limit('','','')", function () { return $this->db()->get_applicable_limit( '', '', '' ); } );
		$this->finish( 'data-reads-limits', $out );
	}

	public function test_public_summary_data() {
		$out  = $this->rec( "get_public_summary_data()", function () { return $this->db()->get_public_summary_data(); } );
		foreach ( self::WILDARTEN as $w ) {
			$out .= $this->rec( "get_public_summary_data('$w')", function () use ( $w ) { return $this->db()->get_public_summary_data( $w ); } );
			foreach ( $this->meldegruppen_for( $w ) as $m ) {
				if ( '' === $m ) {
					continue;
				}
				$out .= $this->rec( "get_public_summary_data('$w','$m')", function () use ( $w, $m ) { return $this->db()->get_public_summary_data( $w, $m ); } );
			}
			foreach ( self::JAGDBEZIRKE as $j ) {
				$out .= $this->rec( "get_public_summary_data('$w','$j')", function () use ( $w, $j ) { return $this->db()->get_public_summary_data( $w, $j ); } );
			}
		}
		foreach ( array_merge( self::MELDEGRUPPEN, self::JAGDBEZIRKE ) as $m ) {
			$out .= $this->rec( "get_public_summary_data('','$m')", function () use ( $m ) { return $this->db()->get_public_summary_data( '', $m ); } );
		}
		$this->finish( 'data-reads-public-summary', $out );
	}

	public function test_status_badge_fallback() {
		$out = '';
		foreach ( array( 0, 79, 80, 95, 110 ) as $percent ) {
			$out .= $this->rec( "ahgmh_get_status_badge_fallback($percent,100)", function () use ( $percent ) { return ahgmh_get_status_badge_fallback( $percent, 100 ); } );
		}
		$out .= $this->rec( 'ahgmh_get_status_badge_fallback(5,0)', function () { return ahgmh_get_status_badge_fallback( 5, 0 ); } );
		$out .= $this->rec( 'ahgmh_get_status_badge_fallback(0,0)', function () { return ahgmh_get_status_badge_fallback( 0, 0 ); } );
		$out .= $this->rec( 'ahgmh_get_status_badge_fallback(1,3)', function () { return ahgmh_get_status_badge_fallback( 1, 3 ); } );
		foreach ( array( array( 0, 5 ), array( 4, 5 ), array( 5, 5 ), array( 6, 5 ), array( 3, 0 ) ) as $p ) {
			$out .= $this->rec( "get_status_badge($p[0],$p[1])", function () use ( $p ) { return $this->db()->get_status_badge( $p[0], $p[1] ); } );
		}
		$this->finish( 'data-reads-status-badge', $out );
	}

	// ------------------------------------------------------------------------------------------------
	// Berechtigungen
	// ------------------------------------------------------------------------------------------------

	public function test_permissions() {
		$out = '';
		$old = get_current_user_id();
		$keys = array_merge( array_keys( AHGMH_Test_Fixtures::USERS ), array( 'anonym' ) );
		foreach ( $keys as $key ) {
			$uid = AHGMH_Test_Fixtures::user_id( $key );
			wp_set_current_user( $uid );
			$out .= "== $key ($uid)\n";
			$out .= $this->rec( 'is_vorstand', function () use ( $uid ) { return AHGMH_Permissions_Service::is_vorstand( $uid ); } );
			$out .= $this->rec( 'get_user_wildarten', function () use ( $uid ) { return AHGMH_Permissions_Service::get_user_wildarten( $uid ); } );
			$out .= $this->rec( 'get_user_assignments', function () use ( $uid ) { return AHGMH_Permissions_Service::get_user_assignments( $uid ); } );
			foreach ( self::WILDARTEN as $w ) {
				$out .= $this->rec( "get_user_meldegruppe('$w')", function () use ( $uid, $w ) { return AHGMH_Permissions_Service::get_user_meldegruppe( $uid, $w ); } );
				$out .= $this->rec( "is_obmann_for_wildart('$w')", function () use ( $uid, $w ) { return AHGMH_Permissions_Service::is_obmann_for_wildart( $uid, $w ); } );
				foreach ( $this->meldegruppen_for( $w ) as $m ) {
					if ( '' === $m ) {
						continue;
					}
					$out .= $this->rec( "user_can_access_meldegruppe('$w','$m')", function () use ( $uid, $w, $m ) { return AHGMH_Permissions_Service::user_can_access_meldegruppe( $uid, $w, $m ); } );
				}
			}
			foreach ( array( 'abschuss_summary', 'abschuss_form', 'abschuss_table', 'abschuss_admin', 'abschuss_limits', 'unbekannt' ) as $sc ) {
				$out .= $this->rec( "can_access_shortcode('$sc')", function () use ( $sc ) { return AHGMH_Permissions_Service::can_access_shortcode( $sc ); } );
				foreach ( self::WILDARTEN as $w ) {
					if ( in_array( $sc, array( 'abschuss_form', 'abschuss_table' ), true ) ) {
						$out .= $this->rec( "can_access_shortcode('$sc',species=$w)", function () use ( $sc, $w ) { return AHGMH_Permissions_Service::can_access_shortcode( $sc, array( 'species' => $w ) ); } );
					}
				}
			}
			foreach ( self::WILDARTEN as $w ) {
				foreach ( $this->meldegruppen_for( $w ) as $m ) {
					if ( '' === $m ) {
						continue;
					}
					$out .= $this->rec( "get_users_by_meldegruppe('$w','$m')", function () use ( $w, $m ) { return AHGMH_Permissions_Service::get_users_by_meldegruppe( $w, $m ); } );
				}
			}
		}
		wp_set_current_user( $old );
		$this->finish( 'data-reads-permissions', $out );
	}

	/**
	 * Alte Meta-Schluessel-Formate (legacy 1-4): Die Lese-Methoden des Permissions-Service kennen nur den kanonischen
	 * Schluessel (siehe test_permissions: legacy-Benutzer ohne Zuweisung); assign/remove raeumen alle Varianten auf.
	 * Je Benutzer: Meta vorher, remove_user_assignment mit der Schreibweise der Zuweisung und mit der kanonischen,
	 * Meta nachher; danach assign_user_to_meldegruppe auf einen frischen Benutzerstand.
	 */
	public function test_legacy_meta_formats() {
		global $wpdb;
		$dump = static function ( int $uid ) use ( $wpdb ): string {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE 'ahgmh\\_assigned\\_meldegruppe\\_%%' ORDER BY meta_key", $uid ), ARRAY_N );
			return json_encode( $rows, JSON_UNESCAPED_UNICODE );
		};
		$cases = array(
			'obmann_legacy1' => array( '_rotwild', 'Rotwild' ),
			'obmann_legacy2' => array( 'Rehwild Süd', 'Rehwild Süd' ),
			'obmann_legacy3' => array( 'damwild', 'Damwild' ),
			'obmann_legacy4' => array( '_rotwild', 'Rotwild' ),
		);
		$old = get_current_user_id();
		$out = '';
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		foreach ( $cases as $key => $c ) {
			$uid = AHGMH_Test_Fixtures::user_id( $key );
			$out .= "== $key ($uid) assigned for '{$c[1]}' meta: " . $dump( $uid ) . "\n";
			$out .= $this->rec( "get_user_meldegruppe('{$c[1]}')", function () use ( $uid, $c ) { return AHGMH_Permissions_Service::get_user_meldegruppe( $uid, $c[1] ); } );
			$out .= $this->rec( "remove_user_assignment('{$c[1]}') [kanonisch, Legacy-Schluessel bleibt?]", function () use ( $uid, $c ) { return AHGMH_Permissions_Service::remove_user_assignment( $uid, $c[1] ); } );
			$out .= '   meta nach kanonischem Entfernen: ' . $dump( $uid ) . "\n";
			$out .= $this->rec( "remove_user_assignment('{$c[0]}') [Schreibweise der Zuweisung]", function () use ( $uid, $c ) { return AHGMH_Permissions_Service::remove_user_assignment( $uid, $c[0] ); } );
			$out .= '   meta nach Entfernen: ' . $dump( $uid ) . "\n";
		}
		// assign raeumt Varianten auf und legt den kanonischen Schluessel an (frisch gesaeten Stand herstellen).
		AHGMH_Test_Fixtures::seed();
		foreach ( $cases as $key => $c ) {
			$uid = AHGMH_Test_Fixtures::user_id( $key );
			$out .= $this->rec( "assign_user_to_meldegruppe($key,'{$c[0]}','Nord')", function () use ( $uid, $c ) { $r = AHGMH_Permissions_Service::assign_user_to_meldegruppe( $uid, $c[0], 'Nord' ); return is_int( $r ) && $r > 0 ? 'meta_id>0' : $r; } );
			$out .= '   meta: ' . $dump( $uid ) . "\n";
		}
		wp_set_current_user( $old );
		$this->finish( 'data-reads-legacy-meta', $out );
	}

	// ------------------------------------------------------------------------------------------------
	// Relative Daten (Uhr eingefroren: 2026-12-01 10:00:00)
	// ------------------------------------------------------------------------------------------------

	public function test_dashboard_counts_relative_to_today() {
		global $wpdb;
		$table = $this->db()->get_table_name();

		// Fixtures im laufenden Monat (Dezember 2026) und im Vormonat (November): aus den Fixtures gerechnet.
		$fixtures_this = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE DATE_FORMAT(submitted_at, '%Y-%m') = '2026-12'" );
		$this->assertSame( 0, $fixtures_this );
		$this->assertSame( 0, $this->db()->count_submissions_this_month() );

		// Hinweis: Statt neue Zeilen einzufuegen werden vier Fixture-Meldungen umdatiert. INSERTs erhoehen den
		// AUTO_INCREMENT-Zaehler auch nach dem Rollback und wuerden die Meldungs-IDs der spaeteren Test-Goldens
		// (z. B. REST-POST) verschieben. Fuer die Zaehlung ist beides gleichwertig.
		$now = current_time( 'mysql' );
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $table ORDER BY id LIMIT 4" ) );
		$this->assertCount( 4, $ids, 'Mindestens vier Fixture-Meldungen erwartet' );
		foreach ( array_slice( $ids, 0, 3 ) as $id ) {
			$wpdb->update( $table, array( 'submitted_at' => $now ), array( 'id' => $id ) );
		}
		$wpdb->update( $table, array( 'submitted_at' => '2026-11-15 12:00:00' ), array( 'id' => $ids[3] ) );

		$this->assertSame( 3 + $fixtures_this, $this->db()->count_submissions_this_month() );

		// Befund: count_submissions_last_month() liest die nicht vorhandene Spalte created_at: wpdb-Fehler, Ergebnis 0
		// (obwohl im November Meldungen liegen). Aktuelles Verhalten festgehalten.
		$old_sup = $wpdb->suppress_errors( true );
		try {
			$last       = $this->db()->count_submissions_last_month();
			$last_error = (string) $wpdb->last_error;
		} finally {
			$wpdb->suppress_errors( $old_sup );
		}
		$this->assertSame( 0, $last );
		$this->assertStringContainsString( 'created_at', $last_error );
		$november = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE DATE_FORMAT(submitted_at, '%Y-%m') = '2026-11'" );
		$this->assertGreaterThan( 0, $november );
	}
}
