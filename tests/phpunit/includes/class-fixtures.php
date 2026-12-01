<?php
/**
 * Beispieldaten (Fixtures) fuer Charakterisierungstests und die Dev-Instanz.
 *
 * Nutzt nur $wpdb und die WordPress-API (keine PHPUnit-/WP-Test-Klassen), damit die Datei auch per
 * `wp eval-file` in einer normalen WordPress-Instanz geladen werden kann. seed() ist wiederholbar:
 * jeder Aufruf setzt den kompletten Plugin-Zustand byte-gleich neu (feste IDs, feste Zeitstempel).
 *
 * Abgedeckt (so, wie die Plugin-Oberflaeche bzw. aeltere Versionen es gespeichert haben):
 *
 * - Benutzer (users + {prefix}capabilities/user_level): admin=1001 (administrator), obmann_rot=1002,
 *   obmann_dam=1003, besucher=1004 (ohne Zuweisung), moderator=1005 (subscriber + Cap
 *   moderate_submissions), obmann_sonder=1006 (Zuweisung "Rehwild Süd"; Name mit Umlaut/ß),
 *   obmann_legacy1..4=1011–1014. Anonym = 0. Alle ausser admin haben die Rolle subscriber.
 * - Obmann-Zuweisungen (User-Meta): neues Format ahgmh_assigned_meldegruppe_{sanitize_key(Wildart)}
 *   fuer obmann_rot (Rotwild/Nord), obmann_dam (Damwild/Ost), obmann_sonder (Rehwild Süd/Höhenzug,
 *   Schluessel ..._rehwildsd). Je ein altes Format aus AHGMH_Permissions_Service (Zeilen 109–112),
 *   $clean_wildart = ltrim($wildart, '_'); '_rotwild' ist das, was die Obmann-Tabelle per
 *   SUBSTRING(meta_key, 27) als Wildart zurueckschickt:
 *     legacy1: Format 1 ('…_' . $wildart),                $wildart '_rotwild'    → ahgmh_assigned_meldegruppe__rotwild = Süd
 *     legacy2: Format 2 ('…_' . $clean_wildart),          $wildart 'Rehwild Süd' → ahgmh_assigned_meldegruppe_Rehwild Süd = Talgrund
 *     legacy3: Format 3 ('…_' . ucfirst($wildart)),       $wildart 'damwild'     → ahgmh_assigned_meldegruppe_Damwild = West
 *     legacy4: Format 4 ('…_' . ucfirst($clean_wildart)), $wildart '_rotwild'    → ahgmh_assigned_meldegruppe_Rotwild = Nord (alt)
 * - Wildarten (Option ahgmh_species + Tabelle hgmh_wildarten): Rotwild, Damwild, "Rehwild Süd"
 *   (Umlaut/Leerzeichen). Kategorien je Wildart (ahgmh_categories_{key}): Rotwild = 8 Standardkategorien,
 *   Damwild = 5 (4 wie Rotwild + "Schaufler (AK 2)"), Rehwild Süd = 3 (eine mit "&" und Umlaut).
 * - Meldegruppen (Option ahgmh_wildart_meldegruppen, globale Liste ahgmh_meldegruppen, Tabelle
 *   hgmh_meldegruppen, Namen wildartuebergreifend eindeutig): Rotwild Nord/Süd/"Nord (alt)" (Klammern),
 *   Damwild Ost/West, Rehwild Süd Höhenzug/Talgrund. obmann_user_id bleibt NULL (Migration 004 nicht gelaufen).
 * - Jagdbezirke (hgmh_eigenjagdbezirke + Zuordnung hgmh_jagdbezirk_meldegruppen):
 *     1 Eichenhain (aktiv) → Rotwild/Nord UND Damwild/Ost (wildartuebergreifend: Joins ueber die
 *       Zuordnung liefern Meldungen dieses Bezirks doppelt – heutiges Verhalten),
 *     2 Bärental (aktiv, Bemerkung mit "&") → Rotwild/Süd,
 *     3 Alte Mühle (inaktiv, altes Feld meldegruppe_id=3 aus der Zeit vor der Zuordnungstabelle) → Rotwild/Nord (alt).
 *   Damwild/West und beide Rehwild-Süd-Meldegruppen haben keinen Bezirk (Meldungen mit eigenjagdbezirk_id=0).
 * - Limits: Rotwild meldegruppenspezifisch (ahgmh_limit_modes + ahgmh_wildart_limits je Meldegruppe),
 *   Damwild hegegemeinschaft_total (ahgmh_wildart_limits['Damwild']['gesamt']), "Rehwild Süd" nur im
 *   alten Options-System (abschuss_category_limits_{key}, abschuss_category_allow_exceeding_{key} mit
 *   einer erlaubten Ueberschreitung, globale abschuss_category_limits, ahgmh_limits). Tabellen
 *   hgmh_meldegruppen_config/hgmh_meldegruppen_limits bleiben leer (keine aktuelle Oberflaeche schreibt sie).
 * - Meldungen (hgmh_submissions_v2, 26 Stueck, 2026-05-02 bis 2026-11-28, eindeutige submitted_at):
 *   approved (Obmann/Admin direkt, auch per Moderation), pending (verifizierte oeffentliche Meldung),
 *   pending_email (Token abgelaufen), email_verified/pending_approval/verified (Altstatus), rejected
 *   (mit Begruendung), expired; Nr. 12 mit Umlauten in Notiz und interner Notiz; Nr. 17 mit einer
 *   Kategorie, die bei Damwild nicht mehr konfiguriert ist; Nr. 5 im inzwischen inaktiven Bezirk.
 * - Moderationsverlauf (hgmh_moderation_history) fuer die moderierten Meldungen 4, 7, 20.
 *   hgmh_activity_log und hgmh_email_log bleiben leer.
 * - Optionen: ahgmh_db_version = AHGMH_DB_VERSION (Stand nach dem ersten Seitenaufruf), sonst nur
 *   die oben genannten; Migrationen gelten als nicht ausgefuehrt.
 */
final class AHGMH_Test_Fixtures {

	const USERS = array(
		'admin'          => 1001,
		'obmann_rot'     => 1002,
		'obmann_dam'     => 1003,
		'besucher'       => 1004,
		'moderator'      => 1005,
		'obmann_sonder'  => 1006,
		'obmann_legacy1' => 1011,
		'obmann_legacy2' => 1012,
		'obmann_legacy3' => 1013,
		'obmann_legacy4' => 1014,
	);

	const OPTION_PREFIXES = array( 'ahgmh_', 'hgmh_', 'abschuss_' );

	const ROTWILD_CATEGORIES = array(
		'Wildkalb (AK0)',
		'Schmaltier (AK 1)',
		'Alttier (AK 2)',
		'Hirschkalb (AK 0)',
		'Schmalspießer (AK1)',
		'Junger Hirsch (AK 2)',
		'Mittelalter Hirsch (AK 3)',
		'Alter Hirsch (AK 4)',
	);

	const DAMWILD_CATEGORIES = array(
		'Wildkalb (AK0)',
		'Schmaltier (AK 1)',
		'Alttier (AK 2)',
		'Schmalspießer (AK1)',
		'Schaufler (AK 2)',
	);

	const REHWILD_CATEGORIES = array( 'Rehkitz', 'Schmalreh', 'Bock & Jährling' );

	/**
	 * Feste Benutzer-ID zu einem Schluessel ('anonym' = 0).
	 */
	public static function user_id( string $key ): int {
		if ( 'anonym' === $key ) {
			return 0;
		}
		if ( ! isset( self::USERS[ $key ] ) ) {
			throw new InvalidArgumentException( 'Unbekannter Fixture-Benutzer: ' . $key );
		}
		return self::USERS[ $key ];
	}

	/**
	 * Plugin-Zustand komplett zuruecksetzen und Beispieldaten anlegen.
	 */
	public static function seed(): void {
		self::reset();
		self::seed_users();
		self::seed_tables();
		self::seed_options();
		wp_cache_flush();
	}

	/**
	 * Alle Zeilen aller Plugin-Tabellen (nach Primaerschluessel), alle Plugin-Optionen und alle
	 * User-Meta mit Praefix ahgmh_/hgmh_ als Text. Tabellennamen ohne $wpdb->prefix.
	 */
	public static function dump_state(): string {
		global $wpdb;

		$out = "== Tabellen\n";
		foreach ( self::plugin_tables() as $table ) {
			$order = implode( ', ', array_map( array( __CLASS__, 'quote_identifier' ), self::primary_key( $table ) ) );
			$rows  = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY {$order}", ARRAY_A ); // phpcs:ignore
			$out  .= '-- ' . substr( $table, strlen( $wpdb->prefix ) ) . ': ' . count( $rows ) . " Zeilen\n";
			foreach ( $rows as $row ) {
				$out .= self::encode_row( $row ) . "\n";
			}
		}

		$out .= "== Optionen (ahgmh_*, hgmh_*, abschuss_*)\n" . self::dump_options();

		$out  .= "== User-Meta (ahgmh_*, hgmh_*)\n";
		$where = array();
		foreach ( array( 'ahgmh_', 'hgmh_' ) as $prefix ) {
			$where[] = $wpdb->prepare( 'meta_key LIKE %s', $wpdb->esc_like( $prefix ) . '%' );
		}
		$meta = $wpdb->get_results( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE " . implode( ' OR ', $where ), ARRAY_A ); // phpcs:ignore
		usort(
			$meta,
			static function ( $a, $b ) {
				return ( (int) $a['user_id'] <=> (int) $b['user_id'] )
					?: strcmp( $a['meta_key'], $b['meta_key'] )
					?: strcmp( (string) $a['meta_value'], (string) $b['meta_value'] );
			}
		);
		foreach ( $meta as $m ) {
			$out .= $m['user_id'] . ' ' . $m['meta_key'] . ' = ' . $m['meta_value'] . "\n";
		}

		return $out;
	}

	/**
	 * SHOW CREATE TABLE aller Plugin-Tabellen, AUTO_INCREMENT-Zaehler entfernt.
	 */
	public static function dump_schema(): string {
		global $wpdb;
		$out = '';
		foreach ( self::plugin_tables() as $table ) {
			$row  = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N ); // phpcs:ignore
			$out .= preg_replace( '/ AUTO_INCREMENT=\d+/', '', $row[1] ) . ";\n\n";
		}
		return $out;
	}

	/**
	 * Alle Optionen ahgmh_*, hgmh_*, abschuss_* sortiert: "Name = serialisierter Wert".
	 */
	public static function dump_options(): string {
		$out = '';
		foreach ( self::plugin_options() as $name => $value ) {
			$out .= $name . ' = ' . $value . "\n";
		}
		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Zuruecksetzen
	// ---------------------------------------------------------------------------------------------

	private static function reset(): void {
		global $wpdb;

		foreach ( self::plugin_tables() as $table ) {
			// WP-Testbibliothek: Plugin-DDL in einem Test (z. B. dbDelta "CREATE TABLE IF NOT EXISTS") wird zu
			// CREATE TEMPORARY TABLE; die leere Schattentabelle verdeckt die echte bis zum Verbindungsende
			// (= Ende der Testklasse). Entfernen, damit seed() immer die echten Tabellen fuellt (sonst no-op).
			$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS `{$table}`" ); // phpcs:ignore
			$wpdb->query( "DELETE FROM `{$table}`" ); // phpcs:ignore
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE user_id >= %d", 1001 ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->users} WHERE ID >= %d", 1001 ) );
		foreach ( array( 'ahgmh_', 'hgmh_' ) as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}

		$transients = array( '_transient_ahgmh_', '_transient_timeout_ahgmh_' );
		foreach ( $transients as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}
		foreach ( array_keys( self::plugin_options() ) as $name ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		}

		// Direkte SQL-Aenderungen: Objekt-Cache verwerfen, sonst sieht update_option alte Werte.
		wp_cache_flush();
	}

	// ---------------------------------------------------------------------------------------------
	// Benutzer
	// ---------------------------------------------------------------------------------------------

	private static function seed_users(): void {
		global $wpdb;

		$users = array(
			// key => array( login, display_name, email, capabilities, user_level )
			'admin'          => array( 'vorstand', 'Vera Vorstand', 'vorstand@example.org', array( 'administrator' => true ), 10 ),
			'obmann_rot'     => array( 'obmann_rot', 'Otto Rot', 'obmann.rot@example.org', array( 'subscriber' => true ), 0 ),
			'obmann_dam'     => array( 'obmann_dam', 'Dora Dam', 'obmann.dam@example.org', array( 'subscriber' => true ), 0 ),
			'besucher'       => array( 'besucher', 'Bernd Besucher', 'besucher@example.org', array( 'subscriber' => true ), 0 ),
			'moderator'      => array( 'moderator', 'Mia Moderatorin', 'moderator@example.org', array( 'subscriber' => true, 'moderate_submissions' => true ), 0 ),
			'obmann_sonder'  => array( 'obmann_sonder', 'Jörg Süß', 'obmann.sonder@example.org', array( 'subscriber' => true ), 0 ),
			'obmann_legacy1' => array( 'obmann_legacy1', 'Alt Eins', 'legacy1@example.org', array( 'subscriber' => true ), 0 ),
			'obmann_legacy2' => array( 'obmann_legacy2', 'Alt Zwei', 'legacy2@example.org', array( 'subscriber' => true ), 0 ),
			'obmann_legacy3' => array( 'obmann_legacy3', 'Alt Drei', 'legacy3@example.org', array( 'subscriber' => true ), 0 ),
			'obmann_legacy4' => array( 'obmann_legacy4', 'Alt Vier', 'legacy4@example.org', array( 'subscriber' => true ), 0 ),
		);

		$cap_key   = $wpdb->get_blog_prefix() . 'capabilities';
		$level_key = $wpdb->get_blog_prefix() . 'user_level';

		foreach ( $users as $key => $u ) {
			$id = self::USERS[ $key ];
			self::insert(
				$wpdb->users,
				array(
					'ID'                  => $id,
					'user_login'          => $u[0],
					'user_pass'           => '',
					'user_nicename'       => $u[0],
					'user_email'          => $u[2],
					'user_url'            => '',
					'user_registered'     => '2026-04-01 08:00:00',
					'user_activation_key' => '',
					'user_status'         => 0,
					'display_name'        => $u[1],
				)
			);
			self::add_user_meta( $id, $cap_key, serialize( $u[3] ) );
			self::add_user_meta( $id, $level_key, (string) $u[4] );
		}

		$prefix = 'ahgmh_assigned_meldegruppe_';
		// Neues Format.
		self::add_user_meta( self::USERS['obmann_rot'], $prefix . sanitize_key( 'Rotwild' ), 'Nord' );
		self::add_user_meta( self::USERS['obmann_dam'], $prefix . sanitize_key( 'Damwild' ), 'Ost' );
		self::add_user_meta( self::USERS['obmann_sonder'], $prefix . sanitize_key( 'Rehwild Süd' ), 'Höhenzug' );
		// Alte Formate (AHGMH_Permissions_Service, legacy format 1–4), je mit dem dort dokumentierten Ausdruck.
		$wildart = '_rotwild';
		self::add_user_meta( self::USERS['obmann_legacy1'], $prefix . $wildart, 'Süd' );
		$wildart = 'Rehwild Süd';
		self::add_user_meta( self::USERS['obmann_legacy2'], $prefix . ltrim( $wildart, '_' ), 'Talgrund' );
		$wildart = 'damwild';
		self::add_user_meta( self::USERS['obmann_legacy3'], $prefix . ucfirst( $wildart ), 'West' );
		$wildart = '_rotwild';
		self::add_user_meta( self::USERS['obmann_legacy4'], $prefix . ucfirst( ltrim( $wildart, '_' ) ), 'Nord (alt)' );
	}

	// ---------------------------------------------------------------------------------------------
	// Tabellen
	// ---------------------------------------------------------------------------------------------

	private static function seed_tables(): void {
		global $wpdb;
		$p = $wpdb->prefix;

		$wildarten = array(
			array( 1, 'Rotwild', '2025-04-01 08:00:00' ),
			array( 2, 'Damwild', '2025-04-01 08:00:00' ),
			array( 3, 'Rehwild Süd', '2026-04-15 10:00:00' ),
		);
		foreach ( $wildarten as $w ) {
			self::insert(
				$p . 'hgmh_wildarten',
				array( 'id' => $w[0], 'name' => $w[1], 'display_order' => 0, 'is_active' => 1, 'created_at' => $w[2] )
			);
		}

		$meldegruppen = array(
			array( 1, 1, 'Nord', '2025-04-01 08:05:00' ),
			array( 2, 1, 'Süd', '2025-04-01 08:05:00' ),
			array( 3, 1, 'Nord (alt)', '2025-04-01 08:05:00' ),
			array( 4, 2, 'Ost', '2025-04-01 08:05:00' ),
			array( 5, 2, 'West', '2025-04-01 08:05:00' ),
			array( 6, 3, 'Höhenzug', '2026-04-15 10:05:00' ),
			array( 7, 3, 'Talgrund', '2026-04-15 10:05:00' ),
		);
		foreach ( $meldegruppen as $m ) {
			self::insert(
				$p . 'hgmh_meldegruppen',
				array( 'id' => $m[0], 'wildart_id' => $m[1], 'name' => $m[2], 'obmann_user_id' => null, 'is_active' => 1, 'created_at' => $m[3] )
			);
		}

		$jagdbezirke = array(
			array( 1, 0, 'Eichenhain', 'Revier am Nordhang', 1, '2026-04-01 09:00:00' ),
			array( 2, 0, 'Bärental', 'Wald & Feld, Grenze zur Gemeinde Süd', 1, '2026-04-01 09:00:00' ),
			array( 3, 3, 'Alte Mühle', 'Stillgelegt zum 01.10.2026', 0, '2025-04-01 08:10:00' ),
		);
		foreach ( $jagdbezirke as $j ) {
			self::insert(
				$p . 'hgmh_eigenjagdbezirke',
				array( 'id' => $j[0], 'meldegruppe_id' => $j[1], 'name' => $j[2], 'description' => $j[3], 'is_active' => $j[4], 'created_at' => $j[5] )
			);
		}

		$zuordnung = array(
			array( 1, 3, 3, '2026-03-15 10:00:00' ), // von Migration 003 aus meldegruppe_id uebernommen
			array( 2, 1, 1, '2026-04-01 09:10:00' ),
			array( 3, 1, 4, '2026-04-01 09:10:00' ),
			array( 4, 2, 2, '2026-04-01 09:10:00' ),
		);
		foreach ( $zuordnung as $z ) {
			self::insert(
				$p . 'hgmh_jagdbezirk_meldegruppen',
				array( 'id' => $z[0], 'jagdbezirk_id' => $z[1], 'meldegruppe_id' => $z[2], 'created_at' => $z[3] )
			);
		}

		foreach ( self::submissions() as $s ) {
			self::insert( $p . 'hgmh_submissions_v2', $s );
		}

		$history = array(
			array( 1, 4, 'approve', 1005, 'moderator@example.org', 'pending', 'approved', '', '2026-05-25 08:15:00' ),
			array( 2, 7, 'reject', 1001, 'vorstand@example.org', 'pending', 'rejected', 'Doppelte Meldung (siehe WUS 1000103)', '2026-06-22 10:00:00' ),
			array( 3, 20, 'reject', 1005, 'moderator@example.org', 'pending', 'rejected', 'Falsche Wildart – bitte als Rotwild neu melden', '2026-09-21 07:50:00' ),
		);
		foreach ( $history as $h ) {
			self::insert(
				$p . 'hgmh_moderation_history',
				array(
					'id'                   => $h[0],
					'submission_id'        => $h[1],
					'action'               => $h[2],
					'performed_by_user_id' => $h[3],
					'performed_by_email'   => $h[4],
					'old_status'           => $h[5],
					'new_status'           => $h[6],
					'comment'              => $h[7],
					'performed_at'         => $h[8],
				)
			);
		}
	}

	/**
	 * Meldungen. Spalten wie hgmh_submissions_v2; Felder wie die jeweiligen Plugin-Pfade sie setzen:
	 * Obmann/Admin-Formular (insert_submission: notes/internal_note/E-Mail leer, approved),
	 * oeffentliches Formular (create_pending_submission: notes NULL, Token, pending_email),
	 * Verifizierung (verified_at, Token NULL, pending), Moderation (approved_by/approved_at, time_to_approval
	 * in Minuten bzw. approval_comment bei rejected).
	 *
	 * @return array[]
	 */
	private static function submissions(): array {
		$rows = array(
			// id, wildart, bezirk, kategorie, abschussdatum, gemeldet, status, art, wus
			array( 1, 1, 1, 'Schmaltier (AK 1)', '2026-05-02', '2026-05-02 18:12:00', 'approved', 'obmann_rot', '1000101' ),
			array( 2, 1, 1, 'Wildkalb (AK0)', '2026-05-09', '2026-05-09 20:03:00', 'approved', 'obmann_rot', '1000102', array( 'notes' => 'Nachsuche mit Hund' ) ),
			array( 3, 1, 2, 'Hirschkalb (AK 0)', '2026-05-16', '2026-05-17 09:30:00', 'approved', 'admin', '1000103' ),
			array( 4, 1, 2, 'Alttier (AK 2)', '2026-05-23', '2026-05-23 19:45:00', 'approved', 'jaeger.becker@example.org', '',
				array( 'verified_at' => '2026-05-23 19:52:00', 'approved_by_user_id' => 1005, 'approved_at' => '2026-05-25 08:15:00', 'time_to_approval' => 2190 ) ),
			array( 5, 1, 3, 'Schmalspießer (AK1)', '2026-06-06', '2026-06-06 21:10:00', 'approved', 'obmann_legacy4', '1000105' ),
			array( 6, 1, 1, 'Junger Hirsch (AK 2)', '2026-06-13', '2026-06-13 22:01:00', 'pending', 'jaeger.becker@example.org', '',
				array( 'verified_at' => '2026-06-13 22:09:00' ) ),
			array( 7, 1, 2, 'Mittelalter Hirsch (AK 3)', '2026-06-20', '2026-06-20 17:40:00', 'rejected', 'w.schulz@example.org', '',
				array( 'verified_at' => '2026-06-20 17:48:00', 'approved_by_user_id' => 1001, 'approved_at' => '2026-06-22 10:00:00', 'approval_comment' => 'Doppelte Meldung (siehe WUS 1000103)' ) ),
			array( 8, 1, 1, 'Alter Hirsch (AK 4)', '2026-07-04', '2026-07-04 20:20:00', 'pending_email', 'k.wagner@example.org', '',
				array( 'verification_token' => hash( 'sha256', 'ahgmh-fixture-8' ) ) ),
			array( 9, 1, 2, 'Wildkalb (AK0)', '2026-07-11', '2026-07-11 19:05:00', 'email_verified', 'w.schulz@example.org', '',
				array( 'verified_at' => '2026-07-11 19:20:00' ) ),
			array( 10, 1, 1, 'Schmaltier (AK 1)', '2026-07-18', '2026-07-18 18:55:00', 'pending_approval', 'jaeger.becker@example.org', '',
				array( 'verified_at' => '2026-07-18 19:01:00' ) ),
			array( 11, 1, 2, 'Schmaltier (AK 1)', '2026-08-01', '2026-08-01 21:30:00', 'verified', 'k.wagner@example.org', '',
				array( 'verified_at' => '2026-08-01 21:41:00' ) ),
			array( 12, 1, 1, 'Hirschkalb (AK 0)', '2026-08-15', '2026-08-15 19:15:00', 'approved', 'obmann_rot', '1000112',
				array( 'notes' => 'Stück im Bärengrund geborgen, Gewicht 38 kg', 'internal_note' => 'Rücksprache mit Jagdpächter Jürgen Müller wegen Wildschäden nötig' ) ),
			array( 13, 1, 2, 'Alttier (AK 2)', '2026-09-05', '2026-09-05 18:00:00', 'approved', 'obmann_legacy1', '1000113' ),
			array( 14, 1, 1, 'Wildkalb (AK0)', '2026-10-03', '2026-10-03 20:45:00', 'expired', 'k.wagner@example.org', '',
				array( 'updated_at' => '2026-10-05 20:46:00' ) ),
			array( 15, 1, 2, 'Schmalspießer (AK1)', '2026-11-28', '2026-11-28 17:25:00', 'approved', 'admin', '1000115' ),
			array( 16, 2, 1, 'Schmaltier (AK 1)', '2026-05-30', '2026-05-30 18:30:00', 'approved', 'obmann_dam', '2000116' ),
			array( 17, 2, 1, 'Hirschkalb (AK 0)', '2026-06-27', '2026-06-27 19:40:00', 'approved', 'obmann_dam', '' ),
			array( 18, 2, 0, 'Schaufler (AK 2)', '2026-07-25', '2026-07-25 20:10:00', 'approved', 'obmann_legacy3', '2000118' ),
			array( 19, 2, 1, 'Alttier (AK 2)', '2026-08-22', '2026-08-22 21:00:00', 'pending', 'w.schulz@example.org', '',
				array( 'verified_at' => '2026-08-22 21:06:00' ) ),
			array( 20, 2, 1, 'Schmalspießer (AK1)', '2026-09-19', '2026-09-19 18:15:00', 'rejected', 'jaeger.becker@example.org', '',
				array( 'verified_at' => '2026-09-19 18:21:00', 'approved_by_user_id' => 1005, 'approved_at' => '2026-09-21 07:50:00', 'approval_comment' => 'Falsche Wildart – bitte als Rotwild neu melden' ) ),
			array( 21, 2, 0, 'Wildkalb (AK0)', '2026-10-17', '2026-10-17 19:35:00', 'pending_email', 'k.wagner@example.org', '',
				array( 'verification_token' => hash( 'sha256', 'ahgmh-fixture-21' ) ) ),
			array( 22, 3, 0, 'Rehkitz', '2026-06-01', '2026-06-01 06:50:00', 'approved', 'obmann_sonder', '3000122' ),
			array( 23, 3, 0, 'Bock & Jährling', '2026-07-08', '2026-07-08 21:20:00', 'approved', 'obmann_legacy2', '', array( 'notes' => 'Jährling, Gehörn 6 cm' ) ),
			array( 24, 3, 0, 'Schmalreh', '2026-09-12', '2026-09-12 19:00:00', 'pending', 'w.schulz@example.org', '',
				array( 'verified_at' => '2026-09-12 19:07:00' ) ),
			array( 25, 3, 0, 'Bock & Jährling', '2026-10-24', '2026-10-24 17:55:00', 'approved', 'admin', '' ),
			array( 26, 3, 0, 'Schmalreh', '2026-11-14', '2026-11-14 18:40:00', 'approved', 'obmann_sonder', '3000126' ),
		);

		$out = array();
		foreach ( $rows as $r ) {
			$public = false !== strpos( $r[7], '@' );
			$row    = array(
				'id'                    => $r[0],
				'wildart_id'            => $r[1],
				'eigenjagdbezirk_id'    => $r[2],
				'category'              => $r[3],
				'harvest_date'          => $r[4] . ' 00:00:00',
				'wus_number'            => $r[8],
				'notes'                 => $public ? null : '',
				'internal_note'         => '',
				'submitted_by_user_id'  => $public ? 0 : self::USERS[ $r[7] ],
				'submitted_by_email'    => $public ? $r[7] : '',
				'submitted_at'          => $r[5],
				'status'                => $r[6],
				'verification_token'    => null,
				'verified_at'           => null,
				'approved_by_user_id'   => null,
				'approved_at'           => null,
				'approval_comment'      => null,
				'time_to_email_verify'  => null,
				'time_to_approval'      => null,
				'total_processing_time' => null,
				'updated_at'            => null,
			);
			$row = array_merge( $row, $r[9] ?? array() );
			if ( null === $row['updated_at'] ) {
				$row['updated_at'] = max( array_filter( array( $row['submitted_at'], $row['verified_at'], $row['approved_at'] ) ) );
			}
			$out[] = $row;
		}
		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Optionen
	// ---------------------------------------------------------------------------------------------

	private static function seed_options(): void {
		$rotwild = array_combine( self::ROTWILD_CATEGORIES, array( 0, 0, 0, 0, 0, 0, 0, 0 ) );
		$damwild = self::DAMWILD_CATEGORIES;
		$rehwild = self::REHWILD_CATEGORIES;

		$options = array(
			'ahgmh_db_version'                                                  => defined( 'AHGMH_DB_VERSION' ) ? AHGMH_DB_VERSION : '12',
			'ahgmh_species'                                                     => array( 'Rotwild', 'Damwild', 'Rehwild Süd' ),
			'ahgmh_categories_' . sanitize_key( 'Rotwild' )                     => self::ROTWILD_CATEGORIES,
			'ahgmh_categories_' . sanitize_key( 'Damwild' )                     => $damwild,
			'ahgmh_categories_' . sanitize_key( 'Rehwild Süd' )                 => $rehwild,
			'ahgmh_wildart_meldegruppen'                                        => array(
				'Rotwild'     => array( 'Nord', 'Süd', 'Nord (alt)' ),
				'Damwild'     => array( 'Ost', 'West' ),
				'Rehwild Süd' => array( 'Höhenzug', 'Talgrund' ),
			),
			// Wie AHGMH_Wildart_Service::update_global_meldegruppen_list().
			'ahgmh_meldegruppen'                                                => array( 'Nord', 'Süd', 'Nord (alt)', 'Ost', 'West', 'Höhenzug', 'Talgrund' ),
			'ahgmh_limit_modes'                                                 => array(
				'Rotwild' => 'meldegruppen_specific',
				'Damwild' => 'hegegemeinschaft_total',
			),
			// Wie AHGMH_Validation_Service::validate_limits_data() (absint) speichert.
			'ahgmh_wildart_limits'                                              => array(
				'Rotwild' => array(
					'Nord'       => array_combine( self::ROTWILD_CATEGORIES, array( 3, 4, 2, 3, 2, 1, 1, 0 ) ),
					'Süd'        => array_combine( self::ROTWILD_CATEGORIES, array( 2, 2, 3, 2, 1, 1, 0, 1 ) ),
					'Nord (alt)' => array_combine( self::ROTWILD_CATEGORIES, array( 1, 0, 0, 0, 1, 0, 0, 0 ) ),
				),
				'Damwild' => array(
					'gesamt' => array_combine( $damwild, array( 6, 4, 3, 2, 1 ) ),
				),
			),
			// Altes System (ajax_save_category_settings): nur "Rehwild Süd".
			'abschuss_category_limits_' . sanitize_key( 'Rehwild Süd' )         => array_combine( $rehwild, array( 6, 4, 5 ) ),
			'abschuss_category_allow_exceeding_' . sanitize_key( 'Rehwild Süd' ) => array_combine( $rehwild, array( false, true, false ) ),
			// Altes globales System (AHGMH_Form_Handler::save_limits): alle Kategorien aller Wildarten.
			'abschuss_category_limits'                                          => array_merge( $rotwild, array( 'Schaufler (AK 2)' => 0 ), array_combine( $rehwild, array( 6, 4, 5 ) ) ),
			// Altes System (AHGMH_Limits_Service::save_limits, sanitize_text_array → Zeichenketten).
			'ahgmh_limits'                                                      => array( 'Rehwild Süd' => array_combine( $rehwild, array( '6', '4', '5' ) ) ),
		);

		foreach ( $options as $name => $value ) {
			if ( ! update_option( $name, $value ) ) {
				throw new RuntimeException( 'Fixture-Option nicht gespeichert: ' . $name );
			}
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Hilfen
	// ---------------------------------------------------------------------------------------------

	/**
	 * Alle Plugin-Tabellen ({prefix}hgmh_*), sortiert.
	 *
	 * @return string[]
	 */
	private static function plugin_tables(): array {
		global $wpdb;
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'hgmh_' ) . '%' ) );
		sort( $tables, SORT_STRING );
		return $tables;
	}

	/**
	 * Plugin-Optionen direkt aus der Datenbank, nach Namen (Byte-Reihenfolge) sortiert.
	 *
	 * @return array<string, string>
	 */
	private static function plugin_options(): array {
		global $wpdb;
		$where = array();
		foreach ( self::OPTION_PREFIXES as $prefix ) {
			$where[] = $wpdb->prepare( 'option_name LIKE %s', $wpdb->esc_like( $prefix ) . '%' );
		}
		$rows    = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE " . implode( ' OR ', $where ), ARRAY_A ); // phpcs:ignore
		$options = array();
		foreach ( $rows as $row ) {
			$options[ $row['option_name'] ] = $row['option_value'];
		}
		ksort( $options, SORT_STRING );
		return $options;
	}

	/**
	 * @return string[] Spalten des Primaerschluessels (sonst alle Spalten).
	 */
	private static function primary_key( string $table ): array {
		global $wpdb;
		$columns = array();
		foreach ( $wpdb->get_results( "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A ) as $key ) { // phpcs:ignore
			$columns[ (int) $key['Seq_in_index'] ] = $key['Column_name'];
		}
		if ( ! $columns ) {
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore
		}
		ksort( $columns );
		return array_values( $columns );
	}

	private static function quote_identifier( string $name ): string {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}

	private static function encode_row( array $row ): string {
		foreach ( $row as $key => $value ) {
			$row[ $key ] = null === $value ? null : (string) $value;
		}
		return (string) json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function insert( string $table, array $data ): void {
		global $wpdb;
		if ( false === $wpdb->insert( $table, $data ) ) {
			throw new RuntimeException( 'Fixture-Insert in ' . $table . ' fehlgeschlagen: ' . $wpdb->last_error );
		}
	}

	private static function add_user_meta( int $user_id, string $key, string $value ): void {
		global $wpdb;
		self::insert( $wpdb->usermeta, array( 'user_id' => $user_id, 'meta_key' => $key, 'meta_value' => $value ) );
	}
}
