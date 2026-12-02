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




}
