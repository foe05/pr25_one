<?php
/**
 * Normalisiert Ausgaben fuer Golden-Dateien.
 *
 * Ersetzt bewusst NUR: den Wert von AHGMH_PLUGIN_VERSION (<PLUGIN_VERSION>), $wp_version (<WP_VERSION>),
 * das heutige Datum in Y-m-d, d.m.Y und d.m.y (<HEUTE>) und eine Uhrzeit H:i:s oder H:i direkt hinter
 * <HEUTE> (getrennt durch Leerzeichen oder "T") durch <ZEIT>. Alles andere bleibt unveraendert
 * (Nonces sind bereits im Bootstrap deterministisch). Unter bin/test.sh ist die Uhr ohnehin auf
 * 2026-12-01 10:00:00 UTC eingefroren (R8); die Ersetzung haelt Goldens zusaetzlich lesbar.
 *
 * Ohne PHPUnit-Abhaengigkeit (auch per `wp eval-file` nutzbar).
 */
final class AHGMH_Test_Normalizer {

	public static function normalize( string $s ): string {
		global $wp_version;

		if ( defined( 'AHGMH_PLUGIN_VERSION' ) && '' !== (string) AHGMH_PLUGIN_VERSION ) {
			$s = str_replace( (string) AHGMH_PLUGIN_VERSION, '<PLUGIN_VERSION>', $s );
		}
		if ( ! empty( $wp_version ) ) {
			$s = str_replace( (string) $wp_version, '<WP_VERSION>', $s );
		}

		foreach ( self::today_strings() as $today ) {
			$s = preg_replace( '/(?<!\d)' . preg_quote( $today, '/' ) . '(?!\d)/', '<HEUTE>', $s );
		}

		return preg_replace( '/<HEUTE>([ T])\d{2}:\d{2}(?::\d{2})?(?![\d:])/', '<HEUTE>$1<ZEIT>', $s );
	}

	/**
	 * JSON dekodieren, lesbar neu kodieren und normalisieren. Ungueltiges JSON bleibt (normalisiert) erhalten.
	 */
	public static function json( string $raw ): string {
		$data = json_decode( $raw );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return self::normalize( $raw );
		}
		return self::normalize( (string) json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Heutiges Datum (UTC und Website-Zeitzone) in den drei Formaten; laengere Formate zuerst.
	 *
	 * @return string[]
	 */
	private static function today_strings(): array {
		$formats    = array( 'Y-m-d', 'd.m.Y', 'd.m.y' );
		$timestamps = array( time() );
		if ( function_exists( 'current_time' ) ) {
			$timestamps[] = (int) current_time( 'timestamp' ); // Website-Zeitzone.
		}

		$out = array();
		foreach ( $formats as $format ) {
			foreach ( $timestamps as $ts ) {
				$out[] = gmdate( $format, $ts );
			}
		}
		return array_values( array_unique( $out ) );
	}
}
