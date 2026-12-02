<?php
/**
 * Submissions Controller
 * Meldungen-Seite und zugehörige AJAX-Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Submissions_Controller {

    /**
     * Constructor - registers AJAX handlers
     */
    public function __construct() {
        add_action('wp_ajax_ahgmh_delete_submission', array($this, 'ajax_delete_submission'));
        add_action('wp_ajax_ahgmh_edit_submission', array($this, 'ajax_edit_submission'));
        add_action('wp_ajax_ahgmh_get_submission_data', array($this, 'ajax_get_submission_data'));
        add_action('wp_ajax_ahgmh_admin_get_jagdbezirke_by_meldegruppe', array($this, 'ajax_admin_get_jagdbezirke_by_meldegruppe'));
        add_action('wp_ajax_ahgmh_admin_approve_submission', array($this, 'ajax_admin_approve_submission'));
        add_action('wp_ajax_ahgmh_admin_reject_submission', array($this, 'ajax_admin_reject_submission'));
    }

    /**
     * Render data management page with tabs
     */
    public function render_page() {
        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'submissions';
        ?>
        <div class="wrap ahgmh-admin-modern">
            <h1 class="ahgmh-page-title">
                <span class="dashicons dashicons-list-view"></span>
                <?php echo esc_html__('Meldungen verwalten', 'abschussplan-hgmh'); ?>
            </h1>

            <div class="ahgmh-tab-content">
                <?php $view = new AHGMH_Submissions_View();
                $view->render_table(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Delete submission
     */
    public function ajax_delete_submission() {
        AHGMH_Validation_Service::verify_ajax_request('ahgmh_delete_submission');

        $id = intval($_POST['id'] ?? 0);
        
        if ($id <= 0) {
            wp_send_json_error(__('Ungültige Meldungs-ID', 'abschussplan-hgmh'));
        }
        
        $database = abschussplan_hgmh()->database;
        
        if ($database->delete_submission($id)) {
            wp_send_json_success(__('Meldung erfolgreich gelöscht', 'abschussplan-hgmh'));
        } else {
            wp_send_json_error(__('Fehler beim Löschen der Meldung', 'abschussplan-hgmh'));
        }
    }

    /**
     * AJAX: Get submission data for edit form
     */
    public function ajax_get_submission_data() {
        check_ajax_referer('ahgmh_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'abschussplan-hgmh'));
        }

        $id = intval($_POST['id'] ?? 0);

        if ($id <= 0) {
            wp_send_json_error(__('Ungueltige Meldungs-ID', 'abschussplan-hgmh'));
        }

        $database = abschussplan_hgmh()->database;
        $submission = $database->get_submission_by_id($id);

        if (!$submission) {
            wp_send_json_error(__('Meldung nicht gefunden', 'abschussplan-hgmh'));
        }

        // Get user info
        $user_display_name = '';
        if (!empty($submission['submitted_by_user_id'])) {
            $user = get_user_by('id', $submission['submitted_by_user_id']);
            if ($user) {
                $user_display_name = $user->display_name;
            }
        }

        // Get available options for dropdowns
        $wildart = $submission['wildart_name'] ?? '';

        // Get categories for this wildart
        $categories = array();
        if (class_exists('AHGMH_Wildart_Repository')) {
            $wildart_repo = new AHGMH_Wildart_Repository();
            $categories = $wildart_repo->get_categories($wildart);
        }

        // Get all jagdbezirke
        $jagdbezirke = $database->get_jagdbezirke();

        // Get meldegruppen from normalized table, filtered by wildart (same source as jagdbezirke lookup)
        global $wpdb;
        $meldegruppen_tbl = $wpdb->prefix . 'hgmh_meldegruppen';
        $wildarten_tbl    = $wpdb->prefix . 'hgmh_wildarten';
        $meldegruppen = array();
        if (!empty($wildart)) {
            $meldegruppen = $wpdb->get_col($wpdb->prepare(
                "SELECT m.name FROM $meldegruppen_tbl m
                 INNER JOIN $wildarten_tbl w ON m.wildart_id = w.id
                 WHERE w.name = %s AND m.is_active = 1
                 ORDER BY m.name ASC",
                $wildart
            ));
        }
        // Fallback: all active meldegruppen
        if (empty($meldegruppen)) {
            $meldegruppen = $wpdb->get_col(
                "SELECT DISTINCT name FROM $meldegruppen_tbl WHERE is_active = 1 ORDER BY name ASC"
            );
        }

        // Get all users for dropdown (only admins and editors)
        $users = get_users(array(
            'role__in' => array('administrator', 'editor', 'author', 'contributor', 'obmann'),
            'orderby' => 'display_name',
            'order' => 'ASC'
        ));

        $users_list = array();
        foreach ($users as $user) {
            $users_list[] = array(
                'id' => $user->ID,
                'display_name' => $user->display_name
            );
        }

        // Format submission data for response
        $response_data = array(
            'submission' => array(
                'id' => $submission['id'],
                'wildart' => $submission['wildart_name'] ?? '',
                'kategorie' => $submission['category'] ?? '',
                'wus_nummer' => $submission['wus_number'] ?? '',
                'bemerkung' => $submission['notes'] ?? '',
                'jagdbezirk' => $submission['eigenjagdbezirk_name'] ?? '',
                'interne_notiz' => $submission['internal_note'] ?? '',
                'meldegruppe' => $submission['meldegruppe_name'] ?? '',
                'user_id' => $submission['submitted_by_user_id'] ?? 0,
                'user_display_name' => $user_display_name,
                'harvest_date' => $submission['harvest_date'] ?? '',
                'status' => $submission['status'] ?? 'pending_email'
            ),
            'options' => array(
                'categories' => $categories,
                'jagdbezirke' => $jagdbezirke,
                'meldegruppen' => $meldegruppen,
                'users' => $users_list
            )
        );

        wp_send_json_success($response_data);
    }

    /**
     * AJAX: Edit submission
     */
    public function ajax_edit_submission() {
        AHGMH_Validation_Service::verify_ajax_request();

        $id = intval($_POST['id'] ?? 0);

        if ($id <= 0) {
            wp_send_json_error(__('Ungueltige Meldungs-ID', 'abschussplan-hgmh'));
        }

        // Sanitize inputs mapped to actual DB column names
        $harvest_date_raw = sanitize_text_field($_POST['datum'] ?? '');
        // Convert datetime-local format (YYYY-MM-DDTHH:MM) to MySQL datetime (YYYY-MM-DD HH:MM:SS)
        if ($harvest_date_raw) {
            $harvest_date_raw = str_replace('T', ' ', $harvest_date_raw) . ':00';
        }

        $data = array(
            'category'      => sanitize_text_field($_POST['kategorie'] ?? ''),
            'wus_number'    => sanitize_text_field($_POST['wus_nummer'] ?? ''),
            'notes'         => sanitize_textarea_field($_POST['bemerkung'] ?? ''),
            'internal_note' => sanitize_textarea_field($_POST['interne_notiz'] ?? ''),
            'harvest_date'  => $harvest_date_raw,
        );

        // Only update Erfasser if a valid user was explicitly selected (prevents accidental clearing)
        $user_id = intval($_POST['user_id'] ?? 0);
        if ($user_id > 0) {
            $data['submitted_by_user_id'] = $user_id;
        }

        $database = abschussplan_hgmh()->database;
        global $wpdb;

        // Resolve wildart_id by name if provided
        $wildart_name = sanitize_text_field($_POST['wildart'] ?? '');
        if ($wildart_name) {
            $wildarten_table = $wpdb->prefix . 'hgmh_wildarten';
            $wildart_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $wildarten_table WHERE name = %s AND is_active = 1",
                $wildart_name
            ));
            if ($wildart_id) {
                $data['wildart_id'] = $wildart_id;
            }
        }

        // Resolve eigenjagdbezirk_id by name if provided
        $jagdbezirk_name = sanitize_text_field($_POST['jagdbezirk'] ?? '');
        if ($jagdbezirk_name) {
            $ejb_table = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
            $ejb_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $ejb_table WHERE name = %s AND is_active = 1",
                $jagdbezirk_name
            ));
            if ($ejb_id) {
                $data['eigenjagdbezirk_id'] = $ejb_id;
            }
        }

        // Validate required fields
        if (empty($data['category'])) {
            wp_send_json_error(__('Kategorie ist ein Pflichtfeld', 'abschussplan-hgmh'));
        }

        if ($database->update_submission($id, $data)) {
            wp_send_json_success(__('Meldung erfolgreich aktualisiert', 'abschussplan-hgmh'));
        } else {
            wp_send_json_error(__('Fehler beim Aktualisieren der Meldung', 'abschussplan-hgmh'));
        }
    }

    /**
     * AJAX: Get Jagdbezirke filtered by Meldegruppe (Admin version)
     */
    public function ajax_admin_get_jagdbezirke_by_meldegruppe() {
        check_ajax_referer('ahgmh_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'abschussplan-hgmh'));
        }

        $meldegruppe = sanitize_text_field($_POST['meldegruppe'] ?? '');

        if (empty($meldegruppe)) {
            wp_send_json_error(__('Meldegruppe ist erforderlich', 'abschussplan-hgmh'));
        }

        $database = abschussplan_hgmh()->database;
        $jagdbezirke = $database->get_jagdbezirke_by_meldegruppe($meldegruppe);

        wp_send_json_success($jagdbezirke);
    }

    /**
     * AJAX: Admin approve submission
     */
    public function ajax_admin_approve_submission() {
        AHGMH_Validation_Service::verify_ajax_request();

        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            wp_send_json_error(__('Ungültige Meldungs-ID', 'abschussplan-hgmh'));
        }

        $moderation_service = new AHGMH_Moderation_Service();
        $result = $moderation_service->approve_submission($id);

        if ($result) {
            wp_send_json_success(__('Meldung erfolgreich freigegeben', 'abschussplan-hgmh'));
        } else {
            wp_send_json_error(__('Fehler beim Freigeben der Meldung', 'abschussplan-hgmh'));
        }
    }

    /**
     * AJAX: Admin reject submission
     */
    public function ajax_admin_reject_submission() {
        AHGMH_Validation_Service::verify_ajax_request();

        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            wp_send_json_error(__('Ungültige Meldungs-ID', 'abschussplan-hgmh'));
        }

        $comment = sanitize_textarea_field($_POST['comment'] ?? '');
        $moderation_service = new AHGMH_Moderation_Service();
        $result = $moderation_service->reject_submission($id, $comment);

        if ($result) {
            wp_send_json_success(__('Meldung abgelehnt', 'abschussplan-hgmh'));
        } else {
            wp_send_json_error(__('Fehler beim Ablehnen der Meldung', 'abschussplan-hgmh'));
        }
    }
}
