<?php
/**
 * Rauchtest im Admin-Kontext (WP_ADMIN = true).
 */
class PluginLoadsAdminTest extends WP_UnitTestCase {

	public function test_admin_page_class_loaded() {
		$this->assertTrue( class_exists( 'AHGMH_Admin_Page_Modern', false ) );
	}
}
