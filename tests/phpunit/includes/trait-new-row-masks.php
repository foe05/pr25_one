<?php
/**
 * Erkennung neu angelegter Zeilen (IDs) und Maskierung als <NEU> in dump_state()-/JSON-Text (R13).
 * AUTO_INCREMENT ueberlebt Rollbacks, die konkreten IDs haengen also von der Test-Reihenfolge ab.
 * Nutzer muessen new_id_columns() liefern: Spalte/JSON-Schluessel => Tabelle (ohne Praefix).
 */
trait AHGMH_New_Row_Masks {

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
}
