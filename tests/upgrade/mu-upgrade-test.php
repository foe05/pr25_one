<?php
/**
 * Must-use-Plugin NUR fuer die Upgrade-Testinstallation (bin/test-upgrade.sh kopiert es nach
 * wp-content/mu-plugins/). Gehoert nicht zum Plugin und aendert dessen Verhalten nicht:
 *
 * - MySQL-Uhr: bin/test-upgrade.sh startet jeden WP-CLI-Aufruf unter libfaketime (PHP-time() steht auf
 *   2026-12-01 10:00:00 UTC). MySQL bekommt dieselbe Zeit per "SET timestamp" fuer jede Verbindung,
 *   damit Spalten-Defaults (CURRENT_TIMESTAMP, ON UPDATE) in allen Plugin-Staenden gleich sind
 *   (wie tests/phpunit/bootstrap.php).
 * - Keine Mails: im Container laeuft kein MTA. pre_wp_mail kurzschliessen; wp_mail() liefert false
 *   (wie ein still gescheiterter Versand), der Versuch wird auf STDERR protokolliert.
 */

add_filter(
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

add_filter(
	'pre_wp_mail',
	static function ( $return, $atts ) {
		$to = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : (string) $atts['to'];
		fwrite( STDERR, 'ahgmh-upgrade-test: wp_mail unterdrueckt (an ' . $to . ', Betreff ' . (string) $atts['subject'] . ")\n" );
		return false;
	},
	10,
	2
);
