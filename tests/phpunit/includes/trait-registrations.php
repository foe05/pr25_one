<?php
/**
 * Hilfen fuer die Registrierungs-Goldens: erkennt Plugin-Callbacks am Dateipfad und listet nur
 * WAS registriert ist (Hook, Prioritaet, Anzahl, Slugs, Handles), nie WELCHE Klasse/Methode.
 */
trait AHGMH_Registrations {

	protected function plugin_dir(): string {
		return wp_normalize_path( WP_PLUGIN_DIR . '/abschussplan-hgmh/' );
	}

	/** true/false; null, wenn der Callback nicht aufloesbar ist (dann kann nicht entschieden werden). */
	protected function plugin_callback_state( $callback ): ?bool {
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
				return null;
			}
		} catch ( ReflectionException $e ) {
			return null;
		}
		$file = $ref->getFileName();
		return $file && 0 === strpos( wp_normalize_path( $file ), $this->plugin_dir() );
	}

	protected function is_plugin_callback( $callback ): bool {
		return true === $this->plugin_callback_state( $callback );
	}

	/**
	 * Zeilen "hook prioritaet anzahl" fuer alle Hooks mit Praefix ('' = alle Hooks), gezaehlt werden nur
	 * Plugin-Callbacks.
	 */
	protected function hook_lines( string $prefix ): array {
		$lines = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $obj ) {
			// strpos() mit leerem Suchtext warnt unter PHP 7.4, daher '' gesondert.
			if ( '' !== $prefix && 0 !== strpos( (string) $hook, $prefix ) ) {
				continue;
			}
			foreach ( $obj->callbacks as $priority => $cbs ) {
				$n = 0;
				foreach ( $cbs as $cb ) {
					$state = $this->plugin_callback_state( $cb['function'] );
					// Kern-Handler sind reine Funktionsnamen (z. B. _wp_ajax_add_hierarchical_term), deren Datei
					// nicht geladen ist; Methoden/Closures (Plugin) muessen aufloesbar sein.
					$core_fn = is_string( $cb['function'] ) && false === strpos( $cb['function'], '::' );
					if ( null === $state && ! $core_fn && 0 === strpos( $hook, 'wp_ajax_' ) ) {
						$this->fail( 'Nicht aufloesbarer Callback auf ' . $hook . ' (Prioritaet ' . $priority . ')' );
					}
					if ( true === $state ) {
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

	/**
	 * Referenztext aller Hooks mit Plugin-Callbacks (nicht nur wp_ajax_*): schuetzt auch Cron-, init-, admin_init-,
	 * rest_api_init-, Shortcode-Asset- und Aktivierungs-Hooks. Nennt nie Klasse/Methode.
	 */
	protected function all_hooks_text(): string {
		$lines = $this->hook_lines( '' );
		return count( $lines ) . " Hook-Prioritaeten (hook prioritaet anzahl_callbacks)\n" . implode( "\n", $lines ) . "\n";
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
				$reg = $deps->registered[ $handle ] ?? null;
				$src = $reg && is_string( $reg->src ) ? $reg->src : '';
				// Nur Plugin-Handles: Praefix ahgmh-, src im Plugin-Ordner oder vom CDN des Plugins.
				// Kern-Handles (jquery, wp-block-library ...) fehlen bewusst: nicht eindeutig dem Plugin zuzuordnen.
				$own = 0 === strpos( $handle, 'ahgmh-' )
					|| false !== strpos( $src, '/plugins/abschussplan-hgmh/' )
					|| false !== strpos( $src, '//cdn.jsdelivr.net/' );
				if ( ! $own ) {
					continue;
				}
				$src  = str_replace( home_url(), '', $src );
				$line = $handle . ' | ' . ( $reg ? $src : '(nicht registriert)' );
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
