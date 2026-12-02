<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
|--------------------------------------------------------------------------
| Main plugin class
|--------------------------------------------------------------------------
*/

/**
 * Main plugin class -- singleton.
 *
 * Bootstraps all plugin components, registers activation/deactivation hooks,
 * and enqueues front-end assets.
 *
 * Test: After activation the database tables listed in
 *       AHGMH_Database_Handler::create_table() must exist.
 *       Deactivation here only flushes rewrite rules; the activity-log cron
 *       (ahgmh_activity_log_cleanup_hook) is scheduled and cleared in
 *       includes/functions.php.
 */
class Abschussplan_HGMH {

    /** @var self|null Singleton instance. */
    private static $instance = null;

    /** @var AHGMH_Database_Handler Database handler. */
    public $database;

    /** @var AHGMH_Form_Handler Form handler. */
    public $form;

    /** @var AHGMH_Table_Display Table display. */
    public $table;

    /** @var AHGMH_Admin_Page_Modern|null Admin menus and assets (admin only). */
    public $admin;

    /** @var AHGMH_Public_Form_Handler Public form handler. */
    public $public_form;

    /** @var AHGMH_Verification_Service Verification service. */
    public $verification_service;

    /**
     * Return the singleton instance.
     *
     * @return self
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor -- private to enforce singleton.
     */
    private function __construct() {
        $this->init();

        register_activation_hook( AHGMH_PLUGIN_FILE, array( $this, 'activate_plugin' ) );
        register_deactivation_hook( AHGMH_PLUGIN_FILE, array( $this, 'deactivate_plugin' ) );

        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
    }

    /**
     * Initialise all plugin components.
     *
     * Test: Instantiate the plugin and verify that $this->database,
     *       $this->form, $this->table, $this->public_form, and
     *       $this->verification_service are set.
     */
    private function init() {
        $this->database             = new AHGMH_Database_Handler();
        $this->form                 = new AHGMH_Form_Handler();
        $this->table                = new AHGMH_Table_Display();
        $this->public_form          = new AHGMH_Public_Form_Handler();
        $this->verification_service = new AHGMH_Verification_Service();

        // Frontend table shortcode (self-registers).
        new AHGMH_Table_Shortcode();

        // Database upgrade check.
        add_action( 'plugins_loaded', array( $this, 'maybe_upgrade_db' ) );

        if ( is_admin() ) {
            $this->init_admin();
        }
    }

    /**
     * Initialise admin-only controllers.
     *
     * Each controller self-registers its own AJAX handlers in the
     * constructor, so simple instantiation is sufficient.
     *
     * Test: In an admin context each controller must register its
     *       wp_ajax_* hooks. Verify with has_action().
     */
    private function init_admin() {
        // Controllers that also register hooks: one instance each, shared with the menu.
        $export_controller  = new AHGMH_Export_Controller();
        $wildart_controller = new AHGMH_Wildart_Controller();

        // Admin menus + assets; the page controllers render the pages.
        $this->admin = new AHGMH_Admin_Page_Modern(array(
            'abschussplan-hgmh'          => new AHGMH_Dashboard_Controller(),
            'abschussplan-hgmh-data'     => new AHGMH_Submissions_Controller(),
            'abschussplan-hgmh-wildarten' => $wildart_controller,
            'abschussplan-hgmh-import'   => $export_controller,
            'abschussplan-hgmh-settings' => new AHGMH_Settings_Controller(),
        ));

        // Modular controllers -- each registers its own AJAX handlers.
        new AHGMH_Jagdbezirk_Controller();
    }

    /**
     * Plugin activation callback.
     *
     * Creates all database tables and flushes rewrite rules.
     */
    public function activate_plugin() {
        $this->database->create_table();
        $this->seed_default_options();
        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation callback.
     */
    public function deactivate_plugin() {
        flush_rewrite_rules();
    }

    /**
     * Enqueue front-end scripts and styles.
     *
     * Test: On a page containing one of the plugin shortcodes the
     *       ahgmh-style and ahgmh-form-validation handles must be
     *       enqueued.
     */
    public function enqueue_scripts() {
        wp_enqueue_style(
            'bootstrap-css',
            'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css',
            array(),
            '5.3.0'
        );

        wp_enqueue_style(
            'bootstrap-icons',
            'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css',
            array(),
            '1.11.0'
        );

        wp_enqueue_script( 'jquery' );

        wp_enqueue_script(
            'bootstrap-js',
            'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js',
            array( 'jquery' ),
            '5.3.0',
            true
        );

        wp_enqueue_style(
            'ahgmh-style',
            AHGMH_PLUGIN_URL . 'assets/css/style.css',
            array( 'bootstrap-css' ),
            AHGMH_PLUGIN_VERSION
        );

        wp_enqueue_script(
            'ahgmh-form-validation',
            AHGMH_PLUGIN_URL . 'assets/js/form-validation.js',
            array( 'jquery' ),
            AHGMH_PLUGIN_VERSION,
            true
        );

        wp_localize_script(
            'ahgmh-form-validation',
            'ahgmh_ajax',
            array(
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'ahgmh_form_nonce' ),
            )
        );
    }

    /**
     * Check whether the DB schema needs updating and run create_table()
     * if the stored version differs from AHGMH_DB_VERSION.
     *
     * Test: Set option ahgmh_db_version to '0', load the plugin, and
     *       verify that it gets updated to AHGMH_DB_VERSION.
     */
    public function maybe_upgrade_db() {
        $installed = get_option( 'ahgmh_db_version' );

        if ( $installed !== AHGMH_DB_VERSION ) {
            $this->database->create_table();
            update_option( 'ahgmh_db_version', AHGMH_DB_VERSION );
        }
    }

    /**
     * Seed default options on first activation.
     *
     * Only writes options that do not already exist so repeated
     * activations are safe.
     *
     * Test: Activate the plugin on a fresh install and verify that
     *       ahgmh_species contains ['Rotwild', 'Damwild'] and the
     *       corresponding category options exist.
     */
    private function seed_default_options() {
        $default_species = array( 'Rotwild', 'Damwild' );

        if ( ! get_option( 'ahgmh_species' ) ) {
            update_option( 'ahgmh_species', $default_species );
        }

        $default_categories = array(
            'Wildkalb (AK0)',
            'Schmaltier (AK 1)',
            'Alttier (AK 2)',
            'Hirschkalb (AK 0)',
            'Schmalspießer (AK1)',
            'Junger Hirsch (AK 2)',
            'Mittelalter Hirsch (AK 3)',
            'Alter Hirsch (AK 4)',
        );

        foreach ( $default_species as $species ) {
            $key = 'ahgmh_categories_' . sanitize_key( $species );
            if ( ! get_option( $key ) ) {
                update_option( $key, $default_categories );
            }
        }
    }
}
