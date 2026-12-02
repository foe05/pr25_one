<?php
/**
 * Beispieldaten im Speicherformat von Plugin-Version 2.5.1 (ZIP aus Commit 322ed26,
 * wp-content/plugins/250921_abschussplan-hgmh_V2_5_1.zip; Header "Version: 2.5.0", Konstante 2.4.0).
 *
 * Aufruf (bin/test-upgrade.sh): `wp eval-file tests/upgrade/seed-2.5.1.php --user=admin`, waehrend 2.5.1
 * aktiv ist (Aktivierung hat wp_ahgmh_submissions, wp_ahgmh_jagdbezirke mit den 3 Standard-Jagdbezirken,
 * wp_ahgmh_meldegruppen_config und wp_ahgmh_meldegruppen_limits angelegt). Laeuft genau einmal je frischer
 * Installation; IDs sind dadurch fest (Benutzer 2-7, Jagdbezirke 4-7, Meldungen 1-17).
 *
 * Wo 2.5.1 eine Speicherfunktion ohne AJAX-Ausgabe hat, wird sie benutzt (insert_jagdbezirk,
 * save_wildart_jagdbezirk, insert_submission, update_submission, AHGMH_Permissions_Service::
 * assign_user_to_meldegruppe). Die Optionen schreiben in 2.5.1 nur AJAX-Handler (wp_send_json beendet den
 * Prozess); deren Speicherlogik ist unten mit Quelle nachgebaut.
 *
 * Abgedeckt:
 * - Wildarten (Option ahgmh_species, wie ahgmh_emergency_create_wildart: Standard Rotwild/Damwild + neue
 *   Wildart "Rehwild Süd" mit Umlaut/Leerzeichen) und Kategorien je Wildart (ahgmh_categories_{sanitize_key}).
 * - Meldegruppen je Wildart (Option ahgmh_wildart_meldegruppen, ahgmh_emergency_save_meldegruppen).
 * - Jagdbezirke (Tabelle wp_ahgmh_jagdbezirke): 3 Standardeintraege der Aktivierung, global angelegte
 *   (wildart NULL, einer ungueltig), ein wildartspezifischer (Damwild).
 * - Limits: Limit-Modus je Wildart (ahgmh_limit_modes, ahgmh_emergency_toggle_limit_mode),
 *   ahgmh_wildart_limits wie ahgmh_emergency_save_limits + saveLimits() in admin-modern.js speichern
 *   (Meldegruppen-Spalten UND die versteckte Gesamt-Tabelle unter dem Schluessel 'total', leere Felder = 0);
 *   "Rehwild Süd" nur im alten Options-System (abschuss_category_limits_{key},
 *   abschuss_category_allow_exceeding_{key}, AHGMH_Form_Handler::save_species_limits) und globale
 *   abschuss_category_limits (AHGMH_Form_Handler::save_limits).
 * - Meldungen (wp_ahgmh_submissions, field1 Datum, field2 Kategorie, field3 WUS, field4 Bemerkung,
 *   field5 Meldegruppe bzw. Jagdbezirk): 2.5.1-Formular speichert in field5 die Meldegruppe; aeltere 2.x-Formulare
 *   den Jagdbezirk (die Abfragen von 2.5.1 joinen field5 weiterhin auf jagdbezirke.jagdbezirk) – beides kommt vor.
 *   Dazu: Kategorie, die bei Damwild nicht konfiguriert ist; Wildart, die nicht mehr in ahgmh_species steht;
 *   Meldung im ungueltigen Jagdbezirk; Meldung im Vormonat und am (eingefrorenen) heutigen Tag.
 *   2.5.1 kennt keinen Status (keine Spalte) – "Meldungen in mehreren Status" gibt es in diesem Format nicht.
 * - Obmann-Zuweisungen (User-Meta): kanonisch per 2.5.1 (ahgmh_assigned_meldegruppe_rotwild, ..._rehwildsd),
 *   Format 1 '_rotwild' (Obmann-Tabelle liefert SUBSTRING(meta_key, 27), assign_user_to_meldegruppe('_rotwild')
 *   speichert ...__rotwild) sowie die vor 2.5.1 geschriebenen Formate 2 (roher Name mit Leerzeichen/Umlaut)
 *   und 3 (ucfirst) direkt als User-Meta.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb;

if ( ! class_exists( 'AHGMH_Database_Handler' ) || ! class_exists( 'AHGMH_Permissions_Service' ) ) {
	WP_CLI::error( 'Plugin 2.5.1 ist nicht geladen.' );
}
if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'ahgmh_submissions' ) ) ) {
	WP_CLI::error( 'Tabelle ' . $wpdb->prefix . 'ahgmh_submissions fehlt (2.5.1 nicht aktiviert?).' );
}
if ( 0 !== (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ahgmh_submissions" ) ) {
	WP_CLI::error( 'Seed laeuft nur auf einer frischen Installation.' );
}
if ( ! AHGMH_Permissions_Service::is_vorstand( get_current_user_id() ) ) {
	WP_CLI::error( 'Seed braucht --user=admin (2.5.1 prueft beim Zuweisen der Obmaenner is_vorstand).' );
}

$ahgmh_db = abschussplan_hgmh()->database;

/**
 * @param mixed $ok
 */
function ahgmh_seed_check( $ok, string $what ): void {
	global $wpdb;
	if ( false === $ok || null === $ok || 0 === $ok ) {
		WP_CLI::error( 'Seed fehlgeschlagen: ' . $what . ( $wpdb->last_error ? ' (' . $wpdb->last_error . ')' : '' ) );
	}
}

// -------------------------------------------------------------------------------------------------
// Benutzer (wp_insert_user; auf der frischen Installation IDs 2-7 nach admin = 1)
// -------------------------------------------------------------------------------------------------

$ahgmh_users = array(
	// login => display_name
	'obmann_rot'  => 'Otto Rot',
	'obmann_dam'  => 'Dora Dam',
	'obmann_sued' => 'Jörg Süß',
	'obmann_reh'  => 'Rita Reh',
	'obmann_alt'  => 'Alt Zwei',
	'besucher'    => 'Bernd Besucher',
);
$ahgmh_uid = array( 'admin' => 1 );
foreach ( $ahgmh_users as $login => $name ) {
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => 'upgrade-test',
			'user_email'   => $login . '@example.org',
			'display_name' => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Benutzer ' . $login . ': ' . $id->get_error_message() );
	}
	$ahgmh_uid[ $login ] = (int) $id;
}

// -------------------------------------------------------------------------------------------------
// Wildarten, Kategorien, Meldegruppen (Optionen)
// -------------------------------------------------------------------------------------------------

$ahgmh_rotwild = array(
	'Wildkalb (AK0)',
	'Schmaltier (AK 1)',
	'Alttier (AK 2)',
	'Hirschkalb (AK 0)',
	'Schmalspießer (AK1)',
	'Junger Hirsch (AK 2)',
	'Mittelalter Hirsch (AK 3)',
	'Alter Hirsch (AK 4)',
);
$ahgmh_damwild = array( 'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)', 'Schmalspießer (AK1)', 'Schaufler (AK 2)' );
$ahgmh_rehwild = array( 'Rehkitz', 'Schmalreh', 'Bock & Jährling' );

// ahgmh_emergency_create_wildart: fehlt die Option, Start mit Rotwild/Damwild, neue Wildart anhaengen.
update_option( 'ahgmh_species', array( 'Rotwild', 'Damwild', 'Rehwild Süd' ) );

// ahgmh_emergency_save_categories: array_map('sanitize_text_field', $_POST['categories']).
update_option( 'ahgmh_categories_' . sanitize_key( 'Rotwild' ), array_map( 'sanitize_text_field', $ahgmh_rotwild ) );
update_option( 'ahgmh_categories_' . sanitize_key( 'Damwild' ), array_map( 'sanitize_text_field', $ahgmh_damwild ) );
update_option( 'ahgmh_categories_' . sanitize_key( 'Rehwild Süd' ), array_map( 'sanitize_text_field', $ahgmh_rehwild ) );

// ahgmh_emergency_save_meldegruppen: $opt[$wildart] = array_map('sanitize_text_field', $_POST['meldegruppen']).
$ahgmh_meldegruppen = array(
	'Rotwild'     => array( 'Nord', 'Süd', 'Nord (alt)' ),
	'Damwild'     => array( 'Ost', 'West' ),
	'Rehwild Süd' => array( 'Höhenzug', 'Talgrund' ),
);
$opt = get_option( 'ahgmh_wildart_meldegruppen', array() );
foreach ( $ahgmh_meldegruppen as $wildart => $gruppen ) {
	$opt[ $wildart ] = array_map( 'sanitize_text_field', $gruppen );
	update_option( 'ahgmh_wildart_meldegruppen', $opt );
}

// -------------------------------------------------------------------------------------------------
// Limits
// -------------------------------------------------------------------------------------------------

// ahgmh_emergency_toggle_limit_mode: $modes[$wildart] = $mode ("Rehwild Süd" nie umgeschaltet).
$modes = get_option( 'ahgmh_limit_modes', array() );
$modes['Rotwild'] = 'meldegruppen_specific';
update_option( 'ahgmh_limit_modes', $modes );
$modes['Damwild'] = 'hegegemeinschaft_total';
update_option( 'ahgmh_limit_modes', $modes );

/*
 * saveLimits() (admin-modern.js) sammelt ALLE .limit-input-Felder der Seite: die Meldegruppen-Matrix
 * (Zeile je Kategorie, Spalte je Meldegruppe; data-meldegruppe = Name) und die Gesamt-Tabelle
 * (data-meldegruppe="total"); die jeweils nicht aktive Tabelle ist leer -> parseInt('') || 0 = 0.
 * ahgmh_emergency_save_limits speichert intval() unter $all[$wildart].
 */
$ahgmh_save_limits = static function ( string $wildart, array $categories, array $by_group ) {
	$limits = array();
	foreach ( $categories as $i => $category ) {
		foreach ( $by_group as $gruppe => $values ) {
			$limits[ sanitize_text_field( $gruppe ) ][ sanitize_text_field( $category ) ] = intval( $values[ $i ] );
		}
	}
	$all             = get_option( 'ahgmh_wildart_limits', array() );
	$all[ $wildart ] = $limits;
	update_option( 'ahgmh_wildart_limits', $all );
};
$ahgmh_save_limits(
	'Rotwild',
	$ahgmh_rotwild,
	array(
		'Nord'       => array( 3, 4, 2, 3, 2, 1, 1, 0 ),
		'Süd'        => array( 2, 2, 3, 2, 1, 1, 0, 1 ),
		'Nord (alt)' => array( 1, 0, 0, 0, 1, 0, 0, 0 ),
		'total'      => array( 0, 0, 0, 0, 0, 0, 0, 0 ),
	)
);
$ahgmh_save_limits(
	'Damwild',
	$ahgmh_damwild,
	array(
		'Ost'   => array( 0, 0, 0, 0, 0 ),
		'West'  => array( 0, 0, 0, 0, 0 ),
		'total' => array( 6, 4, 3, 2, 1 ),
	)
);

// Altes System je Wildart (AHGMH_Form_Handler::save_species_limits): max(0, intval()) bzw. bool je Kategorie.
update_option( 'abschuss_category_limits_' . sanitize_key( 'Rehwild Süd' ), array_combine( $ahgmh_rehwild, array( 6, 4, 5 ) ) );
update_option( 'abschuss_category_allow_exceeding_' . sanitize_key( 'Rehwild Süd' ), array_combine( $ahgmh_rehwild, array( false, true, false ) ) );

// Altes globales System (AHGMH_Form_Handler::save_limits): alle Kategorien aller Wildarten (array_unique), intval.
$global = array();
foreach ( array_unique( array_merge( $ahgmh_rotwild, $ahgmh_damwild, $ahgmh_rehwild ) ) as $category ) {
	$global[ $category ] = 0;
}
$global = array_merge( $global, array_combine( $ahgmh_rehwild, array( 6, 4, 5 ) ) );
update_option( 'abschuss_category_limits', $global );

// -------------------------------------------------------------------------------------------------
// Jagdbezirke (wp_ahgmh_jagdbezirke; IDs 1-3 = Standardeintraege der Aktivierung)
// -------------------------------------------------------------------------------------------------

ahgmh_seed_check( $ahgmh_db->insert_jagdbezirk( array( 'jagdbezirk' => 'Eichenhain', 'meldegruppe' => 'Nord', 'ungueltig' => 0, 'bemerkung' => 'Revier am Nordhang' ) ), 'Jagdbezirk Eichenhain' );
ahgmh_seed_check( $ahgmh_db->insert_jagdbezirk( array( 'jagdbezirk' => 'Bärental', 'meldegruppe' => 'Süd', 'ungueltig' => 0, 'bemerkung' => 'Wald & Feld, Grenze zur Gemeinde Süd' ) ), 'Jagdbezirk Bärental' );
ahgmh_seed_check( $ahgmh_db->insert_jagdbezirk( array( 'jagdbezirk' => 'Alte Mühle', 'meldegruppe' => 'Nord (alt)', 'ungueltig' => 1, 'bemerkung' => 'Stillgelegt zum 01.10.2026' ) ), 'Jagdbezirk Alte Mühle' );
ahgmh_seed_check( $ahgmh_db->save_wildart_jagdbezirk( 'Damwild', array( 'jagdbezirk' => 'Hirschgrund', 'meldegruppe' => 'Ost', 'bemerkung' => '' ) ), 'Jagdbezirk Hirschgrund' );

// -------------------------------------------------------------------------------------------------
// Meldungen (wp_ahgmh_submissions)
// -------------------------------------------------------------------------------------------------

$ahgmh_submissions = array(
	// Wildart, field1 Datum, field2 Kategorie, field3 WUS, field4 Bemerkung, field5, Benutzer, created_at
	array( 'Rotwild', '2026-05-02', 'Schmaltier (AK 1)', '1000101', '', 'Eichenhain', 'obmann_rot', '2026-05-02 18:12:00' ),
	array( 'Rotwild', '2026-05-09', 'Wildkalb (AK0)', '', 'Nachsuche mit Hund', 'Eichenhain', 'obmann_rot', '2026-05-09 20:03:00' ),
	array( 'Rotwild', '2026-05-16', 'Hirschkalb (AK 0)', '1000103', '', 'Bärental', 'admin', '2026-05-17 09:30:00' ),
	array( 'Rotwild', '2026-06-06', 'Schmalspießer (AK1)', '1000104', '', 'Alte Mühle', 'obmann_sued', '2026-06-06 21:10:00' ),
	array( 'Rotwild', '2026-06-13', 'Junger Hirsch (AK 2)', '', '', 'Jagdbezirk 1', 'admin', '2026-06-13 22:01:00' ),
	array( 'Rotwild', '2026-08-15', 'Alttier (AK 2)', '1000106', 'Stück im Bärengrund geborgen, Gewicht 38 kg', 'Nord', 'obmann_rot', '2026-08-15 19:15:00' ),
	array( 'Rotwild', '2026-09-05', 'Schmaltier (AK 1)', '', '', 'Süd', 'obmann_sued', '2026-09-05 18:00:00' ),
	array( 'Rotwild', '2026-11-30', 'Alter Hirsch (AK 4)', '1000108', '', 'Nord (alt)', 'admin', '2026-11-30 20:00:00' ),
	array( 'Rotwild', '2026-12-01', 'Wildkalb (AK0)', '', '', 'Nord', 'obmann_rot', '2026-12-01 08:30:00' ),
	array( 'Damwild', '2026-05-30', 'Schmaltier (AK 1)', '2000110', '', 'Hirschgrund', 'obmann_dam', '2026-05-30 18:30:00' ),
	array( 'Damwild', '2026-06-27', 'Schaufler (AK 2)', '', '', 'Ost', 'obmann_dam', '2026-06-27 19:40:00' ),
	array( 'Damwild', '2026-07-25', 'Hirschkalb (AK 0)', '', '', 'Eichenhain', 'admin', '2026-07-25 20:10:00' ),
	array( 'Damwild', '2026-10-17', 'Alttier (AK 2)', '', '', 'West', 'admin', '2026-10-17 19:35:00' ),
	array( 'Rehwild Süd', '2026-06-01', 'Rehkitz', '3000114', '', 'Höhenzug', 'obmann_reh', '2026-06-01 06:50:00' ),
	array( 'Rehwild Süd', '2026-07-08', 'Bock & Jährling', '', 'Jährling, Gehörn 6 cm', 'Talgrund', 'obmann_reh', '2026-07-08 21:20:00' ),
	array( 'Rehwild Süd', '2026-09-12', 'Schmalreh', '', '', 'Jagdbezirk 2', 'admin', '2026-09-12 19:00:00' ),
	array( 'Wildschwein', '2026-10-24', 'Frischling', '', '', 'Eichenhain', 'admin', '2026-10-24 17:55:00' ),
);
foreach ( $ahgmh_submissions as $i => $s ) {
	$id = $ahgmh_db->insert_submission(
		array(
			'user_id'      => $ahgmh_uid[ $s[6] ],
			'game_species' => $s[0],
			'field1'       => $s[1],
			'field2'       => $s[2],
			'field3'       => $s[3],
			'field4'       => $s[4],
			'field5'       => $s[5],
		)
	);
	ahgmh_seed_check( $id, 'Meldung ' . ( $i + 1 ) );
	// created_at hat in 2.5.1 nur den Spalten-Default (Speicherzeitpunkt); hier der Zeitpunkt der Meldung.
	ahgmh_seed_check( $ahgmh_db->update_submission( $id, array( 'created_at' => $s[7] ) ), 'created_at Meldung ' . $id );
}

// -------------------------------------------------------------------------------------------------
// Obmann-Zuweisungen (User-Meta)
// -------------------------------------------------------------------------------------------------

// Kanonisch per 2.5.1 (raeumt vorher alle Varianten weg, add_user_meta unique).
ahgmh_seed_check( AHGMH_Permissions_Service::assign_user_to_meldegruppe( $ahgmh_uid['obmann_rot'], 'Rotwild', 'Nord' ), 'Zuweisung obmann_rot' );
ahgmh_seed_check( AHGMH_Permissions_Service::assign_user_to_meldegruppe( $ahgmh_uid['obmann_reh'], 'Rehwild Süd', 'Höhenzug' ), 'Zuweisung obmann_reh' );
// Format 1: Wildart '_rotwild' aus der Obmann-Tabelle (SUBSTRING(meta_key, 27)) -> Schluessel ...__rotwild.
ahgmh_seed_check( AHGMH_Permissions_Service::assign_user_to_meldegruppe( $ahgmh_uid['obmann_sued'], '_rotwild', 'Süd' ), 'Zuweisung obmann_sued' );
// Vor 2.5.1 geschrieben (2.5.1 liest nur den kanonischen Schluessel): Format 3 ucfirst, Format 2 roher Name.
ahgmh_seed_check( add_user_meta( $ahgmh_uid['obmann_dam'], 'ahgmh_assigned_meldegruppe_' . ucfirst( 'damwild' ), 'Ost' ), 'Zuweisung obmann_dam' );
ahgmh_seed_check( add_user_meta( $ahgmh_uid['obmann_alt'], 'ahgmh_assigned_meldegruppe_' . ltrim( 'Rehwild Süd', '_' ), 'Talgrund' ), 'Zuweisung obmann_alt' );

wp_cache_flush();
WP_CLI::success(
	sprintf(
		'2.5.1-Daten angelegt: %d Benutzer, %d Jagdbezirke, %d Meldungen.',
		count( $ahgmh_uid ),
		(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ahgmh_jagdbezirke" ),
		(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ahgmh_submissions" )
	)
);
