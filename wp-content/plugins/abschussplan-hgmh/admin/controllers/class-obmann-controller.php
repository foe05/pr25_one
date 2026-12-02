<?php
/**
 * Obmann Controller
 * Obmann-Zuweisungen: AJAX-Handler der Obmann-Verwaltung
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Obmann_Controller {

    /**
     * Constructor - registers AJAX handlers
     */
    public function __construct() {
        add_action('wp_ajax_ahgmh_get_meldegruppen_for_wildart', array($this, 'ajax_get_meldegruppen_for_wildart'));
        add_action('wp_ajax_ahgmh_assign_obmann_meldegruppe', array($this, 'ajax_assign_obmann_meldegruppe'));
        add_action('wp_ajax_ahgmh_remove_obmann_assignment', array($this, 'ajax_remove_obmann_assignment'));
        add_action('wp_ajax_ahgmh_get_obmann_assignments', array($this, 'ajax_get_obmann_assignments'));
        add_action('wp_ajax_ahgmh_reset_all_assignments', array($this, 'ajax_reset_all_assignments'));
    }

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
        $view = new AHGMH_Obmann_View();
        $view->render_assignments_table($assignments);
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
}
