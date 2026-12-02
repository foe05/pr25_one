<?php
/**
 * Settings Controller
 * Einstellungen-Seite und zugehörige AJAX-Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Settings_Controller {

    /**
     * Constructor - registers AJAX handlers
     */
    public function __construct() {
        add_action('wp_ajax_ahgmh_save_log_api_key', array($this, 'ajax_save_log_api_key'));

        // Migration AJAX handlers
        add_action('wp_ajax_ahgmh_run_migration', array($this, 'ajax_run_migration'));
        add_action('wp_ajax_ahgmh_rollback_migration', array($this, 'ajax_rollback_migration'));
    }

    /**
     * Render settings page with tabs
     *
     * Settings tabs: Datenbank, Export-Konfiguration, Logging, Migrationen
     * (Wildarten-Konfiguration and Jagdbezirke moved to dedicated Wildarten page)
     */
    public function render_page() {
        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'database';
        $view = new AHGMH_Settings_View();
        ?>
        <div class="wrap ahgmh-admin-modern">
            <h1 class="ahgmh-page-title">
                <span class="dashicons dashicons-admin-settings"></span>
                <?php echo esc_html__('Einstellungen', 'abschussplan-hgmh'); ?>
            </h1>

            <nav class="nav-tab-wrapper">
                <a href="<?php echo esc_url(admin_url('admin.php?page=abschussplan-hgmh-settings&tab=database')); ?>"
                   class="nav-tab <?php echo $active_tab === 'database' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Datenbank', 'abschussplan-hgmh'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=abschussplan-hgmh-settings&tab=logging')); ?>"
                   class="nav-tab <?php echo $active_tab === 'logging' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Logging', 'abschussplan-hgmh'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=abschussplan-hgmh-settings&tab=migrations')); ?>"
                   class="nav-tab <?php echo $active_tab === 'migrations' ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html__('Migrationen', 'abschussplan-hgmh'); ?>
                </a>
            </nav>

            <!-- Tab Content -->
            <div class="ahgmh-tab-content">
                <?php
                switch ($active_tab) {
                    case 'database':
                        $view->render_database_settings();
                        break;
                    case 'logging':
                        $view->render_logging_settings();
                        break;
                    case 'migrations':
                        $view->render_migrations_tab();
                        break;
                    default:
                        $view->render_database_settings();
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Run migration to target version
     */
    public function ajax_run_migration() {
        check_ajax_referer('ahgmh_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'abschussplan-hgmh'));
        }

        $target_version = isset($_POST['target_version']) ? intval($_POST['target_version']) : null;

        // Get migration manager instance
        $migration_manager = new AHGMH_Migration_Manager();

        // Run migrations
        $result = $migration_manager->migrate_to($target_version);

        if ($result['success']) {
            wp_send_json_success(array(
                'message' => __('Migration erfolgreich durchgeführt', 'abschussplan-hgmh'),
                'final_version' => $result['final_version'],
                'log' => $result['log']
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Migration fehlgeschlagen', 'abschussplan-hgmh'),
                'final_version' => $result['final_version'],
                'log' => $result['log']
            ));
        }
    }

    /**
     * AJAX: Rollback migration to target version
     */
    public function ajax_rollback_migration() {
        check_ajax_referer('ahgmh_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'abschussplan-hgmh'));
        }

        $target_version = isset($_POST['target_version']) ? intval($_POST['target_version']) : 0;

        if ($target_version < 0) {
            wp_send_json_error(__('Ungültige Zielversion', 'abschussplan-hgmh'));
        }

        // Get migration manager instance
        $migration_manager = new AHGMH_Migration_Manager();

        // Run rollback
        $result = $migration_manager->rollback_to($target_version);

        if ($result['success']) {
            wp_send_json_success(array(
                'message' => __('Rollback erfolgreich durchgeführt', 'abschussplan-hgmh'),
                'final_version' => $result['final_version'],
                'log' => $result['log']
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Rollback fehlgeschlagen', 'abschussplan-hgmh'),
                'final_version' => $result['final_version'],
                'log' => $result['log']
            ));
        }
    }

    /**
     * AJAX: Logging API-Key speichern
     */
    public function ajax_save_log_api_key() {
        if ( ! check_ajax_referer( 'ahgmh_admin_nonce', 'nonce', false ) ) {
            wp_send_json_error( __( 'Sicherheitsprüfung fehlgeschlagen', 'abschussplan-hgmh' ) );
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Keine Berechtigung', 'abschussplan-hgmh' ) );
            return;
        }

        $api_key = sanitize_text_field( $_POST['api_key'] ?? '' );
        update_option( 'hege_log_api_key', $api_key );

        wp_send_json_success( __( 'Gespeichert', 'abschussplan-hgmh' ) );
    }
}
