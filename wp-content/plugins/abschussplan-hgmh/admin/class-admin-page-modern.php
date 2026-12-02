<?php
/**
 * Modern Admin Page Class
 * Implements a modern WordPress admin interface with dashboard widgets and tabbed settings
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Modern Admin Page Class with dashboard-style interface
 */
class AHGMH_Admin_Page_Modern {
    
    /**
     * @var array Page controllers keyed by menu slug (menu callback: render_page).
     */
    private $page_controllers;

    /**
     * Constructor
     *
     * @param array $page_controllers Page controllers keyed by menu slug.
     */
    public function __construct(array $page_controllers) {
        $this->page_controllers = $page_controllers;
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    /**
     * Add admin menu structure
     *
     * Menu hierarchy:
     *  Abschussplan (top-level -> Dashboard)
     *    - Dashboard        overview & quick stats
     *    - Meldungen        submissions list, analysis, export
     *    - Wildarten        species config (categories, meldegruppen, limits)
     *    - Obleute          obmann assignment management
     *    - Berichte         reports & compliance dashboard
     *    - Import / Export  data import and CSV export
     *    - Einstellungen    DB, jagdbezirke, logging, migrations
     */
    public function add_admin_menu() {
        // Main menu page - Dashboard
        add_menu_page(
            __('Abschussplan HGMH', 'abschussplan-hgmh'),
            __('Abschussplan', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh',
            array($this->page_controllers['abschussplan-hgmh'], 'render_page'),
            'dashicons-chart-pie',
            30
        );

        // 1. Dashboard
        add_submenu_page(
            'abschussplan-hgmh',
            __('Dashboard', 'abschussplan-hgmh'),
            __('Dashboard', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh',
            array($this->page_controllers['abschussplan-hgmh'], 'render_page')
        );

        // 2. Meldungen
        add_submenu_page(
            'abschussplan-hgmh',
            __('Meldungen verwalten', 'abschussplan-hgmh'),
            __('Meldungen', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh-data',
            array($this->page_controllers['abschussplan-hgmh-data'], 'render_page')
        );

        // 3. Einrichtung (Wildarten + Obleute + Jagdbezirke unified setup)
        add_submenu_page(
            'abschussplan-hgmh',
            __('Einrichtung', 'abschussplan-hgmh'),
            __('Einrichtung', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh-wildarten',
            array($this->page_controllers['abschussplan-hgmh-wildarten'], 'render_page')
        );

        // 6. Export
        add_submenu_page(
            'abschussplan-hgmh',
            __('Export', 'abschussplan-hgmh'),
            __('Export', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh-import',
            array($this->page_controllers['abschussplan-hgmh-import'], 'render_page')
        );

        // 7. Einstellungen
        add_submenu_page(
            'abschussplan-hgmh',
            __('Einstellungen', 'abschussplan-hgmh'),
            __('Einstellungen', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh-settings',
            array($this->page_controllers['abschussplan-hgmh-settings'], 'render_page')
        );
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'abschussplan-hgmh') === false) {
            return;
        }

        wp_enqueue_style(
            'ahgmh-admin-modern',
            AHGMH_PLUGIN_URL . 'admin/assets/admin-modern.css',
            array(),
            AHGMH_PLUGIN_VERSION
        );

        // Extracted CSS (notifications, tooltips, animations)
        wp_enqueue_style(
            'ahgmh-admin-modern-extracted',
            AHGMH_PLUGIN_URL . 'admin/assets/admin-modern-extracted.css',
            array('ahgmh-admin-modern'),
            AHGMH_PLUGIN_VERSION
        );

        // Core module (notifications, tooltips, tab switching) - loads on all admin pages
        wp_enqueue_script(
            'ahgmh-core',
            AHGMH_PLUGIN_URL . 'admin/assets/modules/core.js',
            array('jquery'),
            AHGMH_PLUGIN_VERSION,
            true
        );

        wp_localize_script(
            'ahgmh-core',
            'ahgmh_admin',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('ahgmh_admin_nonce'),
            )
        );

        // Dashboard module - only load on Dashboard page
        if ($hook === 'toplevel_page_abschussplan-hgmh') {
            wp_enqueue_script(
                'ahgmh-dashboard',
                AHGMH_PLUGIN_URL . 'admin/assets/modules/dashboard.js',
                array('jquery', 'ahgmh-core'),
                AHGMH_PLUGIN_VERSION,
                true
            );
        }

        // Quick Actions module - only load on Meldungen page
        if ($hook === 'abschussplan_page_abschussplan-hgmh-data') {
            wp_enqueue_script(
                'ahgmh-quick-actions',
                AHGMH_PLUGIN_URL . 'admin/assets/modules/quick-actions.js',
                array('jquery', 'ahgmh-core'),
                AHGMH_PLUGIN_VERSION,
                true
            );
        }

        // Wildart Config module - only load on Wildarten page
        if ($hook === 'abschussplan_page_abschussplan-hgmh-wildarten') {
            wp_enqueue_script(
                'ahgmh-wildart-config',
                AHGMH_PLUGIN_URL . 'admin/assets/modules/wildart-config.js',
                array('jquery', 'ahgmh-core'),
                AHGMH_PLUGIN_VERSION,
                true
            );
        }

        // Obmann Management module - only load on Obleute page
        if ($hook === 'abschussplan_page_abschussplan-hgmh-obleute') {
            wp_enqueue_script(
                'ahgmh-obmann-management',
                AHGMH_PLUGIN_URL . 'admin/assets/modules/obmann-management.js',
                array('jquery', 'ahgmh-core'),
                AHGMH_PLUGIN_VERSION,
                true
            );
        }

    }

























    /**
     * Render export settings tab
     */

    // ========================================
    // AJAX HANDLERS
    // ========================================


    
    
    
    
    




    // REMOVED: Legacy AJAX handler - now handled by class-wildart-controller.php
    






}
