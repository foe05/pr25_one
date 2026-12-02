<?php
/**
 * Referenz der REST-Routen (Namespace ahgmh/v1) je Rolle: anonym, besucher, obmann_rot, admin.
 *
 * Aufruf ueber rest_do_request() auf einem frischen REST-Server. Golden je Fall: Anfrage, Status, relevante
 * Header (Link ausgenommen; Allow/X-WP-* wenn vorhanden), JSON normalisiert (AHGMH_Test_Normalizer::json) und
 * bei schreibenden Anfragen die Aenderungen von dump_state() (jeder Test laeuft in einer Transaktion und wird
 * zurueckgerollt). Alle Routen aus tests/golden/admin/registrations-rest.txt sind abgedeckt.
 * PHP-Meldungen/wpdb-Fehler (R10/R11): eigenes Notices-Golden, nicht im JSON.
 */
class RestTest extends AHGMH_TestCase {

	use AHGMH_New_Row_Masks;

	const ROLES = array( 'anonym', 'besucher', 'obmann_rot', 'admin' );

	/** Fall => [Methode, Route, Query-/Body-Parameter]. */
	private static function cases(): array {
		$post = array(
			'species'       => 'Rotwild',
			'date'          => '2026-11-30',
			'category'      => 'Alttier (AK 2)',
			'wus'           => '1234567',
			'jagdbezirk'    => 'Eichenhain',
			'bemerkung'     => 'REST-Test',
			'interne_notiz' => 'intern',
		);
		return array(
			'info'                         => array( 'GET', '/ahgmh/v1/info', array() ),
			'species'                      => array( 'GET', '/ahgmh/v1/species', array() ),
			'summary'                      => array( 'GET', '/ahgmh/v1/summary', array() ),
			'summary-rotwild'              => array( 'GET', '/ahgmh/v1/summary', array( 'species' => 'Rotwild' ) ),
			'summary-rotwild-nord'         => array( 'GET', '/ahgmh/v1/summary', array( 'species' => 'Rotwild', 'meldegruppe' => 'Nord' ) ),
			'summary-rehwild-sued'         => array( 'GET', '/ahgmh/v1/summary', array( 'species' => 'Rehwild Süd' ) ),
			'submissions'                  => array( 'GET', '/ahgmh/v1/submissions', array() ),
			'submissions-rotwild'          => array( 'GET', '/ahgmh/v1/submissions', array( 'species' => 'Rotwild' ) ),
			'submissions-rotwild-nord'     => array( 'GET', '/ahgmh/v1/submissions', array( 'species' => 'Rotwild', 'meldegruppe' => 'Nord' ) ),
			'submissions-seite-2'          => array( 'GET', '/ahgmh/v1/submissions', array( 'per_page' => '3', 'page' => '2' ) ),
			'categories'                   => array( 'GET', '/ahgmh/v1/categories', array() ),
			'categories-rotwild'           => array( 'GET', '/ahgmh/v1/categories', array( 'species' => 'Rotwild' ) ),
			'categories-rehwild-sued'      => array( 'GET', '/ahgmh/v1/categories', array( 'species' => 'Rehwild Süd' ) ),
			'jagdbezirke'                  => array( 'GET', '/ahgmh/v1/jagdbezirke', array() ),
			'submissions-post'             => array( 'POST', '/ahgmh/v1/submissions', $post ),
			'submissions-post-ohne-wus'    => array( 'POST', '/ahgmh/v1/submissions', array_diff_key( $post, array( 'wus' => 1 ) ) ),
			'submissions-post-falsche-kategorie' => array( 'POST', '/ahgmh/v1/submissions', array( 'category' => 'Unbekannt' ) + $post ),
			'submissions-post-zukunft'     => array( 'POST', '/ahgmh/v1/submissions', array( 'date' => '2026-12-02' ) + $post ),
			'submissions-post-unvollstaendig' => array( 'POST', '/ahgmh/v1/submissions', array( 'species' => 'Rotwild' ) ),
			'submissions-my'               => array( 'GET', '/ahgmh/v1/submissions/my', array() ),
			'submissions-my-seite-2'       => array( 'GET', '/ahgmh/v1/submissions/my', array( 'per_page' => '1', 'page' => '2' ) ),
			'user-profile'                 => array( 'GET', '/ahgmh/v1/user/profile', array() ),
			'export'                       => array( 'GET', '/ahgmh/v1/export', array() ),
			'export-rotwild'               => array( 'GET', '/ahgmh/v1/export', array( 'species' => 'Rotwild' ) ),
			'export-zeitraum'              => array( 'GET', '/ahgmh/v1/export', array( 'from_date' => '2026-06-01', 'to_date' => '2026-08-31' ) ),
			'export-csv'                   => array( 'GET', '/ahgmh/v1/export', array( 'format' => 'csv' ) ),
		);
	}

	/** Neue IDs (R13): AUTO_INCREMENT ueberlebt Rollbacks, daher <NEU>. */
	protected function new_id_columns(): array {
		return array(
			'submission_id' => 'hgmh_submissions_v2',
		);
	}

	public function provide_cases(): array {
		$out = array();
		foreach ( array_keys( self::cases() ) as $case ) {
			foreach ( self::ROLES as $role ) {
				$out[ $case . ' / ' . $role ] = array( $case, $role );
			}
		}
		return $out;
	}

	/**
	 * @return array{0:string,1:string[]} Golden-Text, PHP-Meldungen/wpdb-Fehler
	 */
	private function run_rest( string $case, string $role ): array {
		global $wpdb;
		list( $method, $route, $params ) = self::cases()[ $case ];
		$_GET = $_POST = $_REQUEST = array();
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( $role ) );
		$before     = AHGMH_Test_Fixtures::dump_state();
		$before_ids = $this->plugin_row_ids();

		$notices   = array();
		$log_file  = (string) tempnam( sys_get_temp_dir(), 'ahgmh-rest-log' );
		$old_log   = ini_set( 'error_log', $log_file );
		$old_level = error_reporting( E_ALL );
		$old_show  = $wpdb->hide_errors();
		$wpdb->last_error = '';
		set_error_handler(
			static function ( $no, $msg, $file ) use ( &$notices ) {
				if ( ! ( error_reporting() & $no ) ) {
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
			$request = new WP_REST_Request( $method, $route );
			foreach ( $params as $k => $v ) {
				$request->set_param( $k, $v );
			}
			$response = rest_do_request( $request );
			$status   = $response->get_status();
			$headers  = $response->get_headers();
			$data     = $response->get_data();
			$server   = rest_get_server();
			$data     = $server->response_to_data( $response, false );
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

		unset( $headers['Link'] );
		ksort( $headers );
		$text  = sprintf( "== %s %s als %s\n", $method, $route, $role );
		$text .= 'Parameter: ' . ( $params ? wp_json_encode( $params, JSON_UNESCAPED_UNICODE ) : '(keine)' ) . "\n";
		$text .= 'Status: ' . $status . "\n";
		foreach ( $headers as $k => $v ) {
			$text .= 'Header ' . $k . ': ' . $v . "\n";
		}
		$new_ids = $this->new_row_ids( $before_ids );
		$text   .= "== Antwort\n" . $this->mask_json( AHGMH_Test_Normalizer::json( (string) wp_json_encode( $data ) ), $new_ids ) . "\n";

		if ( 'POST' === $method ) {
			$after   = $this->mask_dump( AHGMH_Test_Fixtures::dump_state(), $new_ids );
			$added   = array_diff( explode( "\n", $after ), explode( "\n", $before ) );
			$removed = array_diff( explode( "\n", $before ), explode( "\n", $after ) );
			$diff    = '';
			foreach ( $removed as $line ) {
				$diff .= '- ' . $line . "\n";
			}
			foreach ( $added as $line ) {
				$diff .= '+ ' . $line . "\n";
			}
			if ( ! $added && ! $removed ) {
				$diff .= "(keine)\n";
			}
			$text .= "== Aenderungen dump_state()\n" . $diff;
		}
		$GLOBALS['wp_rest_server'] = null;
		return array( $text, $notices );
	}

	/**
	 * @dataProvider provide_cases
	 */
	public function test_rest( string $case, string $role ) {
		list( $text ) = $this->run_rest( $case, $role );
		$this->assertGolden( "rest-{$case}-{$role}", $text );
	}

	/** PHP-Meldungen und wpdb-Fehler, getrennt von den Antworten. */
	public function test_php_notices() {
		$lines = array();
		foreach ( $this->provide_cases() as $args ) {
			AHGMH_Test_Fixtures::seed(); // gleicher Ausgangszustand wie im Einzeltest, auch nach POST-Faellen
			list( , $notices ) = $this->run_rest( $args[0], $args[1] );
			foreach ( array_count_values( $notices ) as $msg => $n ) {
				$lines[] = sprintf( '%s-%s: %s (%dx)', $args[0], $args[1], $msg, $n );
			}
		}
		sort( $lines, SORT_STRING );
		$this->assertGolden( 'rest-php-notices', implode( "\n", $lines ) . "\n" );
	}
}
