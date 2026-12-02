<?php
/**
 * PHPUnit-Bootstrap fuer das Plugin Abschussplan HGMH.
 *
 * Kontext ueber Env AHGMH_TEST_CONTEXT: frontend (Standard) | admin | ajax.
 * WP_ADMIN / DOING_AJAX muessen vor dem WP-Start feststehen, daher laeuft jede Suite
 * in eigenem Prozess (siehe bin/test.sh).
 */

$ahgmh_context = getenv( 'AHGMH_TEST_CONTEXT' ) ?: 'frontend';
if ( in_array( $ahgmh_context, array( 'admin', 'ajax' ), true ) ) {
	define( 'WP_ADMIN', true );
}
if ( 'ajax' === $ahgmh_context ) {
	define( 'DOING_AJAX', true );
}

$ahgmh_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/wp/tests';

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once $ahgmh_tests_dir . '/includes/functions.php';

// Ohne PHPUnit-Abhaengigkeit, daher schon vor dem WP-Start ladbar (Schnappschuss unten braucht sie).
require_once __DIR__ . '/includes/class-normalizer.php';
require_once __DIR__ . '/includes/class-fixtures.php';

/*
 * Deterministische Nonces (pluggable, vor dem Laden von WP definiert), damit Ausgaben
 * in Golden-Master-Tests stabil sind.
 */
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		return 'n' . substr( md5( (string) $action ), 0, 9 );
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return hash_equals( wp_create_nonce( $action ), (string) $nonce ) ? 1 : false;
	}
}

/*
 * Eingefrorene Uhr (R8): bin/test.sh startet phpunit unter libfaketime (FAKETIME="2026-12-01 10:00:00",
 * TZ=UTC), PHP-time() steht also still. MySQL bekommt dieselbe Zeit per "SET timestamp", damit
 * NOW()/CURRENT_TIMESTAMP (Spalten-Defaults, ON UPDATE) passen. "SET timestamp" gilt nur fuer die
 * Sitzung, und WP_UnitTestCase::set_up_before_class() verbindet je Testklasse neu ($wpdb->db_connect()).
 * Deshalb wird es vor der ersten Abfrage JEDER Verbindung gesetzt (also auch schon vor dem
 * Zuruecksetzen/Aktivieren unten) – direkt per mysqli, ohne $wpdb-Zustand zu veraendern.
 */
tests_add_filter(
	'query',
	static function ( $query ) {
		static $frozen_dbh = null; // Referenz halten, damit eine neue Verbindung sicher ein anderes Objekt ist.
		global $wpdb;
		if ( isset( $wpdb->dbh ) && $wpdb->dbh instanceof mysqli && $wpdb->dbh !== $frozen_dbh ) {
			mysqli_query( $wpdb->dbh, 'SET timestamp = ' . time() );
			$frozen_dbh = $wpdb->dbh;
		}
		return $query;
	},
	0
);

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require WP_PLUGIN_DIR . '/abschussplan-hgmh/abschussplan-hgmh.php';
	}
);

// Nach dem WP-Start: Plugin-Zustand zuruecksetzen und Aktivierung ausfuehren.
tests_add_filter(
	'setup_theme',
	static function () {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'hgmh_' ) . '%' ) ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore
		}
		foreach ( array( 'ahgmh_', 'hgmh_', 'abschuss_' ) as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore
		}
		do_action( 'activate_abschussplan-hgmh/abschussplan-hgmh.php' );

		// Schnappschuss direkt nach der Aktivierung (SchemaTest), unabhaengig von Testreihenfolge und Seeds.
		$GLOBALS['ahgmh_activation_snapshot'] = array(
			'schema'  => AHGMH_Test_Fixtures::dump_schema(),
			'options' => AHGMH_Test_Fixtures::dump_options(),
		);
	}
);

require $ahgmh_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/includes/trait-golden.php';
require_once __DIR__ . '/includes/trait-real-tables.php';
require_once __DIR__ . '/includes/trait-new-row-masks.php';
require_once __DIR__ . '/includes/class-testcase.php';
require_once __DIR__ . '/includes/class-ajax-testcase.php';
