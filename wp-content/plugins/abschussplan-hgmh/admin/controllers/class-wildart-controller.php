<?php
/**
 * Wildart Controller
 *
 * Handles the Master-Detail UI for wildart (game species) configuration
 * including categories, meldegruppen, limits, and Obmann assignments.
 *
 * Test: Instantiate AHGMH_Wildart_Controller and verify all wp_ajax_*
 *       hooks are registered via has_action().
 *
 * @package AbschussplanHGMH
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Manages wildart CRUD and configuration through AJAX.
 */
class AHGMH_Wildart_Controller {

    /** @var AHGMH_Wildart_Service */
    private $wildart_service;

    /** @var AHGMH_Wildart_View */
    private $wildart_view;

    /** @var AHGMH_Limits_View */
    private $limits_view;

    /**
     * Constructor -- wires service, view and AJAX handlers.
     */
    public function __construct() {
        $this->wildart_service = new AHGMH_Wildart_Service();
        $this->wildart_view    = new AHGMH_Wildart_View();
        $this->limits_view     = new AHGMH_Limits_View();

        $this->register_ajax_handlers();
    }

    /**
     * Render Wildarten configuration page (promoted from settings sub-tab)
     */
    public function render_page() {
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
     * Render Jagdbezirke settings tab
     */
    private function render_jagdbezirke_settings() {
        // Initialize the Jagdbezirk controller and render its content
        $jagdbezirk_controller = new AHGMH_Jagdbezirk_Controller();
        echo $jagdbezirk_controller->render_tab_content();
    }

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
        <?php $this->limits_view->render($wildart, $categories, $meldegruppen); ?>
        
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

    /**
     * Register all AJAX handlers for wildart operations.
     */
    private function register_ajax_handlers() {
        add_action( 'wp_ajax_ahgmh_create_wildart', array( $this, 'ajax_create_wildart' ) );
        add_action( 'wp_ajax_ahgmh_delete_wildart', array( $this, 'ajax_delete_wildart' ) );
        add_action( 'wp_ajax_ahgmh_load_wildart_config', array( $this, 'ajax_load_wildart_config' ) );
        add_action( 'wp_ajax_ahgmh_save_wildart_categories', array( $this, 'ajax_save_wildart_categories' ) );
        add_action( 'wp_ajax_ahgmh_save_wildart_meldegruppen', array( $this, 'ajax_save_wildart_meldegruppen' ) );
        add_action( 'wp_ajax_ahgmh_toggle_limit_mode', array( $this, 'ajax_toggle_limit_mode' ) );
        add_action( 'wp_ajax_ahgmh_save_limits', array( $this, 'ajax_save_limits' ) );

        // Obmann assignment (Einrichtung tab — usermeta path via AHGMH_Permissions_Service)
        add_action( 'wp_ajax_ahgmh_assign_obmann',            array( $this, 'ajax_assign_obmann' ) );
        add_action( 'wp_ajax_ahgmh_remove_obmann',            array( $this, 'ajax_remove_obmann' ) );

        // Jagdbezirk ↔ Meldegruppe assignment (Einrichtung tab)
        add_action( 'wp_ajax_ahgmh_save_meldegruppe_jagdbezirke', array( $this, 'ajax_save_meldegruppe_jagdbezirke' ) );

        // Keep DB tables in sync whenever Meldegruppen are saved via the Wildart-Config UI
        add_action( 'ahgmh_meldegruppen_updated', array( $this, 'on_meldegruppen_updated' ), 10, 2 );
    }

    /**
     * Sync DB Meldegruppen table when options-based config is saved.
     *
     * @param string $wildart     Wildart name
     * @param array  $meldegruppen Updated list of Meldegruppe names
     */
    public function on_meldegruppen_updated( $wildart, $meldegruppen ) {
        $repo = new AHGMH_Jagdbezirk_Repository();
        $repo->sync_meldegruppen_for_wildart( $wildart, $meldegruppen );
    }

    /**
     * AJAX: Create a new wildart.
     *
     * Test: POST ahgmh_create_wildart with name = 'Schwarzwild'.
     *       Expect success with species array containing the new name.
     *       Posting an empty name must return an error.
     */
    public function ajax_create_wildart() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $name = AHGMH_Validation_Service::validate_species_name( $_POST['name'] ?? '' );
            if ( ! $name ) {
                wp_send_json_error( __( 'Ungültiger Wildart-Name', 'abschussplan-hgmh' ) );
                return;
            }

            $result = $this->wildart_service->create_wildart( $name );
            wp_send_json_success( $result );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Erstellen: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Delete a wildart.
     *
     * Test: POST ahgmh_delete_wildart with wildart = 'Schwarzwild'.
     *       Expect success. Posting an empty wildart must return error.
     */
    public function ajax_delete_wildart() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart nicht angegeben', 'abschussplan-hgmh' ) );
                return;
            }

            $result = $this->wildart_service->delete_wildart( $wildart );
            wp_send_json_success( $result );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Löschen: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Load wildart configuration panel (HTML).
     *
     * Test: POST ahgmh_load_wildart_config with wildart = 'Rotwild'.
     *       Expect a success response containing HTML string.
     */
    public function ajax_load_wildart_config() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart nicht angegeben', 'abschussplan-hgmh' ) );
                return;
            }

            $config = $this->wildart_service->get_wildart_config( $wildart );
            $html   = $this->wildart_view->render_detail_panel( $wildart, $config );

            wp_send_json_success( $html );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Laden: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Save wildart categories.
     *
     * Test: POST ahgmh_save_wildart_categories with wildart = 'Rotwild'
     *       and categories = ['AK0', 'AK1']. Expect success.
     */
    public function ajax_save_wildart_categories() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart    = sanitize_text_field( $_POST['wildart'] ?? '' );
            $categories = AHGMH_Validation_Service::sanitize_text_array( $_POST['categories'] ?? array() );

            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart nicht angegeben', 'abschussplan-hgmh' ) );
                return;
            }

            $this->wildart_service->save_categories( $wildart, $categories );
            wp_send_json_success( array(
                'message' => __( 'Kategorien erfolgreich gespeichert', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Speichern: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Save wildart meldegruppen.
     *
     * Test: POST ahgmh_save_wildart_meldegruppen with wildart and a
     *       meldegruppen array. Expect success.
     */
    public function ajax_save_wildart_meldegruppen() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart      = sanitize_text_field( $_POST['wildart'] ?? '' );
            $meldegruppen = AHGMH_Validation_Service::sanitize_text_array( $_POST['meldegruppen'] ?? array() );

            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart nicht angegeben', 'abschussplan-hgmh' ) );
                return;
            }

            $this->wildart_service->save_meldegruppen( $wildart, $meldegruppen );
            wp_send_json_success( array(
                'message' => __( 'Meldegruppen erfolgreich gespeichert', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Speichern: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Toggle limit mode between per-meldegruppe and total.
     *
     * Test: POST ahgmh_toggle_limit_mode with wildart and mode. Invalid
     *       mode values must return an error.
     */
    public function ajax_toggle_limit_mode() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
            $mode    = sanitize_text_field( $_POST['mode'] ?? '' );

            if ( empty( $wildart ) || ! in_array( $mode, array( 'meldegruppen_specific', 'hegegemeinschaft_total' ), true ) ) {
                wp_send_json_error( __( 'Ungültige Parameter', 'abschussplan-hgmh' ) );
                return;
            }

            $this->wildart_service->set_limit_mode( $wildart, $mode );
            wp_send_json_success( array(
                'message' => __( 'Limit-Modus erfolgreich geändert', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Ändern des Modus: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Save hunting limits.
     *
     * Test: POST ahgmh_save_limits with wildart and a limits array.
     *       Expect success.
     */
    public function ajax_save_limits() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
            $limits  = $_POST['limits'] ?? array();

            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart nicht angegeben', 'abschussplan-hgmh' ) );
                return;
            }

            $validated = AHGMH_Validation_Service::validate_wildart_data( array( 'limits' => $limits ) );
            $this->wildart_service->save_limits( $wildart, $validated['limits'] );

            wp_send_json_success( array(
                'message' => __( 'Limits erfolgreich gespeichert', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Speichern der Limits: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Assign Obmann to a meldegruppe (Einrichtung tab).
     * Uses the canonical usermeta path via AHGMH_Permissions_Service.
     *
     * POST: wildart, meldegruppe, user_id
     */
    public function ajax_assign_obmann() {
        AHGMH_Validation_Service::verify_ajax_request();

        $wildart     = sanitize_text_field( $_POST['wildart'] ?? '' );
        $meldegruppe = sanitize_text_field( $_POST['meldegruppe'] ?? '' );
        $user_id     = absint( $_POST['user_id'] ?? 0 );

        if ( empty( $wildart ) || empty( $meldegruppe ) || $user_id <= 0 ) {
            wp_send_json_error( __( 'Ungültige Parameter', 'abschussplan-hgmh' ) );
            return;
        }

        $user = get_user_by( 'ID', $user_id );
        if ( ! $user ) {
            wp_send_json_error( __( 'Benutzer nicht gefunden', 'abschussplan-hgmh' ) );
            return;
        }

        if ( AHGMH_Permissions_Service::assign_user_to_meldegruppe( $user_id, $wildart, $meldegruppe ) ) {
            wp_send_json_success( [
                'message'      => sprintf(
                    __( '%s erfolgreich als Obmann für %s (%s) zugewiesen', 'abschussplan-hgmh' ),
                    $user->display_name, $meldegruppe, $wildart
                ),
                'user_id'      => $user_id,
                'display_name' => $user->display_name,
                'meldegruppe'  => $meldegruppe,
            ] );
        } else {
            wp_send_json_error( __( 'Fehler beim Zuweisen des Obmanns', 'abschussplan-hgmh' ) );
        }
    }

    /**
     * AJAX: Remove an Obmann assignment (Einrichtung tab).
     * Uses the canonical usermeta path via AHGMH_Permissions_Service.
     *
     * POST: wildart, user_id
     */
    public function ajax_remove_obmann() {
        AHGMH_Validation_Service::verify_ajax_request();

        $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
        $user_id = absint( $_POST['user_id'] ?? 0 );

        if ( empty( $wildart ) || $user_id <= 0 ) {
            wp_send_json_error( __( 'Ungültige Parameter', 'abschussplan-hgmh' ) );
            return;
        }

        if ( AHGMH_Permissions_Service::remove_user_assignment( $user_id, $wildart ) ) {
            wp_send_json_success( [
                'message' => __( 'Obmann-Zuweisung erfolgreich entfernt', 'abschussplan-hgmh' ),
                'user_id' => $user_id,
            ] );
        } else {
            wp_send_json_error( __( 'Fehler beim Entfernen der Obmann-Zuweisung', 'abschussplan-hgmh' ) );
        }
    }

    /**
     * AJAX: Save which Jagdbezirke belong to a specific Meldegruppe (Einrichtung tab).
     *
     * POST: meldegruppe_id (int), jagdbezirk_ids (int[])
     */
    public function ajax_save_meldegruppe_jagdbezirke() {
        AHGMH_Validation_Service::verify_ajax_request();

        $meldegruppe_id  = absint( $_POST['meldegruppe_id'] ?? 0 );
        $jagdbezirk_ids  = isset( $_POST['jagdbezirk_ids'] ) ? array_map( 'absint', (array) $_POST['jagdbezirk_ids'] ) : [];

        if ( $meldegruppe_id <= 0 ) {
            wp_send_json_error( __( 'Ungültige Meldegruppe-ID', 'abschussplan-hgmh' ) );
            return;
        }

        $repo   = new AHGMH_Jagdbezirk_Repository();
        $result = $repo->save_jagdbezirke_for_meldegruppe( $meldegruppe_id, $jagdbezirk_ids );

        if ( $result ) {
            wp_send_json_success( [
                'message'         => __( 'Jagdbezirke erfolgreich gespeichert', 'abschussplan-hgmh' ),
                'meldegruppe_id'  => $meldegruppe_id,
                'jagdbezirk_ids' => $jagdbezirk_ids,
            ] );
        } else {
            wp_send_json_error( __( 'Fehler beim Speichern der Jagdbezirke', 'abschussplan-hgmh' ) );
        }
    }

    /**
     * AJAX: Get Obmann assignments (legacy stub, kept for backwards compat).
     *
     * POST: optional wildart
     */
    public function ajax_get_obmann_assignments() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart     = isset( $_POST['wildart'] ) ? sanitize_text_field( $_POST['wildart'] ) : null;
            $assignments = $this->wildart_service->get_obmann_assignments( $wildart );

            wp_send_json_success( array( 'assignments' => $assignments ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Laden der Zuweisungen: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Save the display order of wildarten.
     *
     * Test: POST with order = ['Damwild', 'Rotwild']. Expect success.
     */
    public function ajax_save_wildart_order() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $order = isset( $_POST['order'] ) ? $_POST['order'] : array();

            if ( ! is_array( $order ) ) {
                wp_send_json_error( __( 'Ungültige Reihenfolge-Daten', 'abschussplan-hgmh' ) );
                return;
            }

            $order  = array_map( 'sanitize_text_field', $order );
            $this->wildart_service->save_wildart_order( $order );

            wp_send_json_success( array(
                'message' => __( 'Reihenfolge erfolgreich gespeichert', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error(
                __( 'Fehler beim Speichern: ', 'abschussplan-hgmh' ) . esc_html( $e->getMessage() )
            );
        }
    }

    /**
     * AJAX: Get meldegruppen for a specific wildart.
     *
     * Test: POST with wildart = 'Rotwild'. Expect meldegruppen array.
     */
    public function ajax_get_meldegruppen_for_wildart() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $wildart = sanitize_text_field( $_POST['wildart'] ?? '' );
            if ( empty( $wildart ) ) {
                wp_send_json_error( __( 'Wildart erforderlich', 'abschussplan-hgmh' ) );
                return;
            }

            $meldegruppen = $this->wildart_service->get_meldegruppen_for_wildart( $wildart );
            wp_send_json_success( array( 'meldegruppen' => $meldegruppen ) );
        } catch ( Exception $e ) {
            wp_send_json_error( esc_html( $e->getMessage() ) );
        }
    }

    /**
     * AJAX: Reset all Obmann assignments.
     *
     * Test: POST ahgmh_reset_all_assignments. Expect success.
     */
    public function ajax_reset_all_assignments() {
        AHGMH_Validation_Service::verify_ajax_request();

        try {
            $this->wildart_service->reset_all_obmann_assignments();
            wp_send_json_success( array(
                'message' => __( 'Alle Zuweisungen zurückgesetzt', 'abschussplan-hgmh' ),
            ) );
        } catch ( Exception $e ) {
            wp_send_json_error( esc_html( $e->getMessage() ) );
        }
    }

    /**
     * Render wildart configuration section.
     *
     * @return string Rendered HTML.
     */
    public function render_config_section() {
        $wildarten = $this->wildart_service->get_all_wildarten();
        return $this->wildart_view->render_master_detail_ui( $wildarten );
    }
}
