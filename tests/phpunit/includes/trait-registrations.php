<?php
/**
 * Hilfen fuer die Registrierungs-Goldens: erkennt Plugin-Callbacks am Dateipfad und listet nur
 * WAS registriert ist (Hook, Prioritaet, Anzahl, Slugs, Handles), nie WELCHE Klasse/Methode.
 */
trait AHGMH_Registrations {

	protected function plugin_dir(): string {
		return wp_normalize_path( WP_PLUGIN_DIR . '/abschussplan-hgmh/' );
	}

	protected function is_plugin_callback( $callback ): bool {
		try {
			if ( is_string( $callback ) && false === strpos( $callback, '::' ) ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( $callback instanceof Closure ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( is_string( $callback ) ) {
				$ref = new ReflectionMethod( $callback );
			} elseif ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return false;
			}
		} catch ( ReflectionException $e ) {
			return false;
		}
		$file = $ref->getFileName();
		return $file && 0 === strpos( wp_normalize_path( $file ), $this->plugin_dir() );
	}

	/** Zeilen "hook prioritaet anzahl" fuer alle Hooks mit Praefix, gezaehlt werden nur Plugin-Callbacks. */
	protected function hook_lines( string $prefix ): array {
		$lines = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $obj ) {
			if ( 0 !== strpos( $hook, $prefix ) ) {
				continue;
			}
			foreach ( $obj->callbacks as $priority => $cbs ) {
				$n = 0;
				foreach ( $cbs as $cb ) {
					if ( $this->is_plugin_callback( $cb['function'] ) ) {
						$n++;
					}
				}
				if ( $n ) {
					$lines[] = sprintf( '%s %d %d', $hook, $priority, $n );
				}
			}
		}
		sort( $lines, SORT_STRING );
		return $lines;
	}

	/** Eingereihte Skript-/Style-Handles (ohne Basis-Handles) mit src und localize-Objektnamen. */
	protected function enqueue_report( callable $fire, array $baseline = array() ): array {
		$lines = array();
		$out   = array( 'scripts' => array(), 'styles' => array() );
		// Frische Instanzen: sonst addieren sich localize-Daten und Queues ueber mehrere Aufrufe.
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		$GLOBALS['wp_styles']  = new WP_Styles();
		$fire();
		foreach ( array( 'scripts' => wp_scripts(), 'styles' => wp_styles() ) as $kind => $deps ) {
			foreach ( $deps->queue as $handle ) {
				if ( isset( $baseline[ $kind ][ $handle ] ) ) {
					continue;
				}
				$reg  = $deps->registered[ $handle ] ?? null;
				$line = $handle . ' | ' . ( $reg ? ( is_string( $reg->src ) ? $reg->src : '' ) : '(nicht registriert)' );
				if ( 'scripts' === $kind && $reg ) {
					$data = $deps->get_data( $handle, 'data' );
					if ( is_string( $data ) && preg_match_all( '/var\s+([A-Za-z0-9_$]+)\s*=/', $data, $m ) ) {
						$names = $m[1];
						sort( $names );
						$line .= ' | localize: ' . implode( ',', $names );
					}
					$line .= $reg->extra['group'] ?? null ? ' | footer' : '';
				}
				$out[ $kind ][ $handle ] = $line;
			}
		}
		return $out;
	}

	protected function format_report( array $rep ): string {
		$text = '';
		foreach ( $rep as $kind => $items ) {
			ksort( $items );
			$text .= '  ' . $kind . ":\n";
			foreach ( $items as $line ) {
				$text .= '    ' . $line . "\n";
			}
		}
		return $text;
	}

	protected function enqueue_baseline( callable $fire ): array {
		$rep = $this->enqueue_report( $fire );
		return array(
			'scripts' => $rep['scripts'],
			'styles'  => $rep['styles'],
		);
	}
}
