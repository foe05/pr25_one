<?php
require_once dirname( __DIR__ ) . '/includes/trait-registrations.php';

/**
 * Referenz aller Registrierungen im Admin-Kontext (WP_ADMIN): AJAX-Aktionen, Shortcodes,
 * REST-Routen, Admin-Menue, Assets je Admin-Seite. Die Goldens nennen nie Klasse/Methode.
 */
class RegistrationsTest extends AHGMH_TestCase {

	use AHGMH_Registrations;

	public function test_ajax_actions() {
		$lines = $this->hook_lines( 'wp_ajax_' );
		$this->assertGolden( 'registrations-ajax', count( $lines ) . " Hook-Prioritaeten (hook prioritaet anzahl_callbacks)\n" . implode( "\n", $lines ) . "\n" );
	}

	/** Alle Hooks mit Plugin-Callbacks im Admin-Kontext (WP_ADMIN). */
	public function test_all_hooks() {
		$this->assertGolden( 'registrations-hooks', $this->all_hooks_text() );
	}

	public function test_shortcodes() {
		global $shortcode_tags;
		$names = array();
		foreach ( $shortcode_tags as $tag => $cb ) {
			if ( $this->is_plugin_callback( $cb ) ) {
				$names[] = $tag;
			}
		}
		sort( $names, SORT_STRING );
		$this->assertGolden( 'registrations-shortcodes', implode( "\n", $names ) . "\n" );
	}

	public function test_rest_routes() {
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		$lines = array();
		foreach ( rest_get_server()->get_routes() as $route => $endpoints ) {
			$methods = array();
			foreach ( $endpoints as $ep ) {
				if ( ! isset( $ep['callback'] ) || ! $this->is_plugin_callback( $ep['callback'] ) ) {
					continue;
				}
				$m = is_array( $ep['methods'] ) ? array_keys( $ep['methods'] ) : explode( ',', (string) $ep['methods'] );
				$methods = array_merge( $methods, $m );
			}
			if ( $methods ) {
				$methods = array_unique( $methods );
				sort( $methods );
				$lines[] = $route . ' ' . implode( ',', $methods );
			}
		}
		sort( $lines, SORT_STRING );
		$GLOBALS['wp_rest_server'] = null;
		$this->assertGolden( 'registrations-rest', implode( "\n", $lines ) . "\n" );
	}

	private function fire_admin_menu(): void {
		global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages;
		$menu              = array();
		$submenu           = array();
		$admin_page_hooks  = array();
		$_registered_pages = array();
		$_parent_pages     = array();
		wp_set_current_user( AHGMH_Test_Fixtures::user_id( 'admin' ) );
		do_action( 'admin_menu' );
	}

	public function test_admin_menu() {
		global $menu, $submenu;
		$this->fire_admin_menu();
		$text = '';
		foreach ( $menu as $item ) {
			if ( false === strpos( (string) $item[2], 'abschussplan-hgmh' ) ) {
				continue;
			}
			$text .= sprintf( "MENU titel=%s cap=%s slug=%s\n", trim( wp_strip_all_tags( $item[0] ) ), $item[1], $item[2] );
			foreach ( $submenu[ $item[2] ] ?? array() as $sub ) {
				$text .= sprintf( "  SUB titel=%s seitentitel=%s cap=%s slug=%s\n", trim( wp_strip_all_tags( $sub[0] ) ), $sub[3] ?? '', $sub[1], $sub[2] );
			}
		}
		foreach ( $submenu as $parent => $subs ) {
			if ( false !== strpos( $parent, 'abschussplan-hgmh' ) ) {
				continue;
			}
			foreach ( $subs as $sub ) {
				if ( false !== strpos( (string) $sub[2], 'abschussplan-hgmh' ) ) {
					$text .= sprintf( "FREMD parent=%s titel=%s cap=%s slug=%s\n", $parent, trim( wp_strip_all_tags( $sub[0] ) ), $sub[1], $sub[2] );
				}
			}
		}
		$this->assertGolden( 'registrations-admin-menu', $text );
	}

	public function test_admin_assets_per_page() {
		global $submenu;
		$this->fire_admin_menu();
		$hooks = array();
		foreach ( $submenu as $parent => $subs ) {
			foreach ( $subs as $sub ) {
				if ( false !== strpos( (string) $sub[2], 'abschussplan-hgmh' ) ) {
					$hooks[ get_plugin_page_hookname( $sub[2], $parent ) ] = $sub[2];
				}
			}
		}
		$hooks['toplevel_page_abschussplan-hgmh'] = 'abschussplan-hgmh';
		ksort( $hooks );
		$hooks['index.php'] = '(fremde Seite)';
		$hooks['edit.php']  = '(fremde Seite)';

		$fire     = function ( $hook ) {
			return function () use ( $hook ) {
				set_current_screen( $hook );
				do_action( 'admin_enqueue_scripts', $hook );
			};
		};
		$baseline = $this->enqueue_baseline( $fire( 'ahgmh-test-ohne-seite' ) );
		$text     = '';
		foreach ( $hooks as $hook => $slug ) {
			$text .= "== " . $hook . ' (' . $slug . ")\n" . $this->format_report( $this->enqueue_report( $fire( $hook ), $baseline ) );
		}
		$this->assertGolden( 'registrations-admin-assets', $text );
	}
}
