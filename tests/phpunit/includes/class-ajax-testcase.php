<?php
/**
 * Basisklasse fuer AJAX-Charakterisierungstests (Golden Master), genutzt von Task 5–7.
 *
 * Je Testklasse: Beispieldaten einmal per seed() (wie AHGMH_TestCase); jeder Test laeuft in der Transaktion
 * der WP-Testbibliothek und wird zurueckgerollt. set_up() prueft, dass der Test im Ausgangszustand startet
 * (dump_state() == Zustand direkt nach seed()), und haelt die echten Plugin-Tabellen sichtbar (R9).
 *
 * ajax( $action, $post, $user, $nopriv ) bildet admin-ajax.php nach:
 * - $_POST = wp_slash( $post ) wie in Produktion (wp_magic_quotes), $_REQUEST = $_POST + $_GET; $_GET bleibt,
 *   wie der Test ihn gesetzt hat (set_up leert ihn). POST-Werte als Zeichenketten angeben (wie ein Browser).
 *   Waehrend des Aufrufs REQUEST_METHOD = POST und REQUEST_URI = /wp-admin/admin-ajax.php (danach zurueck).
 * - Benutzer: Fixture-Schluessel (AHGMH_Test_Fixtures::USERS); 'anonym' genau dann, wenn $nopriv = true
 *   (admin-ajax.php ruft fuer Angemeldete wp_ajax_*, fuer Anonyme wp_ajax_nopriv_*).
 * - angemeldet: _handleAjax() der WP-Testbibliothek (admin_init, dann wp_ajax_$action);
 *   anonym: dasselbe mit wp_ajax_nopriv_$action. Ist kein Handler registriert, endet es wie in
 *   admin-ajax.php mit wp_die( '0', 400 ).
 * - wp_die (auch aus wp_send_json*) beendet den Aufruf wie in _handleAjax ueber den wp_die-Ajax-Handler,
 *   der hier aber AHGMH_Ajax_Die (ein Error, keine Exception) wirft: In Produktion beendet wp_die den Request;
 *   die WPAjaxDie*Exception der Testbibliothek wuerde dagegen von "catch (Exception $e)" im Plugin abgefangen
 *   (der Handler liefe dann im catch-Zweig weiter). Kehrt der Handler ohne wp_die zurueck, haengt
 *   admin-ajax.php in Produktion '0' an (wp_die( '0' )) – so auch hier.
 * - 'output' ist, was der Client als Antworttext bekommt: gepufferte Ausgabe + wp_die-Nachricht.
 *   HTTP-Status: sichtbar nur, wenn er per wp_die-Argument kommt (z. B. check_ajax_referer → 403);
 *   wp_send_json( $x, $status ) setzt ihn per header(), was unter PHPUnit (Header schon gesendet) nicht greift.
 * - Mails: pre_wp_mail faengt jede Mail ab (nie versendet, wp_mail liefert true) und zeichnet sie auf.
 *   HTTP: pre_http_request blockiert jede Anfrage (WP_Error) und zeichnet Methode + URL auf.
 * - PHP-Meldungen (Warnungen/Notices/Deprecations, _doing_it_wrong/_deprecated_*) und error_log()-Zeilen
 *   werden nur waehrend des Aufrufs gesammelt ('notices'), nicht in die Antwort-Goldens geschrieben (R10)
 *   und lassen den Test nicht scheitern. @-unterdrueckte Meldungen und "headers already sent"
 *   (Artefakt: PHPUnit hat schon ausgegeben) zaehlen nicht. Pfade ab Plugin- bzw. WP-Ordner, ohne
 *   Zeilennummern, Texte von PHP 7.4 auf den 8.x-Wortlaut gebracht.
 *
 * Golden je Fall: assertAjaxGolden( $name, $result ) – Aufruf, Antwort (JSON lesbar per Normalizer),
 * Mails, blockierte HTTP-Anfragen, Transients ahgmh_*, Aenderungen gegenueber dem Zustand vor dem Aufruf
 * und dump_state() danach. Ersetzt werden nur: IDs von Zeilen, die dieser Aufruf neu angelegt hat (<NEU>;
 * in der Zeile selbst, in Spalten/JSON-Schluesseln aus new_id_columns(), z. B. submission_id), und
 * Zufallstoken neuer Zeilen (Spalten aus new_row_token_columns(), z. B. verification_token) → <TOKEN>.
 * IDs in freiem Text (Mail, HTML) ersetzt die Basisklasse nicht.
 *
 * PHP-Meldungen je Testklasse: alle Faelle in einem Test erneut ausfuehren (vor jedem reset_to_seed()),
 * Ergebnisse an notices_golden() geben und als ein Golden pruefen (siehe SubmissionsAjaxTest).
 *
 * Fall-Beschreibung fuer run_case(): array( 'action' => …, 'post' => array(…), 'user' => 'admin',
 * 'nopriv' => false, 'prepare' => 'methodenname' ) – user/nopriv/prepare optional; prepare ist eine
 * Methode der Testklasse, die vor dem Aufruf Zustand herstellt. Der Zustand "vor dem Aufruf" (Basis der
 * Aenderungsliste) wird in ajax() erfasst, also nach prepare bzw. nach einem vorherigen ajax()-Aufruf.
 *
 * Unterklassen: eigenes wpSetUpBeforeClass ruft zuerst parent::wpSetUpBeforeClass( $factory ),
 * eigenes set_up zuerst parent::set_up().
 */
abstract class AHGMH_Ajax_TestCase extends WP_Ajax_UnitTestCase {

	use AHGMH_Golden;
	use AHGMH_Real_Tables;

	/** Ein Nonce, den wp_verify_nonce() fuer keine Aktion akzeptiert. */
	const WRONG_NONCE = 'ungueltig';

	/** dump_state() direkt nach seed() dieser Testklasse. */
	protected static $seeded_state = '';

	/** @var array Waehrend des laufenden Tests abgefangene Mails (pre_wp_mail-Argumente). */
	private $captured_mails = array();

	/** @var string[] Waehrend des laufenden Tests blockierte HTTP-Anfragen. */
	private $captured_http = array();

	/** @var array|null Argumente des letzten wp_die-Aufrufs. */
	private $last_die = null;

	/** @var int|null Ausgabepuffer-Ebene vor dem laufenden ajax()-Aufruf (PHPUnits eigener Puffer), sonst null. */
	private $ob_level = null;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		AHGMH_Test_Fixtures::seed();
		self::$seeded_state = AHGMH_Test_Fixtures::dump_state();
	}

	public function set_up() {
		parent::set_up();
		$this->keep_real_plugin_tables();
		$this->captured_mails = array();
		$this->captured_http  = array();
		add_filter( 'pre_wp_mail', array( $this, 'filter_capture_mail' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_http_request', array( $this, 'filter_block_http' ), PHP_INT_MAX, 3 );
		$this->assertSame( self::$seeded_state, AHGMH_Test_Fixtures::dump_state(), 'Test startet nicht im Ausgangszustand nach seed()' );
	}

	/** Beispieldaten innerhalb eines Tests neu setzen (z. B. zwischen Faellen im Meldungs-Test). */
	protected function reset_to_seed(): void {
		AHGMH_Test_Fixtures::seed();
		$this->assertSame( self::$seeded_state, AHGMH_Test_Fixtures::dump_state(), 'seed() stellt den Ausgangszustand nicht her' );
	}

	/** Gueltiger Nonce fuer eine Nonce-Aktion (Testumgebung: deterministisch). */
	protected function nonce( string $nonce_action ): string {
		return wp_create_nonce( $nonce_action );
	}

	/**
	 * Spalten bzw. JSON-Schluessel, deren Wert auf eine neu angelegte Zeile der genannten Tabelle zeigen kann
	 * (Tabellenname ohne $wpdb->prefix). Unterklassen duerfen ergaenzen (z. B. 'id' fuer JSON-Antworten).
	 *
	 * @return array<string, string>
	 */
	protected function new_id_columns(): array {
		return array(
			'submission_id'      => 'hgmh_submissions_v2',
			'eigenjagdbezirk_id' => 'hgmh_eigenjagdbezirke',
			'jagdbezirk_id'      => 'hgmh_eigenjagdbezirke',
			'meldegruppe_id'     => 'hgmh_meldegruppen',
			'wildart_id'         => 'hgmh_wildarten',
		);
	}

	/**
	 * Spalten neu angelegter Zeilen mit Zufallswerten (→ <TOKEN>), je Tabelle ohne Praefix.
	 *
	 * @return array<string, string[]>
	 */
	protected function new_row_token_columns(): array {
		return array( 'hgmh_submissions_v2' => array( 'verification_token' ) );
	}

	/**
	 * Fuehrt einen Fall aus (siehe Kopfkommentar).
	 */
	protected function run_case( array $case ): array {
		if ( ! empty( $case['prepare'] ) ) {
			$this->{$case['prepare']}();
		}
		return $this->ajax( $case['action'], $case['post'], $case['user'] ?? 'admin', $case['nopriv'] ?? false );
	}

	/**
	 * AJAX-Aufruf wie ueber admin-ajax.php (siehe Kopfkommentar).
	 *
	 * @return array{output:string,state:string} plus Details fuer die Goldens (end, mails, http, transients,
	 *         notices, new_ids, tokens, before, action, post, user, nopriv).
	 */
	protected function ajax( string $action, array $post, string $user = 'admin', bool $nopriv = false ): array {
		if ( $nopriv !== ( 'anonym' === $user ) ) {
			throw new InvalidArgumentException( 'nopriv genau dann, wenn der Benutzer "anonym" ist (wie admin-ajax.php)' );
		}
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( $user ) );
		$_POST = wp_slash( $post );

		$before_ids   = $this->plugin_row_ids();
		$before_state = AHGMH_Test_Fixtures::dump_state();
		$caught       = array( $this->caught_deprecated, $this->caught_doing_it_wrong );
		$mock_sent    = isset( $GLOBALS['phpmailer']->mock_sent ) ? count( $GLOBALS['phpmailer']->mock_sent ) : 0;

		$this->captured_mails = array();
		$this->captured_http  = array();
		$this->last_die       = null;
		$this->_last_response = '';
		$notices              = array();

		$log_file       = (string) tempnam( sys_get_temp_dir(), 'ahgmh-ajax-log' );
		$old_log        = ini_set( 'error_log', $log_file );
		$old_level      = error_reporting( E_ALL );
		$this->ob_level = ob_get_level();
		$ended          = false;
		$old_server     = array_intersect_key( $_SERVER, array_flip( array( 'REQUEST_METHOD', 'REQUEST_URI' ) ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/wp-admin/admin-ajax.php';
		// R11: Produktion laeuft ohne WP_DEBUG-Anzeige; dort gibt $wpdb keine Fehler-HTML aus (show_errors() nur bei
		// WP_DEBUG && WP_DEBUG_DISPLAY). Damit die Antwort-Goldens zeigen, was der Client erhaelt, werden wpdb-Fehler
		// waehrend des Aufrufs nicht ausgegeben; error_log() schreibt $wpdb weiterhin (Meldungen-Golden).
		global $wpdb;
		$old_show_errors = $wpdb->hide_errors();
		set_error_handler(
			static function ( $no, $msg, $file ) use ( &$notices ) {
				if ( ! ( error_reporting() & $no ) || 0 === strpos( $msg, 'Cannot modify header information - headers already sent' ) ) {
					return true; // @-unterdrueckt bzw. Testartefakt.
				}
				$notices[] = self::php_message( (string) $msg, (string) $file );
				return true;
			}
		);
		try {
			$this->dispatch( $action, $nopriv );
			$this->_last_response .= $this->collect_output_buffers(); // vom Plugin offen gelassene Puffer
		} catch ( AHGMH_Ajax_Die $e ) {
			$ended = true;
		} finally {
			restore_error_handler();
			$wpdb->show_errors( $old_show_errors );
			error_reporting( $old_level );
			unset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] );
			$_SERVER += $old_server;
			ini_set( 'error_log', false === $old_log ? '' : $old_log );
			while ( ob_get_level() > $this->ob_level ) { // nur nach unerwarteten Ausnahmen
				ob_end_clean();
			}
			$this->ob_level = null;
			$log            = (string) file_get_contents( $log_file );
			unlink( $log_file );
		}

		if ( $ended ) {
			$status = null === $this->last_die['args']['response'] ? 'null' : (string) $this->last_die['status'];
			$end    = 'wp_die (Antwortcode ' . $status . ')';
			$output = $this->_last_response . $this->last_die['text'];
		} else {
			$end    = 'Handler kehrt zurueck, admin-ajax.php: wp_die( \'0\' ) (Antwortcode 200)';
			$output = $this->_last_response . '0';
		}

		foreach ( preg_split( '/^\[[^\]\n]*\] /m', $log, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$notices[] = 'error_log: ' . trim( preg_replace( '/\s+/', ' ', $entry ) );
		}
		// _doing_it_wrong/_deprecated_* aus diesem Aufruf: als Meldung festhalten, nicht als Testfehler.
		foreach ( array( 'caught_deprecated' => $caught[0], 'caught_doing_it_wrong' => $caught[1] ) as $prop => $old ) {
			foreach ( array_diff_key( $this->$prop, $old ) as $function => $message ) {
				$notices[] = ( 'caught_deprecated' === $prop ? '_deprecated' : '_doing_it_wrong' ) . ' ' . $function . ': ' . $message;
				unset( $this->{$prop}[ $function ] );
			}
		}

		if ( isset( $GLOBALS['phpmailer']->mock_sent ) ) {
			$this->assertCount( $mock_sent, $GLOBALS['phpmailer']->mock_sent, 'Mail am pre_wp_mail-Filter vorbei versendet' );
		}
		$new_ids = $this->new_row_ids( $before_ids );

		return array(
			'output'     => $output,
			'state'      => AHGMH_Test_Fixtures::dump_state(),
			'end'        => $end,
			'mails'      => $this->captured_mails,
			'http'       => $this->captured_http,
			'transients' => self::dump_transients(),
			'notices'    => $notices,
			'new_ids'    => $new_ids,
			'tokens'     => $this->new_row_tokens( $new_ids ),
			'before'     => $before_state,
			'action'     => $action,
			'post'       => $post,
			'user'       => $user,
			'nopriv'     => $nopriv,
		);
	}

	/** Golden-Vergleich eines ajax()-Ergebnisses. */
	protected function assertAjaxGolden( string $name, array $r ): void {
		$this->assertGolden( $name, $this->ajax_golden_text( $r ) );
	}

	/**
	 * Golden-Text eines ajax()-Ergebnisses (Abschnitte siehe Kopfkommentar).
	 */
	protected function ajax_golden_text( array $r ): string {
		json_decode( $r['output'] );
		$output = JSON_ERROR_NONE === json_last_error()
			? $this->mask_json( AHGMH_Test_Normalizer::json( $r['output'] ), $r['new_ids'] )
			: $r['output'];

		$text  = "== Aufruf\n";
		$text .= 'Hook: wp_ajax_' . ( $r['nopriv'] ? 'nopriv_' : '' ) . $r['action'] . "\n";
		$text .= 'Benutzer: ' . $r['user'] . ' (' . AHGMH_Test_Fixtures::user_id( $r['user'] ) . ")\n";
		$text .= 'POST: ' . json_encode( $r['post'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
		$text .= "\n== Antwort (Ende: " . $r['end'] . ")\n" . $output . "\n";
		$text .= "\n== Mails (abgefangen, nicht versendet)\n" . self::format_mails( $r['mails'] );
		$text .= "\n== HTTP-Anfragen (blockiert)\n" . ( $r['http'] ? implode( "\n", $r['http'] ) . "\n" : "(keine)\n" );
		$text .= "\n== Transients (ahgmh_*)\n" . $r['transients'];
		$text .= "\n== Aenderungen gegenueber dem Zustand vor dem Aufruf\n" . $this->mask_dump( self::state_diff( $r['before'], $r['state'] ), $r['new_ids'] );
		$text .= "\n== Zustand danach (dump_state)\n" . $this->mask_dump( $r['state'], $r['new_ids'] );

		foreach ( $r['tokens'] as $token ) {
			$text = str_replace( $token, '<TOKEN>', $text );
		}
		return $text;
	}

	/**
	 * Gesammelte PHP-Meldungen mehrerer Faelle als ein Golden-Text: "<fall>: <meldung> (Nx)", sortiert.
	 *
	 * @param array<string, array> $results Fallname => ajax()-Ergebnis.
	 */
	protected function notices_golden( array $results ): string {
		$lines = array();
		foreach ( $results as $name => $r ) {
			foreach ( array_count_values( $r['notices'] ) as $msg => $n ) {
				$lines[] = sprintf( '%s: %s (%dx)', $name, $msg, $n );
			}
		}
		sort( $lines, SORT_STRING );
		return $lines ? implode( "\n", $lines ) . "\n" : "(keine)\n";
	}

	// ---------------------------------------------------------------------------------------------
	// Abfangen (Filter / Die-Handler)
	// ---------------------------------------------------------------------------------------------

	/**
	 * wp_die-Handler waehrend ajax(): merkt sich Nachricht und Antwortcode wie _ajax_wp_die_handler, sammelt
	 * die Ausgabe aller seit dem Aufruf geoeffneten Puffer ein (PHP gibt sie beim Beenden aus; PHPUnits
	 * eigenen Puffer nie) und beendet mit AHGMH_Ajax_Die. Ausserhalb von ajax() wie die Testbibliothek.
	 */
	public function dieHandler( $message, $title = '', $args = array() ) {
		if ( null === $this->ob_level ) {
			parent::dieHandler( $message );
		}
		$args = wp_parse_args( $args, array( 'response' => 200 ) ); // wie _ajax_wp_die_handler
		list( $processed, , $parsed ) = _wp_die_process_input( $message, $title, $args );

		$this->last_die        = array(
			'args'   => $args,
			'status' => $parsed['response'],
			'text'   => is_scalar( $processed ) ? (string) $processed : '0',
		);
		$this->_last_response .= $this->collect_output_buffers();
		throw new AHGMH_Ajax_Die( $this->last_die['text'] );
	}

	/** @internal pre_wp_mail: nie versenden, aufzeichnen. */
	public function filter_capture_mail( $pre, $atts ) {
		$this->captured_mails[] = $atts;
		return true;
	}

	/** @internal pre_http_request: blockieren, aufzeichnen. */
	public function filter_block_http( $pre, $args, $url ) {
		$this->captured_http[] = strtoupper( $args['method'] ?? 'GET' ) . ' ' . $url;
		return new WP_Error( 'ahgmh_test_http_blocked', 'HTTP-Anfragen sind im Test blockiert.' );
	}

	// ---------------------------------------------------------------------------------------------
	// Intern
	// ---------------------------------------------------------------------------------------------

	/** Inhalt aller Puffer oberhalb der Ebene vor dem Aufruf, aeussere zuerst; die Puffer werden geschlossen. */
	private function collect_output_buffers(): string {
		$chunks = array();
		while ( null !== $this->ob_level && ob_get_level() > $this->ob_level ) {
			array_unshift( $chunks, (string) ob_get_clean() );
		}
		return implode( '', $chunks );
	}

	private function dispatch( string $action, bool $nopriv ): void {
		$hook = $nopriv ? 'wp_ajax_nopriv_' . $action : 'wp_ajax_' . $action;
		if ( ! $nopriv && has_action( $hook ) ) {
			$this->_handleAjax( $action );
			return;
		}

		// Wie _handleAjax, aber fuer den nopriv-Hook bzw. ohne registrierten Handler wie admin-ajax.php.
		ini_set( 'implicit_flush', false );
		ob_start();
		$_POST['action'] = $action;
		$_GET['action']  = $action;
		$_REQUEST        = array_merge( $_POST, $_GET );
		do_action( 'admin_init' );
		if ( ! has_action( $hook ) ) {
			wp_die( '0', 400 );
		}
		do_action( $hook );
		$buffer = ob_get_clean();
		if ( ! empty( $buffer ) ) {
			$this->_last_response = $buffer;
		}
	}

	/**
	 * PHP-Meldung ohne Zeilennummer, Pfad ab Plugin- bzw. WordPress-Ordner, PHP-7.4-Texte im 8.x-Wortlaut.
	 */
	private static function php_message( string $msg, string $file ): string {
		$msg  = preg_replace(
			array( '/^Undefined index: (.*)$/s', '/^Undefined offset: (-?\d+)$/', '/^Undefined variable: (\w+)$/' ),
			array( 'Undefined array key "$1"', 'Undefined array key $1', 'Undefined variable $$1' ),
			$msg
		);
		$file = wp_normalize_path( $file );
		if ( false !== strpos( $file, '/abschussplan-hgmh/' ) ) {
			$file = preg_replace( '#^.*/abschussplan-hgmh/#', '', $file );
		} else {
			$file = str_replace( wp_normalize_path( ABSPATH ), '', $file );
		}
		return $msg . ' in ' . $file;
	}

	/**
	 * IDs aller Zeilen der Plugin-Tabellen mit Spalte id.
	 *
	 * @return array<string, array<string, true>> Tabelle ohne Praefix => id => true
	 */
	private function plugin_row_ids(): array {
		global $wpdb;
		$ids = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'hgmh_' ) . '%' ) ) as $table ) {
			if ( ! $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'id'" ) ) { // phpcs:ignore
				continue;
			}
			$name         = substr( $table, strlen( $wpdb->prefix ) );
			$ids[ $name ] = array_fill_keys( $wpdb->get_col( "SELECT id FROM `{$table}`" ), true ); // phpcs:ignore
		}
		return $ids;
	}

	/**
	 * @return array<string, array<string, true>> Tabelle ohne Praefix => neue id => true
	 */
	private function new_row_ids( array $before ): array {
		$new = array();
		foreach ( $this->plugin_row_ids() as $table => $ids ) {
			$diff = array_diff_key( $ids, $before[ $table ] ?? array() );
			if ( $diff ) {
				$new[ $table ] = $diff;
			}
		}
		return $new;
	}

	/** @return string[] Zufallswerte der neuen Zeilen (laengere zuerst). */
	private function new_row_tokens( array $new_ids ): array {
		global $wpdb;
		$tokens = array();
		foreach ( $this->new_row_token_columns() as $table => $columns ) {
			if ( empty( $new_ids[ $table ] ) ) {
				continue;
			}
			$in = implode( ',', array_map( 'intval', array_keys( $new_ids[ $table ] ) ) );
			foreach ( $columns as $column ) {
				foreach ( $wpdb->get_col( "SELECT `{$column}` FROM `{$wpdb->prefix}{$table}` WHERE id IN ({$in})" ) as $value ) { // phpcs:ignore
					if ( null !== $value && '' !== $value ) {
						$tokens[] = (string) $value;
					}
				}
			}
		}
		usort(
			$tokens,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		return $tokens;
	}

	/**
	 * Ersetzt in dump_state()-/Diff-Text neue IDs durch <NEU>: die Spalte id in Zeilen der jeweiligen Tabelle
	 * (Abschnittskopf "-- tabelle…") und Verweis-Spalten aus new_id_columns().
	 */
	private function mask_dump( string $text, array $new_ids ): string {
		if ( ! $new_ids ) {
			return $text;
		}
		$columns = $this->new_id_columns();
		$table   = '';
		$lines   = explode( "\n", $text );
		foreach ( $lines as $i => $line ) {
			if ( preg_match( '/^-- (\S+?)(?::|$)/', $line, $m ) ) {
				$table = $m[1];
				continue;
			}
			if ( ! preg_match( '/^(?:[-+] )?\{/', $line ) ) {
				continue;
			}
			$line = preg_replace_callback(
				'/^((?:[-+] )?\{"id":")(\d+)(")/',
				static function ( $m ) use ( $new_ids, $table ) {
					return isset( $new_ids[ $table ][ $m[2] ] ) ? $m[1] . '<NEU>' . $m[3] : $m[0];
				},
				$line
			);
			$lines[ $i ] = preg_replace_callback(
				'/("(' . implode( '|', array_map( 'preg_quote', array_keys( $columns ) ) ) . ')":")(\d+)(")/',
				static function ( $m ) use ( $new_ids, $columns ) {
					return isset( $new_ids[ $columns[ $m[2] ] ][ $m[3] ] ) ? $m[1] . '<NEU>' . $m[4] : $m[0];
				},
				$line
			);
		}
		return implode( "\n", $lines );
	}

	/** Ersetzt in lesbarem JSON neue IDs unter den Schluesseln aus new_id_columns() (Anfuehrungszeichen bleiben). */
	private function mask_json( string $json, array $new_ids ): string {
		$columns = $this->new_id_columns();
		if ( ! $new_ids || ! $columns ) {
			return $json;
		}
		return preg_replace_callback(
			'/("(' . implode( '|', array_map( 'preg_quote', array_keys( $columns ) ) ) . ')": "?)(\d+)(?=[",\n]|$)/',
			static function ( $m ) use ( $new_ids, $columns ) {
				return isset( $new_ids[ $columns[ $m[2] ] ][ $m[3] ] ) ? $m[1] . '<NEU>' : $m[0];
			},
			$json
		);
	}

	private static function format_mails( array $mails ): string {
		if ( ! $mails ) {
			return "(keine)\n";
		}
		$out = '';
		foreach ( array_values( $mails ) as $i => $mail ) {
			$to      = is_array( $mail['to'] ) ? implode( ', ', $mail['to'] ) : (string) $mail['to'];
			$headers = $mail['headers'];
			if ( ! is_array( $headers ) ) {
				$headers = '' === (string) $headers ? array() : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
			}
			$out .= '-- Mail ' . ( $i + 1 ) . "\n";
			$out .= 'An: ' . $to . "\n";
			$out .= 'Betreff: ' . $mail['subject'] . "\n";
			foreach ( $headers as $header ) {
				$out .= 'Header: ' . $header . "\n";
			}
			$out .= 'Anhaenge: ' . ( empty( $mail['attachments'] ) ? '(keine)' : implode( ', ', (array) $mail['attachments'] ) ) . "\n";
			if ( ! empty( $mail['embeds'] ) ) {
				$out .= 'Eingebettet: ' . implode( ', ', array_keys( (array) $mail['embeds'] ) ) . "\n";
			}
			$out .= "Text:\n" . $mail['message'] . "\n";
		}
		return $out;
	}

	/** Transients des Plugins (Optionen _transient_ahgmh_* / _transient_timeout_ahgmh_*), direkt aus der DB. */
	private static function dump_transients(): string {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_ahgmh_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_ahgmh_' ) . '%'
			),
			ARRAY_A
		);
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $a['option_name'], $b['option_name'] );
			}
		);
		$out = '';
		foreach ( $rows as $row ) {
			$out .= $row['option_name'] . ' = ' . $row['option_value'] . "\n";
		}
		return '' === $out ? "(keine)\n" : $out;
	}

	/**
	 * Zeilenweiser Vergleich zweier dump_state()-Texte je Abschnitt: "- " entfernt, "+ " neu.
	 */
	private static function state_diff( string $before, string $after ): string {
		$a   = self::dump_sections( $before );
		$b   = self::dump_sections( $after );
		$out = '';
		foreach ( array_keys( $a + $b ) as $key ) {
			$old     = $a[ $key ] ?? array();
			$new     = $b[ $key ] ?? array();
			$removed = self::multiset_diff( $old, $new );
			$added   = self::multiset_diff( $new, $old );
			if ( ! $removed && ! $added ) {
				continue;
			}
			$out .= $key . "\n";
			foreach ( $removed as $line ) {
				$out .= '- ' . $line . "\n";
			}
			foreach ( $added as $line ) {
				$out .= '+ ' . $line . "\n";
			}
		}
		return '' === $out ? "(unveraendert)\n" : $out;
	}

	/** @return array<string, string[]> Abschnittskopf ("-- tabelle" ohne Zeilenzahl bzw. "== …") => Zeilen */
	private static function dump_sections( string $dump ): array {
		$sections = array();
		$key      = '';
		foreach ( explode( "\n", $dump ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(-- \S+?): \d+ Zeilen$/', $line, $m ) ) {
				$key = $m[1];
				$sections[ $key ] = $sections[ $key ] ?? array();
				continue;
			}
			if ( 0 === strpos( $line, '== ' ) ) {
				$key = $line;
				continue;
			}
			$sections[ $key ][] = $line;
		}
		return $sections;
	}

	/** Zeilen aus $a, die (mit Vielfachheit) in $b fehlen, in der Reihenfolge von $a. */
	private static function multiset_diff( array $a, array $b ): array {
		$count = array_count_values( $b );
		$out   = array();
		foreach ( $a as $line ) {
			if ( ! empty( $count[ $line ] ) ) {
				--$count[ $line ];
			} else {
				$out[] = $line;
			}
		}
		return $out;
	}
}

/**
 * Beendet einen AJAX-Aufruf im Test an der Stelle von wp_die (siehe AHGMH_Ajax_TestCase::dieHandler).
 * Ein Error statt einer Exception, damit "catch (Exception $e)" im Plugin den Abbruch nicht abfaengt –
 * in Produktion ist wp_die das Ende des Requests.
 */
final class AHGMH_Ajax_Die extends Error {
}
