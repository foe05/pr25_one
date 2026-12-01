<?php
require_once dirname( __DIR__ ) . '/includes/trait-registrations.php';

/**
 * Referenz der Shortcode-Ausgaben je Rolle (Frontend, ohne WP_ADMIN).
 *
 * Gerendert wird jeweils per do_shortcode() im Kontext einer festen Seite (import_id 4242, per go_to),
 * damit is_singular()/get_the_ID()/get_permalink() fuer alle Faelle gleich sind. Pro Fall: frischer
 * Zustand (Benutzer, $_GET/$_POST, Skript-/Style-Queues). Das Golden enthaelt das HTML und danach die
 * vom Shortcode allein eingereihten Plugin-Skripte/-Styles (Filter siehe AHGMH_Registrations::enqueue_report;
 * Kern-Handles wie jquery-ui-datepicker und das jquery-ui-css vom code.jquery.com sind dort bewusst nicht erfasst).
 */
class ShortcodesTest extends AHGMH_TestCase {

	use AHGMH_Registrations;

	const PAGE_ID = 4242;

	/** Fall-Schluessel => [Shortcode-Text]. Attribute wie in render_shortcode_reference, Werte aus den Fixtures. */
	private static function cases(): array {
		return array(
			'abschuss_form'                   => '[abschuss_form species="Rotwild"]',
			'abschuss_form_public'            => '[abschuss_form_public species="Rotwild"]',
			'abschuss_table'                  => '[abschuss_table species="Rotwild" limit="10"]',
			'abschuss_summary_table'          => '[abschuss_summary_table species="Rotwild"]',
			'ahgmh_submissions'               => '[ahgmh_submissions]',
			'abschuss_summary'                => '[abschuss_summary species="Rotwild"]',
			'abschuss_summary_rehwild_sued'   => '[abschuss_summary species="Rehwild Süd"]',
			'abschuss_limits'                 => '[abschuss_limits species="Rotwild"]',
			'abschuss_limits_rehwild_sued'    => '[abschuss_limits species="Rehwild Süd"]',
			'abschuss_admin'                  => '[abschuss_admin]',
		);
	}

	public function provide_cases(): array {
		$out = array();
		foreach ( array_keys( self::cases() ) as $case ) {
			foreach ( array( 'anonym', 'besucher', 'obmann_rot', 'obmann_legacy1', 'moderator', 'admin' ) as $user ) {
				$out[ $case . ' / ' . $user ] = array( $case, $user );
			}
		}
		return $out;
	}

	/**
	 * @dataProvider provide_cases
	 */
	public function test_shortcode_output( string $case, string $user ) {
		$_GET = $_POST = $_REQUEST = array();
		wp_set_current_user( 'anonym' === $user ? 0 : AHGMH_Test_Fixtures::user_id( $user ) );
		$id = wp_insert_post( array(
			'import_id'    => self::PAGE_ID,
			'post_title'   => 'Testseite',
			'post_name'    => 'testseite',
			'post_content' => '',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		) );
		$this->assertSame( self::PAGE_ID, $id );
		$this->go_to( get_permalink( $id ) );
		wp_set_current_user( 'anonym' === $user ? 0 : AHGMH_Test_Fixtures::user_id( $user ) );

		$code = self::cases()[ $case ];
		$html = '';
		$php  = array();
		// PHP-Meldungen des Plugins gehoeren zum beobachtbaren Verhalten (ohne WP_DEBUG-Anzeige sieht der
		// Besucher sie nicht, im Log stehen sie): festhalten statt PHPUnit-Exception, Pfad nur ab Plugin-Ordner, ohne Zeilennummer (bleibt bei Verschiebungen stabil).
		$prev = set_error_handler( function ( $no, $msg, $file, $line ) use ( &$php ) {
			// PHP 7.4 (Notice "Undefined index: x") und 8.x (Warning "Undefined array key "x"") angleichen.
			$msg   = preg_replace( '/^Undefined (?:index: (.+)|array key "(.+)")$/', 'Undefined array key "$1$2"', $msg );
			$php[] = sprintf( '%s (%s)', $msg, preg_replace( '#^.*/abschussplan-hgmh/#', '', wp_normalize_path( $file ) ) );
			return true;
		} );
		try {
			$rep = $this->enqueue_report( function () use ( $code, &$html ) {
				$html = do_shortcode( $code );
			} );
		} finally {
			restore_error_handler();
		}

		$text = '== ' . $code . ' als ' . $user . "\n" . $html . "\n\n== Eingereihte Plugin-Assets\n" . $this->format_report( $rep );
		if ( $php ) {
			$text .= "\n== PHP-Meldungen beim Rendern (PHP 7.4 und 8.x gleich benannt, ohne Fehlerlevel)\n" . implode( "\n", $php ) . "\n";
		}
		$this->assertGolden( "shortcode-{$case}-{$user}", $text );
	}
}
