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
        
        // Obmann Management AJAX handlers
        add_action('wp_ajax_ahgmh_get_meldegruppen_for_wildart', array($this, 'ajax_get_meldegruppen_for_wildart'));
        add_action('wp_ajax_ahgmh_assign_obmann_meldegruppe', array($this, 'ajax_assign_obmann_meldegruppe'));
        add_action('wp_ajax_ahgmh_remove_obmann_assignment', array($this, 'ajax_remove_obmann_assignment'));
        add_action('wp_ajax_ahgmh_get_obmann_assignments', array($this, 'ajax_get_obmann_assignments'));
        add_action('wp_ajax_ahgmh_reset_all_assignments', array($this, 'ajax_reset_all_assignments'));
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
            array($this, 'render_wildarten_page')
        );

        // 6. Export
        add_submenu_page(
            'abschussplan-hgmh',
            __('Export', 'abschussplan-hgmh'),
            __('Export', 'abschussplan-hgmh'),
            'manage_options',
            'abschussplan-hgmh-import',
            array($this, 'render_import')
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
     * Render Wildarten configuration page (promoted from settings sub-tab)
     */
    public function render_wildarten_page() {
        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'config';
        ?>
        <div class="wrap ahgmh-admin-modern">
            <h1 class="ahgmh-page-title">
                <span class="dashicons dashicons-admin-network"></span>
                <?php echo esc_html__('Wildarten konfigurieren', 'abschussplan-hgmh'); ?>
            </h1>

            <nav class="nav-tab-wrapper">
                <a href="<?php echo esc_url(admin_url('admin.php?page=abschussplan-hgmh-wildarten&tab=config')); ?>"
                   class="nav-tab <?php echo $active_tab === 'config' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Konfiguration', 'abschussplan-hgmh'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=abschussplan-hgmh-wildarten&tab=jagdbezirke')); ?>"
                   class="nav-tab <?php echo $active_tab === 'jagdbezirke' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Jagdbezirke', 'abschussplan-hgmh'); ?>
                </a>
            </nav>

            <div class="ahgmh-tab-content">
                <?php
                switch ($active_tab) {
                    case 'jagdbezirke':
                        $this->render_jagdbezirke_settings();
                        break;
                    case 'config':
                    default:
                        $this->render_wildart_config();
                        break;
                }
                ?>
            </div>
        </div>
        <?php
    }



















    /**
     * Get default categories for a species
     */
    private function get_default_categories($species) {
        $defaults = array(
            'Rotwild' => array(
                'Wildkalb (AK0)',
                'Schmaltier (AK 1)', 
                'Alttier (AK 2)',
                'Hirschkalb (AK 0)',
                'Schmalspießer (AK1)',
                'Junger Hirsch (AK 2)',
                'Mittelalter Hirsch (AK 3)',
                'Alter Hirsch (AK 4)'
            ),
            'Damwild' => array(
                'Wildkalb (AK0)',
                'Schmaltier (AK 1)', 
                'Alttier (AK 2)',
                'Hirschkalb (AK 0)',
                'Schmalspießer (AK1)',
                'Junger Hirsch (AK 2)',
                'Mittelalter Hirsch (AK 3)',
                'Alter Hirsch (AK 4)'
            )
        );
        
        return isset($defaults[$species]) ? $defaults[$species] : array();
    }



    /**
     * Render export settings tab
     */
    /**
     * Render Jagdbezirke settings tab
     */
    private function render_jagdbezirke_settings() {
        // Initialize the Jagdbezirk controller and render its content
        $jagdbezirk_controller = new AHGMH_Jagdbezirk_Controller();
        echo $jagdbezirk_controller->render_tab_content();
    }

    // ========================================
    // AJAX HANDLERS
    // ========================================


    /**
     * Render wildart configuration with master-detail interface
     */
    private function render_wildart_config() {
        $available_species = get_option('ahgmh_species', array('Rotwild', 'Damwild'));
        $current_wildart = get_option('ahgmh_current_wildart', $available_species[0] ?? 'Rotwild');
        ?>
        <div class="ahgmh-panel ahgmh-wildart-config">
            <h2 class="panel-title">
                <span class="dashicons dashicons-admin-network"></span>
                <?php echo esc_html__('Wildarten-Konfiguration', 'abschussplan-hgmh'); ?>
            </h2>
            <p class="panel-description">
                <?php echo esc_html__('Konfigurieren Sie wildartspezifische Kategorien und Meldegruppen. Wählen Sie eine Wildart aus der linken Sidebar um deren Einstellungen zu bearbeiten.', 'abschussplan-hgmh'); ?>
            </p>

            <div class="ahgmh-master-detail-container">
                <!-- Left Sidebar - Wildart Navigation -->
                <div class="ahgmh-master-sidebar">
                    <div class="sidebar-header">
                        <h3><?php echo esc_html__('Wildarten', 'abschussplan-hgmh'); ?></h3>
                        <button type="button" class="button button-primary" id="add-new-wildart">
                            <span class="dashicons dashicons-plus-alt"></span>
                            <?php echo esc_html__('Neue Wildart', 'abschussplan-hgmh'); ?>
                        </button>
                    </div>
                    <div class="wildart-list" id="wildart-navigation">
                        <?php foreach ($available_species as $species): ?>
                        <div class="wildart-item <?php echo $current_wildart === $species ? 'active' : ''; ?>" 
                             data-wildart="<?php echo esc_attr($species); ?>">
                            <span class="wildart-name"><?php echo esc_html($species); ?></span>
                            <button type="button" class="wildart-delete" data-wildart="<?php echo esc_attr($species); ?>">
                                <span class="dashicons dashicons-trash"></span>
                            </button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Right Panel - Detail Configuration -->
                <div class="ahgmh-detail-panel">
                    <div id="wildart-detail-content">
                        <!-- Content will be loaded dynamically -->
                        <?php $this->render_wildart_detail($current_wildart); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render detail configuration for selected wildart
     */
    private function render_wildart_detail($wildart) {
        $database = abschussplan_hgmh()->database;
        
        // Get categories for this wildart
        $categories_key = 'ahgmh_categories_' . sanitize_key($wildart);
        $categories = get_option($categories_key, array());
        
        // If no categories exist, use defaults
        if (empty($categories)) {
            $categories = $this->get_default_categories($wildart);
            // Save defaults to database
            if (!empty($categories)) {
                update_option($categories_key, $categories);
            }
        }
        
        // Get meldegruppen for this wildart - FIX: read from correct option
        $wildart_meldegruppen = get_option('ahgmh_wildart_meldegruppen', []);
        $meldegruppen = isset($wildart_meldegruppen[$wildart]) ? $wildart_meldegruppen[$wildart] : ['Gruppe_A', 'Gruppe_B'];
        
        // Get overview statistics
        $stats = $this->get_wildart_overview_stats($wildart);
        ?>
        <div class="wildart-detail-header">
            <h2><?php echo esc_html(sprintf(__('Konfiguration für %s', 'abschussplan-hgmh'), $wildart)); ?></h2>
        </div>

        <!-- Overview Dashboard -->
        <div class="wildart-overview-box">
            <h3>📊 <?php echo esc_html(sprintf(__('%s - Übersicht', 'abschussplan-hgmh'), $wildart)); ?></h3>
            <div class="overview-stats">
                <div class="stat-item">
                    <span class="label"><?php echo esc_html__('Gesamt-Ist:', 'abschussplan-hgmh'); ?></span>
                    <span class="value"><?php echo esc_html($stats['current'] . '/' . $stats['limit']); ?></span>
                    <span class="status-indicator status-<?php echo esc_attr($stats['status']); ?>"><?php echo esc_html($stats['percentage']); ?>%</span>
                </div>
                <div class="stat-item">
                    <span class="label"><?php echo esc_html__('Aktive Meldegruppen:', 'abschussplan-hgmh'); ?></span>
                    <span class="value"><?php echo esc_html(count($meldegruppen)); ?></span>
                </div>
                <div class="stat-item">
                    <span class="label"><?php echo esc_html__('Kategorien:', 'abschussplan-hgmh'); ?></span>
                    <span class="value"><?php echo esc_html(count($categories)); ?></span>
                </div>
            </div>
        </div>

        <div class="wildart-config-columns">
            <!-- Categories Box -->
            <div class="config-box categories-box">
                <h3>📋 <?php echo esc_html(sprintf(__('Kategorien für %s', 'abschussplan-hgmh'), $wildart)); ?></h3>
                <div class="config-items" id="categories-list">
                    <?php foreach ($categories as $category): ?>
                    <div class="config-item">
                        <input type="text" value="<?php echo esc_attr($category); ?>" class="category-input" data-original="<?php echo esc_attr($category); ?>">
                        <button type="button" class="remove-item" data-type="category" data-value="<?php echo esc_attr($category); ?>">
                            <span class="dashicons dashicons-trash"></span>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="add-new-item">
                    <input type="text" id="new-category-input" placeholder="<?php echo esc_attr__('Neue Kategorie...', 'abschussplan-hgmh'); ?>">
                    <button type="button" class="button button-primary" id="add-category">
                        <span class="dashicons dashicons-plus-alt"></span>
                        <?php echo esc_html__('Kategorie hinzufügen', 'abschussplan-hgmh'); ?>
                    </button>
                </div>
                <button type="button" class="button button-primary save-categories" data-wildart="<?php echo esc_attr($wildart); ?>">
                    <?php echo esc_html__('Kategorien speichern', 'abschussplan-hgmh'); ?>
                </button>
            </div>

            <!-- Meldegruppen Box -->
            <div class="config-box meldegruppen-box">
                <h3>👥 <?php echo esc_html(sprintf(__('Meldegruppen für %s', 'abschussplan-hgmh'), $wildart)); ?></h3>
                <div class="config-items" id="meldegruppen-list">
                    <?php foreach ($meldegruppen as $meldegruppe): ?>
                    <div class="config-item">
                        <input type="text" value="<?php echo esc_attr($meldegruppe); ?>" class="meldegruppe-input" data-original="<?php echo esc_attr($meldegruppe); ?>">
                        <button type="button" class="remove-item" data-type="meldegruppe" data-value="<?php echo esc_attr($meldegruppe); ?>">
                            <span class="dashicons dashicons-trash"></span>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="add-new-item">
                    <input type="text" id="new-meldegruppe-input" placeholder="<?php echo esc_attr__('Neue Meldegruppe...', 'abschussplan-hgmh'); ?>">
                    <button type="button" class="button button-primary" id="add-meldegruppe">
                        <span class="dashicons dashicons-plus-alt"></span>
                        <?php echo esc_html__('Meldegruppe hinzufügen', 'abschussplan-hgmh'); ?>
                    </button>
                </div>
                <button type="button" class="button button-primary save-meldegruppen" data-wildart="<?php echo esc_attr($wildart); ?>">
                    <?php echo esc_html__('Meldegruppen speichern', 'abschussplan-hgmh'); ?>
                </button>
            </div>
        </div>
        
        <!-- Limits Configuration Section -->
        <?php $this->render_limits_config($wildart, $categories, $meldegruppen); ?>
        
        <?php
    }
    
    /**
     * Render limits configuration for wildart
     */
    private function render_limits_config($wildart, $categories, $meldegruppen) {
        $database = abschussplan_hgmh()->database;
        
        // Get current limit mode from options (with migration)
        $limit_modes = get_option('ahgmh_limit_modes', []);
        $original_mode = isset($limit_modes[$wildart]) ? $limit_modes[$wildart] : null; // NULL = never explicitly set
        
        // Migration: Convert old 'jagdbezirk_specific' back to 'meldegruppen_specific' for compatibility
        if ($original_mode === 'jagdbezirk_specific') {
            $limit_modes[$wildart] = 'meldegruppen_specific';
            update_option('ahgmh_limit_modes', $limit_modes);
            $current_mode = 'meldegruppen_specific';
        } else if ($original_mode === null) {
            // Never explicitly set - intelligent detection based on configured limits
            $all_limits = get_option('ahgmh_wildart_limits', []);
            $has_specific_limits = isset($all_limits[$wildart]) && !empty($all_limits[$wildart]);
            
            if ($has_specific_limits) {
                // Has specific limits configured - use meldegruppen_specific (treats as jagdbezirk internally)
                $current_mode = 'meldegruppen_specific';
            } else {
                // No specific limits - use hegegemeinschaft_total as default
                $current_mode = 'hegegemeinschaft_total';
            }
            // DON'T save to database yet - let user explicitly choose
        } else {
            // Explicitly set value - respect user choice
            $current_mode = $original_mode;
        }
        

        
        // Get existing limits from options
        $all_limits = get_option('ahgmh_wildart_limits', []);
        $wildart_limits = isset($all_limits[$wildart]) ? $all_limits[$wildart] : [];
        
        $meldegruppen_limits = array();
        $hegegemeinschaft_limits = array();
        
        if ($current_mode === 'meldegruppen_specific') {
            foreach ($meldegruppen as $meldegruppe) {
                foreach ($categories as $category) {
                    $meldegruppen_limits[$meldegruppe][$category] = isset($wildart_limits[$meldegruppe][$category]) ? $wildart_limits[$meldegruppe][$category] : '';
                }
            }
        } else {
            foreach ($categories as $category) {
                $hegegemeinschaft_limits[$category] = isset($wildart_limits['total'][$category]) ? $wildart_limits['total'][$category] : '';
            }
        }
        
        // Get current IST-values for status calculation
        $ist_values = $this->get_ist_values_for_limits_fallback($wildart, $categories, $meldegruppen);
        ?>
        
        <div class="limits-config-section">
            <h3>⚙️ <?php echo esc_html(sprintf(__('Limits-Konfiguration für %s', 'abschussplan-hgmh'), $wildart)); ?></h3>
            
            <!-- Limit Mode Selector -->
            <div class="limit-mode-selector">
                <h4><?php echo esc_html__('Limit-Modus:', 'abschussplan-hgmh'); ?></h4>
                <label>
                    <input type="radio" name="limit_mode_<?php echo esc_attr($wildart); ?>" value="meldegruppen_specific" 
                           <?php checked($current_mode, 'meldegruppen_specific'); ?>
                           class="limit-mode-radio" data-wildart="<?php echo esc_attr($wildart); ?>">
                    <?php echo esc_html__('Meldegruppen-spezifische Limits', 'abschussplan-hgmh'); ?>
                </label>
                <label>
                    <input type="radio" name="limit_mode_<?php echo esc_attr($wildart); ?>" value="hegegemeinschaft_total" 
                           <?php checked($current_mode, 'hegegemeinschaft_total'); ?>
                           class="limit-mode-radio" data-wildart="<?php echo esc_attr($wildart); ?>">
                    <?php echo esc_html__('Gesamt-Hegegemeinschaft Limits', 'abschussplan-hgmh'); ?>
                </label>
            </div>
            
            <!-- Meldegruppen-specific Limits Matrix -->
            <div class="limits-matrix meldegruppen-specific" id="meldegruppen-limits-<?php echo esc_attr($wildart); ?>" 
                 style="display: <?php echo $current_mode === 'meldegruppen_specific' ? 'block' : 'none'; ?>">
                <h4>📋 <?php echo esc_html(sprintf(__('Abschuss-Limits für %s (Meldegruppen-spezifisch)', 'abschussplan-hgmh'), $wildart)); ?></h4>
                
                <table class="ahgmh-limits-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('SOLL-WERTE', 'abschussplan-hgmh'); ?></th>
                            <?php foreach ($meldegruppen as $gruppe): ?>
                                <th><?php echo esc_html($gruppe); ?></th>
                            <?php endforeach; ?>
                            <th><?php echo esc_html__('GESAMT-SOLL', 'abschussplan-hgmh'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): ?>
                        <tr>
                            <td><strong><?php echo esc_html($category); ?></strong></td>
                            <?php foreach ($meldegruppen as $gruppe): ?>
                                <td>
                                    <input type="number" 
                                    name="limit[<?php echo esc_attr($wildart); ?>][<?php echo esc_attr($gruppe); ?>][<?php echo esc_attr($category); ?>]" 
                                    value="<?php echo esc_attr($meldegruppen_limits[$gruppe][$category] ?? ''); ?>"
                                    data-meldegruppe="<?php echo esc_attr($gruppe); ?>"
                                    data-kategorie="<?php echo esc_attr($category); ?>"
                                            class="limit-input" />
                                </td>
                            <?php endforeach; ?>
                            <td class="gesamt-cell" id="gesamt_<?php echo esc_attr(preg_replace('/[^a-z0-9]/', '_', strtolower($category))); ?>">
                                <?php 
                                $gesamt = 0;
                                foreach ($meldegruppen as $gruppe) {
                                    $gesamt += intval($meldegruppen_limits[$gruppe][$category] ?? 0);
                                }
                                echo esc_html($gesamt);
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <!-- IST-WERTE & STATUS (Read-only, Live-Daten) -->
                <h4><?php echo esc_html__('IST-WERTE & STATUS:', 'abschussplan-hgmh'); ?></h4>
                <table class="ahgmh-ist-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('IST-WERTE', 'abschussplan-hgmh'); ?></th>
                            <?php foreach ($meldegruppen as $gruppe): ?>
                                <th><?php echo esc_html($gruppe); ?></th>
                            <?php endforeach; ?>
                            <th><?php echo esc_html__('GESAMT-IST', 'abschussplan-hgmh'); ?></th>
                            <th><?php echo esc_html__('STATUS', 'abschussplan-hgmh'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): ?>
                        <tr>
                            <td><strong><?php echo esc_html($category); ?></strong></td>
                            <?php 
                            $gesamt_ist = 0;
                            $gesamt_soll = 0;
                            foreach ($meldegruppen as $gruppe): 
                                $ist = $ist_values[$gruppe][$category] ?? 0;
                                $soll = intval($meldegruppen_limits[$gruppe][$category] ?? 0);
                                $gesamt_ist += $ist;
                                $gesamt_soll += $soll;
                            ?>
                                <td><?php echo esc_html($ist); ?></td>
                            <?php endforeach; ?>
                            <td><strong><?php echo esc_html($gesamt_ist); ?></strong></td>
                            <td><?php echo ahgmh_get_status_badge_fallback($gesamt_ist, $gesamt_soll); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Hegegemeinschaft Total Limits (Simplified Mode - no complex breakdown) -->
            <div class="limits-matrix hegegemeinschaft-total" id="hegegemeinschaft-limits-<?php echo esc_attr($wildart); ?>" 
                 style="display: <?php echo $current_mode === 'hegegemeinschaft_total' ? 'block' : 'none'; ?>">
                <h4>🎯 <?php echo esc_html(sprintf(__('Abschuss-Limits für %s (Gesamt-Hegegemeinschaft)', 'abschussplan-hgmh'), $wildart)); ?></h4>
                
                <table class="ahgmh-limits-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Kategorie', 'abschussplan-hgmh'); ?></th>
                            <th><?php echo esc_html__('Gesamt-Limit (SOLL)', 'abschussplan-hgmh'); ?></th>
                            <th><?php echo esc_html__('Aktuell (IST)', 'abschussplan-hgmh'); ?></th>
                            <th><?php echo esc_html__('Status', 'abschussplan-hgmh'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): 
                            $current_total = 0;
                            foreach ($meldegruppen as $gruppe) {
                                $current_total += $ist_values[$gruppe][$category] ?? 0;
                            }
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html($category); ?></strong></td>
                            <td>
                                <input type="number" 
                                       name="total_limit[<?php echo esc_attr($wildart); ?>][<?php echo esc_attr($category); ?>]" 
                                       value="<?php echo esc_attr($hegegemeinschaft_limits[$category] ?? ''); ?>"
                                       data-kategorie="<?php echo esc_attr($category); ?>"
                                       data-meldegruppe="total"
                                       class="limit-input total-limit-input" 
                                       min="0" 
                                       placeholder="0" />
                            </td>
                            <td><strong><?php echo esc_html($current_total); ?></strong></td>
                            <td><?php echo ahgmh_get_status_badge_fallback($current_total, intval($hegegemeinschaft_limits[$category] ?? 0)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Save Button -->
            <div class="limits-save-section">
                <button type="button" class="button button-primary save-limits-btn" data-wildart="<?php echo esc_attr($wildart); ?>">
                    <span class="dashicons dashicons-yes"></span>
                    <?php echo esc_html__('Limits speichern', 'abschussplan-hgmh'); ?>
                </button>
                <div class="limits-save-status" id="limits-save-status-<?php echo esc_attr($wildart); ?>"></div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get IST values for limits calculation (Fallback version)
     */
    private function get_ist_values_for_limits_fallback($wildart, $categories, $meldegruppen) {
        $database = abschussplan_hgmh()->database;
        $ist_values = array();
        
        try {
            foreach ($meldegruppen as $meldegruppe) {
                foreach ($categories as $category) {
                    if (method_exists($database, 'count_submissions_by_species_category_meldegruppe')) {
                        $ist_values[$meldegruppe][$category] = $database->count_submissions_by_species_category_meldegruppe($wildart, $category, $meldegruppe);
                    } else {
                        // Fallback: use normalized schema with JOINs
                        global $wpdb;
                        $s  = $wpdb->prefix . 'hgmh_submissions_v2';
                        $w  = $wpdb->prefix . 'hgmh_wildarten';
                        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
                        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
                        $m  = $wpdb->prefix . 'hgmh_meldegruppen';
                        $count = $wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM $s s
                             INNER JOIN $w w ON s.wildart_id = w.id
                             LEFT JOIN $e e ON s.eigenjagdbezirk_id = e.id
                             LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
                             LEFT JOIN $m m ON jm.meldegruppe_id = m.id
                             WHERE w.name = %s AND s.category = %s AND m.name = %s
                             AND s.status IN ('" . implode("','", AHGMH_Database_Handler::COUNTED_STATUSES) . "')",
                            $wildart, $category, $meldegruppe
                        ));
                        $ist_values[$meldegruppe][$category] = intval($count);
                    }
                }
            }
        } catch (Exception $e) {
            // If database fails, return empty array
            foreach ($meldegruppen as $meldegruppe) {
                foreach ($categories as $category) {
                    $ist_values[$meldegruppe][$category] = 0;
                }
            }
        }
        
        return $ist_values;
    }
    
    /**
     * Get overview statistics for wildart
     */
    private function get_wildart_overview_stats($wildart) {
        $database = abschussplan_hgmh()->database;
        $categories = get_option('ahgmh_categories_' . sanitize_key($wildart), array());
        
        $total_limit = 0;
        $total_current = 0;
        
        foreach ($categories as $category) {
            // Get default limits for this species
            $limits = $database->get_meldegruppen_limits($wildart, null);
            $limit = isset($limits[$category]) ? intval($limits[$category]) : 0;
            
            $current = $database->count_submissions_by_species_category($wildart, $category);
            
            $total_limit += $limit;
            $total_current += $current;
        }
        
        $percentage = $total_limit > 0 ? round(($total_current / $total_limit) * 100, 1) : 0;
        
        $status = 'low';
        if ($percentage >= 90) {
            $status = 'high';
        } elseif ($percentage >= 70) {
            $status = 'medium';
        }
        
        return array(
            'current' => $total_current,
            'limit' => $total_limit,
            'percentage' => $percentage,
            'status' => $status
        );
    }
    




    // REMOVED: Legacy AJAX handler - now handled by class-wildart-controller.php
    


    /**
     * AJAX: Get Meldegruppen for specific Wildart
     */
    public function ajax_get_meldegruppen_for_wildart() {
        AHGMH_Validation_Service::verify_ajax_request();

        $wildart = sanitize_text_field($_POST['wildart']);
        if (empty($wildart)) {
            wp_send_json_error(__('Wildart ist erforderlich', 'abschussplan-hgmh'));
        }

        // Get meldegruppen for this wildart - FIX: use correct source
        $wildart_meldegruppen = get_option('ahgmh_wildart_meldegruppen', []);
        $meldegruppen = isset($wildart_meldegruppen[$wildart]) ? $wildart_meldegruppen[$wildart] : ['Gruppe_A', 'Gruppe_B'];
        
        wp_send_json_success($meldegruppen);
    }
    
    /**
     * AJAX: Assign Obmann to Meldegruppe
     */
    public function ajax_assign_obmann_meldegruppe() {
        AHGMH_Validation_Service::verify_ajax_request();

        $user_id = intval($_POST['user_id']);
        $wildart = sanitize_text_field($_POST['wildart']);
        $meldegruppe = sanitize_text_field($_POST['meldegruppe']);
        
        if (!$user_id || !$wildart || !$meldegruppe) {
            wp_send_json_error(__('Alle Felder sind erforderlich', 'abschussplan-hgmh'));
        }
        
        // Validate that user exists
        $user = get_user_by('ID', $user_id);
        if (!$user) {
            wp_send_json_error(__('Benutzer nicht gefunden', 'abschussplan-hgmh'));
        }
        
        // Validate that meldegruppe exists for this wildart
        $database = abschussplan_hgmh()->database;
        if (!$database->meldegruppe_exists_for_wildart($wildart, $meldegruppe)) {
            wp_send_json_error(__('Meldegruppe existiert nicht für diese Wildart', 'abschussplan-hgmh'));
        }
        
        try {
            // Check if assignment already exists (check all possible key formats)
            // Clean wildart parameter (remove leading underscore if present)
            $clean_wildart = ltrim($wildart, '_');
            
            $possible_keys = array(
                'ahgmh_assigned_meldegruppe_' . sanitize_key($wildart),     // new format with original wildart
                'ahgmh_assigned_meldegruppe_' . sanitize_key($clean_wildart), // new format with cleaned wildart
                'ahgmh_assigned_meldegruppe_' . $wildart,                   // legacy format 1: exact as received
                'ahgmh_assigned_meldegruppe_' . $clean_wildart,             // legacy format 2: cleaned
                'ahgmh_assigned_meldegruppe_' . ucfirst($wildart),          // legacy format 3: capitalized original
                'ahgmh_assigned_meldegruppe_' . ucfirst($clean_wildart)     // legacy format 4: capitalized cleaned
            );
            
            foreach (array_unique($possible_keys) as $key) {
                $existing_assignment = get_user_meta($user_id, $key, true);
                if (!empty($existing_assignment) && $existing_assignment === $meldegruppe) {
                    wp_send_json_error(sprintf(
                        __('Obmann %s ist bereits der Meldegruppe %s (%s) zugewiesen', 'abschussplan-hgmh'),
                        $user->display_name,
                        $meldegruppe,
                        $wildart
                    ));
                    return;
                }
            }
            
            // Use permissions service to assign
            if (AHGMH_Permissions_Service::assign_user_to_meldegruppe($user_id, $wildart, $meldegruppe)) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Obmann %s erfolgreich der Meldegruppe %s (%s) zugewiesen', 'abschussplan-hgmh'),
                        $user->display_name,
                        $meldegruppe,
                        $wildart
                    ),
                    'user_id' => $user_id,
                    'wildart' => $wildart,
                    'meldegruppe' => $meldegruppe
                ));
            } else {
                wp_send_json_error(__('Fehler beim Zuweisen des Obmanns', 'abschussplan-hgmh'));
            }
        } catch (Exception $e) {
            wp_send_json_error(sprintf(
                __('Fehler beim Zuweisen: %s', 'abschussplan-hgmh'),
                $e->getMessage()
            ));
        }
    }
    
    /**
     * AJAX: Remove Obmann Assignment
     */
    public function ajax_remove_obmann_assignment() {
        AHGMH_Validation_Service::verify_ajax_request();

        $user_id = intval($_POST['user_id']);
        $wildart = sanitize_text_field($_POST['wildart']);
        
        if (!$user_id || !$wildart) {
            wp_send_json_error(__('User ID und Wildart sind erforderlich', 'abschussplan-hgmh'));
        }
        
        // Get user info for success message
        $user = get_user_by('ID', $user_id);
        $user_name = $user ? $user->display_name : 'User ID ' . $user_id;
        
        try {
            // Use permissions service to remove assignment
            if (AHGMH_Permissions_Service::remove_user_assignment($user_id, $wildart)) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Zuweisung für %s (%s) erfolgreich entfernt', 'abschussplan-hgmh'),
                        $user_name,
                        $wildart
                    ),
                    'user_id' => $user_id,
                    'wildart' => $wildart
                ));
            } else {
                wp_send_json_error(__('Fehler beim Entfernen der Zuweisung', 'abschussplan-hgmh'));
            }
        } catch (Exception $e) {
            wp_send_json_error(sprintf(
                __('Fehler beim Entfernen: %s', 'abschussplan-hgmh'),
                $e->getMessage()
            ));
        }
    }
    
    /**
     * AJAX: Reset All Assignments
     */
    public function ajax_reset_all_assignments() {
        AHGMH_Validation_Service::verify_ajax_request();

        global $wpdb;
        
        try {
            // Get count of assignments to be removed
            $count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->usermeta}
                     WHERE meta_key LIKE %s",
                    'ahgmh_assigned_meldegruppe_%'
                )
            );

            if ($count == 0) {
                wp_send_json_error(__('Keine Obmann-Zuweisungen zum Entfernen gefunden', 'abschussplan-hgmh'));
                return;
            }

            // Remove all obmann assignments using prepared statement
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->usermeta}
                     WHERE meta_key LIKE %s",
                    'ahgmh_assigned_meldegruppe_%'
                )
            );
            
            if ($deleted !== false) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Alle Obmann-Zuweisungen erfolgreich entfernt (%d Einträge)', 'abschussplan-hgmh'),
                        $deleted
                    ),
                    'deleted_count' => $deleted
                ));
            } else {
                wp_send_json_error(__('Fehler beim Entfernen der Zuweisungen', 'abschussplan-hgmh'));
            }
        } catch (Exception $e) {
            wp_send_json_error(sprintf(
                __('Fehler beim Zurücksetzen: %s', 'abschussplan-hgmh'),
                $e->getMessage()
            ));
        }
    }
    
    /**
     * AJAX: Get all Obmann Assignments
     */
    public function ajax_get_obmann_assignments() {
        AHGMH_Validation_Service::verify_ajax_request();

        $assignments = $this->get_obmann_assignments();
        
        ob_start();
        $this->render_obmann_assignments_table($assignments);
        $html = ob_get_clean();
        
        wp_send_json_success(array(
            'html' => $html,
            'count' => count($assignments)
        ));
    }
    
    /**
     * Get all Obmann Assignments from database
     */
    private function get_obmann_assignments() {
        global $wpdb;
        
        $sql = $wpdb->prepare(
            "SELECT
                u.ID as user_id,
                u.user_login,
                u.display_name,
                u.user_email,
                SUBSTRING(um.meta_key, 27) as wildart,
                um.meta_value as meldegruppe,
                um.umeta_id as assignment_id
            FROM {$wpdb->users} u
            INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
            WHERE um.meta_key LIKE %s
            AND um.meta_value != ''
            ORDER BY u.display_name, wildart",
            'ahgmh_assigned_meldegruppe_%'
        );

        return $wpdb->get_results($sql);
    }
    
    /**
     * Render Obmann Assignments Table
     */
    private function render_obmann_assignments_table($assignments) {
        if (empty($assignments)) {
            echo '<div class="ahgmh-no-data">';
            echo '<p>' . esc_html__('Noch keine Obmann-Zuweisungen vorhanden.', 'abschussplan-hgmh') . '</p>';
            echo '</div>';
            return;
        }
        ?>

        <table class="wp-list-table widefat fixed striped ahgmh-obmann-table">
            <thead>
                <tr>
                    <th class="manage-column column-user"><?php echo esc_html__('Benutzername', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-name"><?php echo esc_html__('Name', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-email"><?php echo esc_html__('E-Mail', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-wildart"><?php echo esc_html__('Wildart', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-meldegruppe"><?php echo esc_html__('Meldegruppe', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-actions"><?php echo esc_html__('Aktionen', 'abschussplan-hgmh'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $assignment): ?>
                <tr data-user-id="<?php echo esc_attr($assignment->user_id); ?>" 
                    data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                    data-wildart-display="<?php echo esc_attr(ucfirst(str_replace('_', '', $assignment->wildart))); ?>">
                    <td class="column-user">
                        <strong><?php echo esc_html($assignment->user_login); ?></strong>
                    </td>
                    <td class="column-name">
                        <?php echo esc_html($assignment->display_name); ?>
                    </td>
                    <td class="column-email">
                        <a href="mailto:<?php echo esc_attr($assignment->user_email); ?>">
                            <?php echo esc_html($assignment->user_email); ?>
                        </a>
                    </td>
                    <td class="column-wildart">
                        <span class="ahgmh-badge ahgmh-badge-wildart">
                            <?php echo esc_html(ucfirst(str_replace('_', '', $assignment->wildart))); ?>
                        </span>
                    </td>
                    <td class="column-meldegruppe">
                        <span class="ahgmh-badge ahgmh-badge-meldegruppe">
                            <?php echo esc_html($assignment->meldegruppe); ?>
                        </span>
                    </td>
                    <td class="column-actions">
                        <button type="button" class="button button-small edit-assignment" 
                                data-user-id="<?php echo esc_attr($assignment->user_id); ?>"
                                data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                                data-meldegruppe="<?php echo esc_attr($assignment->meldegruppe); ?>"
                                title="<?php echo esc_attr__( 'Zuweisung bearbeiten', 'abschussplan-hgmh' ); ?>">
                            <i class="dashicons dashicons-edit"></i>
                        </button>
                        <button type="button" class="button button-small button-link-delete remove-assignment" 
                                data-user-id="<?php echo esc_attr($assignment->user_id); ?>"
                                data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                                title="<?php echo esc_attr__( 'Zuweisung entfernen', 'abschussplan-hgmh' ); ?>">
                            <i class="dashicons dashicons-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php
    }

    /**
     * Render Export page
     */
    public function render_import() {
        ?>
        <div class="wrap ahgmh-admin-modern">
            <h1 class="ahgmh-page-title">
                <span class="dashicons dashicons-download"></span>
                <?php echo esc_html__('Export', 'abschussplan-hgmh'); ?>
            </h1>
            <div class="ahgmh-tab-content">
                <?php $this->render_admin_csv_export(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render Admin CSV Export Interface
     */
    private function render_admin_csv_export() {
        ?>
        <div class="ahgmh-card">
            <div class="ahgmh-card-header">
                <h2><i class="dashicons dashicons-download"></i> CSV Export (Admin-Bereich)</h2>
                <p class="description">Hier können Sie gezielt CSV-Exports erstellen und herunterladen.</p>
            </div>
            <div class="ahgmh-card-content">
                
                <!-- Export Form -->
                <form id="admin-csv-export-form" class="ahgmh-export-form">
                    <div class="ahgmh-form-grid">
                        <div class="ahgmh-form-group">
                            <label for="export_species">Wildart</label>
                            <select name="export_species" id="export_species">
                                <option value="">Alle Wildarten</option>
                                <?php
                                $available_species = get_option('ahgmh_species', array('Rotwild', 'Damwild'));
                                foreach ($available_species as $species) {
                                    echo '<option value="' . esc_attr($species) . '">' . esc_html($species) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                        
                        <div class="ahgmh-form-group">
                            <label for="export_meldegruppe">Meldegruppe</label>
                            <select name="export_meldegruppe" id="export_meldegruppe">
                                <option value="">Alle Meldegruppen</option>
                                <?php
                                $database = abschussplan_hgmh()->database;
                                $all_meldegruppen = $database->get_all_meldegruppen();
                                foreach ($all_meldegruppen as $meldegruppe) {
                                    echo '<option value="' . esc_attr($meldegruppe) . '">' . esc_html($meldegruppe) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                        
                        <div class="ahgmh-form-group">
                            <label for="export_from">Von Datum</label>
                            <input type="date" name="export_from" id="export_from" class="regular-text">
                        </div>
                        
                        <div class="ahgmh-form-group">
                            <label for="export_to">Bis Datum</label>
                            <input type="date" name="export_to" id="export_to" class="regular-text">
                        </div>
                    </div>
                    
                    <div class="ahgmh-form-actions">
                        <button type="button" onclick="generateExportURL()" class="button button-secondary">
                            <i class="dashicons dashicons-admin-links"></i>
                            Export URL generieren
                        </button>
                        <button type="button" onclick="downloadCSVDirect()" class="button button-primary">
                            <i class="dashicons dashicons-download"></i>
                            Direkter Download
                        </button>
                    </div>
                </form>
                
                <!-- Generated URLs Display -->
                <div class="ahgmh-export-urls" id="export-urls-section" style="display: none;">
                    <h3>Generierte Export-URLs</h3>
                    <div class="ahgmh-url-display">
                        <label>CSV Export URL:</label>
                        <div class="ahgmh-url-container">
                            <input type="text" id="generated-csv-url" readonly class="regular-text code">
                            <button type="button" onclick="copyToClipboard('generated-csv-url')" class="button">
                                <i class="dashicons dashicons-admin-page"></i>
                                Kopieren
                            </button>
                        </div>
                    </div>
                    <p class="description">
                        Diese URLs sind <strong>öffentlich zugänglich</strong> ohne Anmeldung. 
                        Sie können direkt an Personen weitergegeben werden, die Zugriff auf die Daten benötigen.
                    </p>
                </div>
                
            </div>
        </div>

        <script>
        function generateExportURL() {
            var baseUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
            var params = new URLSearchParams();
            params.append('action', 'export_abschuss_csv');
            
            var species = document.getElementById('export_species').value;
            var meldegruppe = document.getElementById('export_meldegruppe').value;
            var from = document.getElementById('export_from').value;
            var to = document.getElementById('export_to').value;
            
            if (species) params.append('species', species);
            if (meldegruppe) params.append('meldegruppe', meldegruppe);
            if (from) params.append('from', from);
            if (to) params.append('to', to);
            
            var fullUrl = baseUrl + '?' + params.toString();
            
            document.getElementById('generated-csv-url').value = fullUrl;
            document.getElementById('export-urls-section').style.display = 'block';
        }
        
        function downloadCSVDirect() {
            generateExportURL();
            var url = document.getElementById('generated-csv-url').value;
            window.open(url, '_blank');
        }
        
        function copyToClipboard(elementId) {
            var element = document.getElementById(elementId);
            element.select();
            document.execCommand('copy');
            
            // Show notification
            if (typeof showNotification === 'function') {
                showNotification('URL in Zwischenablage kopiert!', 'success');
            } else {
                alert('URL in Zwischenablage kopiert!');
            }
        }
        </script>
        <?php
    }


}
