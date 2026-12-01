<?php
/**
 * Normalisierer fuer Golden-Dateien: ersetzt nur Versionen, heutiges Datum und Uhrzeit dahinter.
 */
class NormalizerTest extends WP_UnitTestCase {

	public function test_replaces_versions() {
		global $wp_version;
		$in = 'style.css?ver=' . AHGMH_PLUGIN_VERSION . ' core ' . $wp_version;
		$this->assertSame( 'style.css?ver=<PLUGIN_VERSION> core <WP_VERSION>', AHGMH_Test_Normalizer::normalize( $in ) );
	}

	public function test_replaces_today_and_time_behind_today_only() {
		$ymd = current_time( 'Y-m-d' );
		$dmy = current_time( 'd.m.Y' );
		$dmy2 = current_time( 'd.m.y' );
		$in  = "a {$ymd} 12:34:56 b {$ymd}T01:02:03 c {$dmy} d {$dmy2} e 2026-05-02 10:11:12 f 10:11:12 g {$dmy} 10:11 Uhr h 02.05.2026 10:11";
		$this->assertSame(
			'a <HEUTE> <ZEIT> b <HEUTE>T<ZEIT> c <HEUTE> d <HEUTE> e 2026-05-02 10:11:12 f 10:11:12 g <HEUTE> <ZEIT> Uhr h 02.05.2026 10:11',
			AHGMH_Test_Normalizer::normalize( $in )
		);
	}

	public function test_leaves_other_content_untouched() {
		$in = "Nonce n1234abcd\n<p>Rehwild Süd &amp; \"Nord (alt)\"</p>\n";
		$this->assertSame( $in, AHGMH_Test_Normalizer::normalize( $in ) );
	}

	public function test_json_pretty_prints_and_normalizes() {
		$raw = '{"success":true,"data":{"datum":"' . current_time( 'Y-m-d' ) . '","url":"a/b","name":"Süd","leer":{},"liste":[]}}';
		$expected = "{\n    \"success\": true,\n    \"data\": {\n        \"datum\": \"<HEUTE>\",\n        \"url\": \"a/b\",\n"
			. "        \"name\": \"Süd\",\n        \"leer\": {},\n        \"liste\": []\n    }\n}";
		$this->assertSame( $expected, AHGMH_Test_Normalizer::json( $raw ) );
	}

	public function test_json_keeps_invalid_input() {
		$this->assertSame( 'kein json', AHGMH_Test_Normalizer::json( 'kein json' ) );
	}
}
