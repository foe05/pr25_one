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
			// Das Plugin liest bei abschuss_limits das Attribut "wildart" (die Referenz nennt "species").
			'abschuss_limits_wildart'         => '[abschuss_limits wildart="Rotwild"]',
			'abschuss_limits_wildart_rehwild_sued' => '[abschuss_limits wildart="Rehwild Süd"]',
			// meldegruppe-Varianten: abschuss_summary filtert nach Jagdbezirk-Namen, abschuss_summary_table nach Meldegruppe;
			// "Revier_Nord" (Beispiel der Referenz) existiert in den Fixtures nicht -> Randfall.
			'abschuss_table_page'             => '[abschuss_table species="Rotwild" limit="5" page="2"]',
			'abschuss_summary_table_mg'       => '[abschuss_summary_table meldegruppe="Nord"]',
			'abschuss_summary_table_species_mg' => '[abschuss_summary_table species="Rotwild" meldegruppe="Nord"]',
			'abschuss_summary_table_mg_unbekannt' => '[abschuss_summary_table meldegruppe="Revier_Nord"]',
			'abschuss_summary_mg'             => '[abschuss_summary meldegruppe="Eichenhain"]',
			'abschuss_summary_species_mg'     => '[abschuss_summary species="Rotwild" meldegruppe="Eichenhain"]',
			'abschuss_summary_mg_unbekannt'   => '[abschuss_summary meldegruppe="Revier_Nord"]',
			'abschuss_summary_species_mg_unbekannt' => '[abschuss_summary species="Rotwild" meldegruppe="Revier_Nord"]',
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
	 * Rendert einen Fall in frischem Zustand. PHP-Meldungen werden nur gesammelt (nicht als Exception, nicht im HTML):
	 * Pfad ab Plugin-Ordner, ohne Zeilennummer, PHP 7.4 und 8.x gleich benannt.
	 *
	 * @return array{0:string,1:array,2:array} HTML, Asset-Report, Meldungen
	 */
	private function render_case( string $case, string $user ): array {
		$_GET = $_POST = $_REQUEST = array();
		wp_set_current_user( 'anonym' === $user ? 0 : AHGMH_Test_Fixtures::user_id( $user ) );
		$id = get_post( self::PAGE_ID ) ? self::PAGE_ID : wp_insert_post( array(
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
		set_error_handler( function ( $no, $msg, $file ) use ( &$php ) {
			$msg   = preg_replace( '/^Undefined (?:index: (.+)|array key "(.+)")$/', 'Undefined array key "$1$2"', $msg );
			$php[] = sprintf( '%s in %s', $msg, preg_replace( '#^.*/abschussplan-hgmh/#', '', wp_normalize_path( $file ) ) );
			return true;
		} );
		try {
			$rep = $this->enqueue_report( function () use ( $code, &$html ) {
				$html = do_shortcode( $code );
			} );
		} finally {
			restore_error_handler();
		}
		return array( $html, $rep, $php );
	}

	/**
	 * @dataProvider provide_cases
	 */
	public function test_shortcode_output( string $case, string $user ) {
		list( $html, $rep ) = $this->render_case( $case, $user );
		$text = '== ' . self::cases()[ $case ] . ' als ' . $user . "\n" . $html . "\n\n== Eingereihte Plugin-Assets\n" . $this->format_report( $rep );
		$this->assertGolden( "shortcode-{$case}-{$user}", $text );
	}

	/** PHP-Meldungen beim Rendern, getrennt vom sichtbaren HTML (Produktion: display_errors aus). */
	public function test_php_notices() {
		$lines = array();
		foreach ( $this->provide_cases() as $args ) {
			list( , , $php ) = $this->render_case( $args[0], $args[1] );
			foreach ( array_count_values( $php ) as $msg => $n ) {
				$lines[] = sprintf( '%s-%s: %s (%dx)', $args[0], $args[1], $msg, $n );
			}
		}
		sort( $lines, SORT_STRING );
		$this->assertGolden( 'shortcode-php-notices', implode( "\n", $lines ) . "\n" );
	}
}
