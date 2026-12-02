<?php
/**
 * Plugin Name: Abschussplan HGMH
 * Plugin URI: https://github.com/foe05/pr25_one
 * Description: Collect and view game shoots for registration with local hunting authorities in Germany. Version 3.0: Complete architectural refactoring with enterprise features including moderation workflow, email verification, activity logging, and migration manager.
 * Version: 26.4.1
 * Author: foe05
 * Author URI: https://github.com/foe05
 * License: GPL v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: abschussplan-hgmh
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.5
 * Requires PHP: 7.4
 * Network: false
 * Update URI: https://github.com/foe05/pr25_one
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants.
define( 'AHGMH_PLUGIN_FILE', __FILE__ );
define( 'AHGMH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AHGMH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AHGMH_PLUGIN_VERSION', '26.4.1' );
define( 'AHGMH_DB_VERSION', '12' );

/*
|--------------------------------------------------------------------------
| Shared includes (front-end + admin)
|--------------------------------------------------------------------------
*/
require_once AHGMH_PLUGIN_DIR . 'includes/class-database-handler.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-migration-manager.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-form-handler.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-table-display.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-permissions-service.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-rest-api.php';
// Core repositories (used by services below). Must be loaded before AHGMH_Database_Handler is
// instantiated: its COUNTED_STATUSES refers to HGMH_Submission_Repository::COUNTED_STATUSES.
require_once AHGMH_PLUGIN_DIR . 'includes/repositories/class-submission-repository.php';
// Needed on the front end too: AHGMH_Database_Handler delegates its Jagdbezirk methods to it.
require_once AHGMH_PLUGIN_DIR . 'includes/repositories/class-jagdbezirk-repository.php';
// Likewise for the Wildart and Meldegruppe methods (also used by services in the admin block).
require_once AHGMH_PLUGIN_DIR . 'includes/repositories/class-wildart-repository.php';
require_once AHGMH_PLUGIN_DIR . 'includes/repositories/class-meldegruppe-repository.php';
// And the limits methods.
require_once AHGMH_PLUGIN_DIR . 'includes/repositories/class-limits-repository.php';
// Public summary (shortcode and REST); the handler forwards get_public_summary_data() to it.
require_once AHGMH_PLUGIN_DIR . 'includes/services/class-summary-service.php';

// Frontend shortcodes.
require_once AHGMH_PLUGIN_DIR . 'frontend/shortcodes/class-table-shortcode.php';

// Public form and verification services.
require_once AHGMH_PLUGIN_DIR . 'includes/class-verification-service.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-rate-limiter.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-public-form-handler.php';
require_once AHGMH_PLUGIN_DIR . 'includes/class-activity-logger.php';
require_once AHGMH_PLUGIN_DIR . 'includes/logging.php';

/*
|--------------------------------------------------------------------------
| Admin-only includes
|--------------------------------------------------------------------------
*/
if ( is_admin() ) {
    // Admin services.
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-validation-service.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-dashboard-service.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-wildart-service.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-jagdbezirk-service.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-export-service.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/services/class-moderation-service.php';

    // Admin views.
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-dashboard-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-wildart-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-submissions-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-settings-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-limits-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-export-view.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/views/class-obmann-view.php';

    // Admin controllers.
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-wildart-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-jagdbezirk-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-export-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-submissions-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-settings-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-dashboard-controller.php';
    require_once AHGMH_PLUGIN_DIR . 'admin/controllers/class-obmann-controller.php';

    // Legacy admin page (monolith -- provides menus and page rendering).
    require_once AHGMH_PLUGIN_DIR . 'admin/class-admin-page-modern.php';
}

/*
|--------------------------------------------------------------------------
| Plugin class, helper functions, cron hooks and boot
|--------------------------------------------------------------------------
*/
require_once AHGMH_PLUGIN_DIR . 'includes/class-plugin.php';
require_once AHGMH_PLUGIN_DIR . 'includes/functions.php';

abschussplan_hgmh();
