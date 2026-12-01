<?php
/**
 * Selbsttest von AHGMH_Ajax_TestCase mit Test-Handlern (ohne Plugin-Aktionen, ohne Goldens):
 * Pfade, die die Plugin-Faelle nicht abdecken, aber Task 6/7 treffen koennen.
 */
class AjaxTestCaseTest extends AHGMH_Ajax_TestCase {

	public function test_handler_ohne_wp_die_bekommt_null_angehaengt() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			echo 'abc';
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertSame( 'abc0', $r['output'] );
		$this->assertStringStartsWith( 'Handler kehrt zurueck', $r['end'] );
	}

	public function test_nopriv_ohne_handler_wie_admin_ajax() {
		$r = $this->ajax( 'ahgmh_selbsttest_unbekannt', array(), 'anonym', true );
		$this->assertSame( '0', $r['output'] );
		$this->assertSame( 'wp_die (Antwortcode 400)', $r['end'] );
	}

	public function test_anonym_nur_mit_nopriv() {
		$this->expectException( InvalidArgumentException::class );
		$this->ajax( 'ahgmh_selbsttest', array(), 'anonym' );
	}

	public function test_catch_exception_im_handler_faengt_wp_die_nicht_ab() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			try {
				wp_send_json_success( 1 );
			} catch ( Exception $e ) {
				echo 'gefangen';
			}
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertSame( '{"success":true,"data":1}', $r['output'] );
		$this->assertSame( 'wp_die (Antwortcode null)', $r['end'] );
	}

	public function test_offene_puffer_und_wp_die_nachricht() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			echo 'a';
			ob_start();
			echo 'b';
			wp_die( 'c', '', array( 'response' => 409 ) );
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertSame( 'abc', $r['output'] );
		$this->assertSame( 'wp_die (Antwortcode 409)', $r['end'] );
	}

	public function test_meldungen_werden_gesammelt_und_lassen_den_test_bestehen() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			$a = array();
			$x = $a['fehlt'];          // Warnung (8.x) bzw. Notice (7.4)
			$y = @$a['unterdrueckt'];  // @: zaehlt nicht
			error_log( "Zeile\n  zwei" );
			_doing_it_wrong( 'ahgmh_selbsttest_fn', 'falsch benutzt', '1.0.0' );
			wp_send_json_success();
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertSame(
			array(
				'Undefined array key "fehlt" in tests/phpunit/ajax/AjaxTestCaseTest.php',
				'error_log: Zeile zwei',
				'_doing_it_wrong ahgmh_selbsttest_fn: falsch benutzt (This message was added in version 1.0.0.)',
			),
			array_map(
				static function ( $n ) { // Pfad ausserhalb von Plugin/WP: nur ab tests/ vergleichen
					return preg_replace( '#^(.* in ).*?(tests/phpunit/ajax/AjaxTestCaseTest\.php)$#', '$1$2', $n );
				},
				$r['notices']
			)
		);
	}

	public function test_mail_und_http_werden_abgefangen() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			$sent = wp_mail( 'a@example.org', 'Betreff', 'Text' );
			$http = wp_remote_post( 'https://example.invalid/x' );
			wp_send_json_success( array( $sent, is_wp_error( $http ) ) );
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertSame( '{"success":true,"data":[true,true]}', $r['output'] );
		$this->assertCount( 1, $r['mails'] );
		$this->assertSame( 'a@example.org', $r['mails'][0]['to'] );
		$this->assertSame( array( 'POST https://example.invalid/x' ), $r['http'] );
		$text = $this->ajax_golden_text( $r );
		$this->assertStringContainsString( "-- Mail 1\nAn: a@example.org\nBetreff: Betreff\n", $text );
	}

	public function test_post_wird_wie_in_produktion_geslasht() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			wp_send_json_success( $_POST['t'] . '|' . $_REQUEST['action'] );
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array( 't' => 'a"b' ) );
		$this->assertSame( '{"success":true,"data":"a\\\\\\"b|ahgmh_selbsttest"}', $r['output'] );
	}

	public function test_neue_ids_und_token_werden_ersetzt() {
		add_action( 'wp_ajax_ahgmh_selbsttest', static function () {
			global $wpdb;
			$wpdb->insert( $wpdb->prefix . 'hgmh_submissions_v2', array(
				'wildart_id'         => 1,
				'eigenjagdbezirk_id' => 1,
				'category'           => 'Rehkitz',
				'harvest_date'       => '2026-11-30',
				'verification_token' => str_repeat( 'ab', 32 ),
			) );
			$id = $wpdb->insert_id;
			$wpdb->insert( $wpdb->prefix . 'hgmh_moderation_history', array( 'submission_id' => $id, 'action' => 'edit' ) );
			wp_send_json_success( array( 'submission_id' => $id, 'id' => 4, 'token' => str_repeat( 'ab', 32 ) ) );
		} );
		$r = $this->ajax( 'ahgmh_selbsttest', array() );
		$this->assertCount( 1, $r['new_ids']['hgmh_submissions_v2'] );
		$this->assertCount( 1, $r['new_ids']['hgmh_moderation_history'] );
		$text = $this->ajax_golden_text( $r );
		$this->assertStringContainsString( '"submission_id": <NEU>,', $text );
		$this->assertStringContainsString( '"id": 4,', $text ); // "id" ist kein Verweis-Schluessel
		$this->assertStringContainsString( '"token": "<TOKEN>"', $text );
		$this->assertSame( 2, substr_count( $text, '+ {"id":"<NEU>"' ) ); // beide neuen Zeilen im Diff
		$this->assertStringContainsString( '{"id":"<NEU>","submission_id":"<NEU>","action":"edit"', $text );
		$this->assertStringContainsString( '"verification_token":"<TOKEN>"', $text );
		$this->assertStringNotContainsString( str_repeat( 'ab', 32 ), $text );
		$this->assertStringContainsString( "-- hgmh_moderation_history: 4 Zeilen\n{\"id\":\"1\",\"submission_id\":\"4\"", $text ); // alte Zeilen bleiben
	}
}
