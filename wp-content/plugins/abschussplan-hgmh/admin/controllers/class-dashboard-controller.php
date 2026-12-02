<?php
/**
 * Dashboard Controller
 * Dashboard-Seite und WordPress-Dashboard-Widget
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Dashboard_Controller {

    /**
     * @var AHGMH_Dashboard_View
     */
    private $view;

    /**
     * Constructor - registers the WordPress dashboard widget hook
     */
    public function __construct() {
        $this->view = new AHGMH_Dashboard_View(new AHGMH_Dashboard_Service());

        // Add WordPress dashboard widget
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));

        // Bewusst KEIN wp_ajax_ahgmh_dashboard_stats: dashboard.js ruft die Aktion auf,
        // sie ist aber (wie bisher) nicht registriert, WordPress antwortet mit 0.
    }

    /**
     * Render the dashboard page (menu slug abschussplan-hgmh)
     */
    public function render_page() {
        $this->view->render_dashboard();
    }

    /**
     * Add WordPress Dashboard Widget
     */
    public function add_dashboard_widget() {
        // Only show to users who can manage options
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'ahgmh_dashboard_widget',
            __('🦌 Abschussplan HGMH - Übersicht', 'abschussplan-hgmh'),
            array($this, 'render_dashboard_widget'),
            array($this, 'render_dashboard_widget_config')
        );
    }

    /**
     * Render WordPress Dashboard Widget
     */
    public function render_dashboard_widget() {
        $this->view->render_dashboard_widget();
    }

    /**
     * Render dashboard widget configuration (optional)
     */
    public function render_dashboard_widget_config() {
        $this->view->render_dashboard_widget_config();
    }
}
