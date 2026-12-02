<?php
/**
 * Lese-Pruefung nach einem Plugin-Update (bin/test-upgrade.sh), per `wp eval-file` ohne --user.
 *
 * Gibt auf STDOUT aus (alles durch AHGMH_Test_Normalizer::normalize, Ruling R3):
 *   1. AHGMH_Test_Fixtures::dump_state() (Tabellen wp_hgmh_*, Optionen ahgmh_/hgmh_/abschuss_, User-Meta ahgmh_/hgmh_),
 *   2. die Tabellen von 2.5.1 (wp_ahgmh_*), die dump_state() nicht erfasst,
 *   3. das Schema aller Plugin-Tabellen (wp_hgmh_* und wp_ahgmh_*, ohne AUTO_INCREMENT-Zaehler),
 *   4. [abschuss_summary species="Rotwild"] als anonym und [abschuss_table] als admin (HTML),
 *   5. die Lese-Methoden aus Task 9 (Zaehlungen, Limits, Zusammenfassung, Berechtigungen) als "Aufruf => JSON".
 * PHP-Meldungen und wpdb-Fehler (R10/R11) stehen NICHT darin, sondern als "Aufruf :: Meldung" in der Datei aus
 * der Umgebungsvariablen AHGMH_UPGRADE_NOTICES (sonst STDERR); Pfade ab Plugin-Ordner, ohne Zeilennummern,
 * wpdb-Fehler ohne Aufrufkette ("made by ...").
 *
 * Aufgerufen wird ueber die heutigen Objekte (abschussplan_hgmh()->database, AHGMH_Permissions_Service::), wie in
 * DataReadsTest; Assoziative Arrays werden nach Schluessel sortiert serialisiert (GROUP BY ohne ORDER BY).
 * Namen von Wildarten, Meldegruppen, Kategorien, Jagdbezirken und Benutzern entsprechen tests/upgrade/seed-2.5.1.php
 * (fest, damit die Aufrufliste nicht vom gelesenen Zustand abhaengt), ergaenzt um unbekannte Werte.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/phpunit/includes/class-normalizer.php';
require_once dirname( __DIR__ ) . '/phpunit/includes/class-fixtures.php';

final class AHGMH_Upgrade_Read_Check {

	const KATEGORIEN = array(
		'Rotwild'     => array( 'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)', 'Hirschkalb (AK 0)', 'Schmalspießer (AK1)', 'Junger Hirsch (AK 2)', 'Mittelalter Hirsch (AK 3)', 'Alter Hirsch (AK 4)' ),
		// "Hirschkalb (AK 0)" ist bei Damwild nicht konfiguriert, hat aber eine Meldung.
		'Damwild'     => array( 'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)', 'Schmalspießer (AK1)', 'Schaufler (AK 2)', 'Hirschkalb (AK 0)' ),
		'Rehwild Süd' => array( 'Rehkitz', 'Schmalreh', 'Bock & Jährling' ),
	);

	const MELDEGRUPPEN = array(
		'Rotwild'     => array( 'Nord', 'Süd', 'Nord (alt)' ),
		'Damwild'     => array( 'Ost', 'West' ),
		'Rehwild Süd' => array( 'Höhenzug', 'Talgrund' ),
	);

	const JAGDBEZIRKE = array( 'Eichenhain', 'Bärental', 'Alte Mühle', 'Hirschgrund', 'Jagdbezirk 1', 'Jagdbezirk 2' );

	const BENUTZER = array( 'admin', 'obmann_rot', 'obmann_dam', 'obmann_sued', 'obmann_reh', 'obmann_alt', 'besucher', 'anonym' );

	/** @var string[] */
	private $notices = array();

	public function run(): void {
		$out  = "== Zustand (dump_state)\n" . AHGMH_Test_Fixtures::dump_state();
		$out .= $this->legacy_tables();
		$out .= "== Schema\n" . $this->schema();
		$out .= $this->shortcodes();
		$out .= $this->counts();
		$out .= $this->limits();
		$out .= $this->summary();
		$out .= $this->permissions();

		$notices = $this->notices ? implode( "\n", array_unique( $this->notices ) ) . "\n" : "(keine)\n";
		$file    = getenv( 'AHGMH_UPGRADE_NOTICES' );
		if ( $file ) {
			file_put_contents( $file, AHGMH_Test_Normalizer::normalize( $notices ) );
		} else {
			fwrite( STDERR, AHGMH_Test_Normalizer::normalize( $notices ) );
		}
		echo AHGMH_Test_Normalizer::normalize( $out ); // phpcs:ignore
	}

	// ---------------------------------------------------------------------------------------------
	// Abschnitte
	// ---------------------------------------------------------------------------------------------

	/** Zeilen aller Tabellen {prefix}ahgmh_* (Format wie dump_state). */
	private function legacy_tables(): string {
		global $wpdb;
		$out = "== Tabellen von 2.5.1 (ahgmh_*)\n";
		foreach ( $this->tables( 'ahgmh_' ) as $table ) {
			$rows = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id", ARRAY_A ); // phpcs:ignore
			$out .= '-- ' . substr( $table, strlen( $wpdb->prefix ) ) . ': ' . count( $rows ) . " Zeilen\n";
			foreach ( $rows as $row ) {
				foreach ( $row as $key => $value ) {
					$row[ $key ] = null === $value ? null : (string) $value;
				}
				$out .= json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
			}
		}
		return $out;
	}

	private function schema(): string {
		global $wpdb;
		$out = AHGMH_Test_Fixtures::dump_schema();
		foreach ( $this->tables( 'ahgmh_' ) as $table ) {
			$row  = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore
			$out .= preg_replace( '/ AUTO_INCREMENT=\d+/', '', $row[1] ) . ";\n\n";
		}
		return $out;
	}

	private function shortcodes(): string {
		$out   = '';
		$cases = array(
			array( '[abschuss_summary species="Rotwild"]', 'anonym' ),
			array( '[abschuss_table]', 'admin' ),
		);
		foreach ( $cases as $case ) {
			list( $code, $user ) = $case;
			$_GET = $_POST = $_REQUEST = array(); // phpcs:ignore
			wp_set_current_user( $this->uid( $user ) );
			$html = $this->capture(
				$code . ' als ' . $user,
				static function () use ( $code ) {
					return do_shortcode( $code );
				}
			);
			$out .= '== ' . $code . ' als ' . $user . "\n" . ( is_string( $html ) ? $html : $this->encode( $html ) ) . "\n";
		}
		wp_set_current_user( 0 );
		return $out;
	}

	private function counts(): string {
		$db  = $this->db();
		$out = "== Zaehlungen\n";
		$out .= $this->rec( 'get_category_counts()', function () use ( $db ) { return $db->get_category_counts(); } );
		foreach ( self::KATEGORIEN as $w => $kategorien ) {
			$out .= $this->rec( "get_category_counts('$w')", function () use ( $db, $w ) { return $db->get_category_counts( $w ); } );
			foreach ( $this->meldegruppen( $w ) as $m ) {
				$out .= $this->rec( "get_category_counts('$w','$m')", function () use ( $db, $w, $m ) { return $db->get_category_counts( $w, $m ); } );
			}
			foreach ( self::JAGDBEZIRKE as $j ) {
				$out .= $this->rec( "get_category_counts('$w','','$j')", function () use ( $db, $w, $j ) { return $db->get_category_counts( $w, '', $j ); } );
			}
		}
		foreach ( self::JAGDBEZIRKE as $j ) {
			$out .= $this->rec( "get_category_counts('','','$j')", function () use ( $db, $j ) { return $db->get_category_counts( '', '', $j ); } );
		}
		$out .= $this->rec( "get_category_counts('Wildschwein')", function () use ( $db ) { return $db->get_category_counts( 'Wildschwein' ); } );

		foreach ( self::KATEGORIEN as $w => $kategorien ) {
			foreach ( $kategorien as $c ) {
				$out .= $this->rec( "count_submissions_by_species_category('$w','$c')", function () use ( $db, $w, $c ) { return $db->count_submissions_by_species_category( $w, $c ); } );
				foreach ( self::MELDEGRUPPEN[ $w ] as $m ) {
					$out .= $this->rec( "count_submissions_by_species_category_meldegruppe('$w','$c','$m')", function () use ( $db, $w, $c, $m ) { return $db->count_submissions_by_species_category_meldegruppe( $w, $c, $m ); } );
				}
			}
		}

		$out .= $this->rec( 'count_submissions()', function () use ( $db ) { return $db->count_submissions(); } );
		$out .= $this->rec( 'count_submissions(true)', function () use ( $db ) { return $db->count_submissions( true ); } );
		$out .= $this->rec( 'count_submissions_this_month()', function () use ( $db ) { return $db->count_submissions_this_month(); } );
		$out .= $this->rec( 'count_submissions_last_month()', function () use ( $db ) { return $db->count_submissions_last_month(); } );
		$out .= $this->rec( 'count_submissions_this_month_by_status()', function () use ( $db ) { return $db->count_submissions_this_month_by_status(); } );
		$out .= $this->rec( 'get_status_counts_by_species()', function () use ( $db ) { return $db->get_status_counts_by_species(); } );
		foreach ( array_keys( self::KATEGORIEN ) as $w ) {
			$out .= $this->rec( "check_wildart_has_submissions('$w')", function () use ( $db, $w ) { return $db->check_wildart_has_submissions( $w ); } );
		}
		return $out;
	}

	private function limits(): string {
		$db  = $this->db();
		$out = "== Limits\n";
		foreach ( self::KATEGORIEN as $w => $kategorien ) {
			$out .= $this->rec( "get_wildart_limit_mode('$w')", function () use ( $db, $w ) { return $db->get_wildart_limit_mode( $w ); } );
			$out .= $this->rec( "get_meldegruppen_limits('$w')", function () use ( $db, $w ) { return $db->get_meldegruppen_limits( $w ); } );
			$out .= $this->rec( "get_meldegruppen_allow_exceeding('$w')", function () use ( $db, $w ) { return $db->get_meldegruppen_allow_exceeding( $w ); } );
			foreach ( self::MELDEGRUPPEN[ $w ] as $m ) {
				$out .= $this->rec( "get_meldegruppen_limits('$w','$m')", function () use ( $db, $w, $m ) { return $db->get_meldegruppen_limits( $w, $m ); } );
				$out .= $this->rec( "meldegruppe_has_custom_limits('$w','$m')", function () use ( $db, $w, $m ) { return $db->meldegruppe_has_custom_limits( $w, $m ); } );
			}
			foreach ( $kategorien as $c ) {
				$out .= $this->rec( "get_hegegemeinschaft_limit('$w','$c')", function () use ( $db, $w, $c ) { return $db->get_hegegemeinschaft_limit( $w, $c ); } );
				foreach ( array_merge( array( '' ), self::MELDEGRUPPEN[ $w ] ) as $m ) {
					$out .= $this->rec( "get_applicable_limit('$w','$m','$c')", function () use ( $db, $w, $m, $c ) { return $db->get_applicable_limit( $w, $m, $c ); } );
					$out .= $this->rec( "get_applicable_limits('$w','$m','$c')", function () use ( $db, $w, $m, $c ) { return $db->get_applicable_limits( $w, $m, $c ); } );
				}
			}
		}
		return $out;
	}

	private function summary(): string {
		$db  = $this->db();
		$out = "== Zusammenfassung\n";
		$out .= $this->rec( 'get_public_summary_data()', function () use ( $db ) { return $db->get_public_summary_data(); } );
		foreach ( array_keys( self::KATEGORIEN ) as $w ) {
			$out .= $this->rec( "get_public_summary_data('$w')", function () use ( $db, $w ) { return $db->get_public_summary_data( $w ); } );
			foreach ( array_merge( self::MELDEGRUPPEN[ $w ], self::JAGDBEZIRKE ) as $m ) {
				$out .= $this->rec( "get_public_summary_data('$w','$m')", function () use ( $db, $w, $m ) { return $db->get_public_summary_data( $w, $m ); } );
			}
		}
		return $out;
	}

	private function permissions(): string {
		$out = "== Berechtigungen\n";
		foreach ( self::BENUTZER as $key ) {
			$uid = $this->uid( $key );
			wp_set_current_user( $uid );
			$out .= "-- $key ($uid)\n";
			$out .= $this->rec( 'is_vorstand', function () use ( $uid ) { return AHGMH_Permissions_Service::is_vorstand( $uid ); } );
			$out .= $this->rec( 'get_user_wildarten', function () use ( $uid ) { return AHGMH_Permissions_Service::get_user_wildarten( $uid ); } );
			$out .= $this->rec( 'get_user_assignments', function () use ( $uid ) { return AHGMH_Permissions_Service::get_user_assignments( $uid ); } );
			foreach ( array_keys( self::KATEGORIEN ) as $w ) {
				$out .= $this->rec( "get_user_meldegruppe('$w')", function () use ( $uid, $w ) { return AHGMH_Permissions_Service::get_user_meldegruppe( $uid, $w ); } );
				$out .= $this->rec( "is_obmann_for_wildart('$w')", function () use ( $uid, $w ) { return AHGMH_Permissions_Service::is_obmann_for_wildart( $uid, $w ); } );
			}
			foreach ( array( 'abschuss_form', 'abschuss_table' ) as $sc ) {
				$out .= $this->rec( "can_access_shortcode('$sc')", function () use ( $sc ) { return AHGMH_Permissions_Service::can_access_shortcode( $sc ); } );
			}
		}
		wp_set_current_user( $this->uid( 'admin' ) );
		$out .= "-- get_users_by_meldegruppe (als admin)\n";
		foreach ( self::MELDEGRUPPEN as $w => $gruppen ) {
			foreach ( $gruppen as $m ) {
				$out .= $this->rec( "get_users_by_meldegruppe('$w','$m')", function () use ( $w, $m ) { return AHGMH_Permissions_Service::get_users_by_meldegruppe( $w, $m ); } );
			}
		}
		wp_set_current_user( 0 );
		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Hilfen
	// ---------------------------------------------------------------------------------------------

	/** @return object Datenbank-Handler des geladenen Plugins. */
	private function db() {
		return abschussplan_hgmh()->database;
	}

	/** @return string[] Meldegruppen der Wildart plus eine fremde und eine unbekannte. */
	private function meldegruppen( string $w ): array {
		return array_merge( self::MELDEGRUPPEN[ $w ], array( 'Rotwild' === $w ? 'Ost' : 'Nord', 'Unbekannt' ) );
	}

	private function uid( string $key ): int {
		if ( 'anonym' === $key ) {
			return 0;
		}
		$user = get_user_by( 'login', $key );
		if ( ! $user ) {
			WP_CLI::error( 'Benutzer fehlt: ' . $key );
		}
		return (int) $user->ID;
	}

	/** @return string[] Tabellen {prefix}<praefix>*, sortiert. */
	private function tables( string $praefix ): array {
		global $wpdb;
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $praefix ) . '%' ) );
		sort( $tables, SORT_STRING );
		return $tables;
	}

	/** Wert eines Aufrufs als Zeile "label => JSON". */
	private function rec( string $label, callable $fn ): string {
		return $label . ' => ' . $this->encode( $this->capture( $label, $fn ) ) . "\n";
	}

	/**
	 * Fuehrt $fn aus und sammelt PHP-Meldungen, error_log-Zeilen (u. a. wpdb-Fehler) und Ausnahmen unter $label.
	 * Eine Ausnahme wird zum Wert "EXCEPTION <Klasse>: <Text>" (sichtbarer Unterschied statt Abbruch).
	 *
	 * @return mixed
	 */
	private function capture( string $label, callable $fn ) {
		global $wpdb;
		$notices   = array();
		$log_file  = (string) tempnam( sys_get_temp_dir(), 'ahgmh-upgrade-log' );
		$old_log   = ini_set( 'error_log', $log_file );
		$old_level = error_reporting( E_ALL );
		$old_show  = $wpdb->hide_errors();
		set_error_handler(
			static function ( $no, $msg, $file ) use ( &$notices ) {
				if ( ! ( error_reporting() & $no ) ) {
					return true;
				}
				$file      = wp_normalize_path( (string) $file );
				$file      = false !== strpos( $file, '/abschussplan-hgmh/' )
					? preg_replace( '#^.*/abschussplan-hgmh/#', '', $file )
					: str_replace( wp_normalize_path( ABSPATH ), '', $file );
				$notices[] = $msg . ' in ' . $file;
				return true;
			}
		);
		$value = null;
		try {
			$value = $fn();
		} catch ( Throwable $e ) {
			$value     = 'EXCEPTION ' . get_class( $e ) . ': ' . $e->getMessage();
			$notices[] = $value;
		} finally {
			restore_error_handler();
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
			$this->notices[] = $label . ' :: ' . $n;
		}
		return $value;
	}

	/** @param mixed $v */
	private function encode( $v ): string {
		return (string) json_encode( self::canonical( $v ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Assoziative Arrays/Objekte rekursiv nach Schluessel sortiert (Listen bleiben), wie DataReadsTest::canonical().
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
}

( new AHGMH_Upgrade_Read_Check() )->run();
