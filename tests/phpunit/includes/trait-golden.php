<?php
/**
 * Golden-Master-Vergleich fuer PHPUnit-Tests.
 *
 * Datei: tests/golden/<AHGMH_TEST_CONTEXT>/<name>.txt, verglichen wird
 * AHGMH_Test_Normalizer::normalize($actual).
 * - Datei fehlt, AHGMH_GOLDEN_UPDATE nicht gesetzt: Test schlaegt fehl ("Golden fehlt: ...").
 * - AHGMH_GOLDEN_UPDATE=1: fehlende oder abweichende Datei wird geschrieben, Test wird als
 *   unvollstaendig markiert; ist sie schon gleich, gilt der Test als bestanden.
 */
trait AHGMH_Golden {

	protected function assertGolden( string $name, string $actual ): void {
		if ( '' === $name || false !== strpbrk( $name, '/\\' ) || '.' === $name[0] ) {
			$this->fail( 'Ungültiger Golden-Name: ' . $name );
		}

		$context  = getenv( 'AHGMH_TEST_CONTEXT' ) ?: 'frontend';
		$relative = 'tests/golden/' . $context . '/' . $name . '.txt';
		$file     = dirname( __DIR__, 3 ) . '/' . $relative;
		$actual   = AHGMH_Test_Normalizer::normalize( $actual );
		$exists   = is_file( $file );

		if ( getenv( 'AHGMH_GOLDEN_UPDATE' ) ) {
			if ( ! $exists || file_get_contents( $file ) !== $actual ) {
				if ( ! is_dir( dirname( $file ) ) ) {
					mkdir( dirname( $file ), 0777, true );
				}
				file_put_contents( $file, $actual );
				$this->markTestIncomplete( 'Golden geschrieben: ' . $relative );
			}
		} elseif ( ! $exists ) {
			$this->fail( 'Golden fehlt: ' . $relative . ' (erzeugen mit AHGMH_GOLDEN_UPDATE=1)' );
		}

		$this->assertSame( file_get_contents( $file ), $actual, 'Abweichung von ' . $relative );
	}
}
