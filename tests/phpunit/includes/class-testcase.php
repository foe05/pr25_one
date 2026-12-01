<?php
/**
 * Basisklasse fuer Plugin-Tests: Golden-Vergleich, frische Beispieldaten je Testklasse und
 * sichtbare echte Plugin-Tabellen auch bei Plugin-DDL im Test (AHGMH_Real_Tables).
 *
 * Unterklassen, die wpSetUpBeforeClass ueberschreiben, rufen zuerst
 * parent::wpSetUpBeforeClass( $factory ) auf; wer set_up ueberschreibt, zuerst parent::set_up().
 */
abstract class AHGMH_TestCase extends WP_UnitTestCase {

	use AHGMH_Golden;
	use AHGMH_Real_Tables;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		AHGMH_Test_Fixtures::seed();
	}

	public function set_up() {
		parent::set_up();
		$this->keep_real_plugin_tables();
	}
}
