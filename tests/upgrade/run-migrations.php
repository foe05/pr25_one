<?php
/**
 * Fuehrt alle Migrationen so aus, wie die Migrationsseite des Plugins sie ausloest (bin/test-upgrade.sh,
 * Variante 2): je Migration ein Klick auf "Ausführen" = AJAX ahgmh_run_migration mit target_version = <Version>,
 * also in ajax_run_migration() `( new AHGMH_Migration_Manager() )->migrate_to( $target_version )`, aufsteigend.
 * (Der Knopf "Alle ausführen" sendet target_version null -> intval('') = 0 und fuehrt nichts aus.)
 *
 * Aufruf: `wp eval-file tests/upgrade/run-migrations.php --context=admin --user=admin`.
 * STDOUT: je Aufruf "migrate_to(N) => <JSON des Ergebnisses>" (so liefert ajax_run_migration es an die Seite).
 * error_log-Zeilen (Protokoll der Migrationen, PHP-Meldungen, wpdb-Fehler ohne "made by ...") gehen in die Datei
 * aus AHGMH_UPGRADE_NOTICES (sonst STDERR). Beides durch AHGMH_Test_Normalizer::normalize().
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/phpunit/includes/class-normalizer.php';

if ( ! class_exists( 'AHGMH_Migration_Manager' ) ) {
	WP_CLI::error( 'AHGMH_Migration_Manager ist nicht geladen.' );
}

$ahgmh_log     = (string) tempnam( sys_get_temp_dir(), 'ahgmh-migration-log' );
$ahgmh_old_log = ini_set( 'error_log', $ahgmh_log );
$ahgmh_out     = '';
$ahgmh_list    = new AHGMH_Migration_Manager();
foreach ( array_keys( $ahgmh_list->get_available_migrations() ) as $ahgmh_version ) {
	$ahgmh_result = ( new AHGMH_Migration_Manager() )->migrate_to( $ahgmh_version );
	$ahgmh_out   .= 'migrate_to(' . $ahgmh_version . ') => ' . json_encode( $ahgmh_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
}
ini_set( 'error_log', false === $ahgmh_old_log ? '' : $ahgmh_old_log );

$ahgmh_lines = array();
foreach ( preg_split( '/^\[[^\]\n]*\] /m', (string) file_get_contents( $ahgmh_log ), -1, PREG_SPLIT_NO_EMPTY ) as $ahgmh_entry ) {
	$ahgmh_lines[] = preg_replace( '/ made by .*$/', '', trim( preg_replace( '/\s+/', ' ', $ahgmh_entry ) ) );
}
unlink( $ahgmh_log );
$ahgmh_notices = AHGMH_Test_Normalizer::normalize( $ahgmh_lines ? implode( "\n", $ahgmh_lines ) . "\n" : "(keine)\n" );

$ahgmh_file = getenv( 'AHGMH_UPGRADE_NOTICES' );
if ( $ahgmh_file ) {
	file_put_contents( $ahgmh_file, $ahgmh_notices );
} else {
	fwrite( STDERR, $ahgmh_notices );
}
echo AHGMH_Test_Normalizer::normalize( $ahgmh_out ); // phpcs:ignore
