<?php
require_once dirname( __DIR__ ) . '/includes/trait-registrations.php';

/**
 * Referenz der Frontend-Registrierungen (ohne WP_ADMIN): alle Plugin-Hooks, Assets nach wp_enqueue_scripts.
 */
class FrontendRegistrationsTest extends AHGMH_TestCase {

	use AHGMH_Registrations;

	/** Alle Hooks mit Plugin-Callbacks im Frontend-Kontext (ohne WP_ADMIN). */
	public function test_all_hooks() {
		$this->assertGolden( 'registrations-hooks', $this->all_hooks_text() );
	}

	public function test_frontend_assets() {
		wp_set_current_user( 0 );
		$none     = $this->enqueue_baseline( function () {} );
		$text     = '';
		$baseline = $this->enqueue_baseline( function () {
			do_action( 'wp_enqueue_scripts' );
		} );
		// Frontend laedt Assets bedingt (Shortcode im Inhalt): Beitrag mit allen Plugin-Shortcodes.
		global $shortcode_tags, $post;
		$tags = array();
		foreach ( $shortcode_tags as $tag => $cb ) {
			if ( $this->is_plugin_callback( $cb ) ) {
				$tags[] = $tag;
			}
		}
		sort( $tags );
		$text .= "== Startseite ohne Shortcode\n" . $this->format_report( $baseline );
		foreach ( array_merge( array( 'alle' ), $tags ) as $which ) {
			$content = 'alle' === $which ? '[' . implode( '] [', $tags ) . ']' : '[' . $which . ']';
			$id      = self::factory()->post->create( array( 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'page' ) );
			$this->go_to( get_permalink( $id ) );
			$rep   = $this->enqueue_report( function () {
				do_action( 'wp_enqueue_scripts' );
			} );
			$text .= "\n== Seite mit " . ( 'alle' === $which ? 'allen Plugin-Shortcodes' : '[' . $which . ']' ) . "\n" . $this->format_report( $rep );
		}
		$this->assertGolden( 'registrations-frontend-assets', $text );
	}
}
