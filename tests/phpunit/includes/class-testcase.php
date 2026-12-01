<?php
/**
 * Basisklasse fuer Plugin-Tests: Golden-Vergleich und frische Beispieldaten je Testklasse.
 *
 * Unterklassen, die wpSetUpBeforeClass ueberschreiben, rufen zuerst
 * parent::wpSetUpBeforeClass( $factory ) auf.
 */
abstract class AHGMH_TestCase extends WP_UnitTestCase {

	use AHGMH_Golden;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		AHGMH_Test_Fixtures::seed();
	}
}
