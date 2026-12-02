<?php
/**
 * Database Handler Class
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Creates and drops the plugin tables. All data access lives in the repositories
 * (includes/repositories/) and AHGMH_Summary_Service; the other public methods are
 * deprecated one-line forwards, kept for access via abschussplan_hgmh()->database.
 */
class AHGMH_Database_Handler {
    /**
     * Table name
     */
    private $table_name;

    /**
     * Statuses that count towards the IST value of a limit.
     *
     * @deprecated Use HGMH_Submission_Repository::COUNTED_STATUSES (kept for access via AHGMH_Database_Handler).
     */
    const COUNTED_STATUSES = HGMH_Submission_Repository::COUNTED_STATUSES;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'hgmh_submissions_v2';
    }

    /**
     * Create all plugin database tables.
     * Only creates the current normalized schema (hgmh_* prefix).
     */
    public function create_table() {
        global $wpdb;

        // Drop tables removed in previous versions so stale schemas do not persist.
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hgmh_page_views" );
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hgmh_operation_log_details" );
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hgmh_operation_logs" );

        // Create meldegruppen configuration tables
        $this->create_meldegruppen_config_table();
        $this->create_meldegruppen_limits_table();

        // Create all v2 normalized schema tables (submissions, wildarten,
        // eigenjagdbezirke, meldegruppen, moderation history, activity log, email log)
        $this->create_v2_schema_tables();
    }
    
    /**
     * Get the main submissions table name
     */
    public function get_table_name() {
        return $this->table_name;
    }

    /**
     * Create all v2 normalized schema tables needed by the current codebase.
     * Uses CREATE TABLE IF NOT EXISTS so it is safe to call on existing installs.
     */
    private function create_v2_schema_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_wildarten (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            display_order int(11) DEFAULT 0,
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY name (name),
            KEY is_active (is_active)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_meldegruppen (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            wildart_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            obmann_user_id bigint(20) DEFAULT NULL,
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY wildart_name (wildart_id, name),
            KEY wildart_id (wildart_id),
            KEY obmann_user_id (obmann_user_id)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_eigenjagdbezirke (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            meldegruppe_id bigint(20) NOT NULL,
            name varchar(255) NOT NULL,
            description text,
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY meldegruppe_name (meldegruppe_id, name),
            KEY meldegruppe_id (meldegruppe_id)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_jagdbezirk_meldegruppen (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            jagdbezirk_id bigint(20) NOT NULL,
            meldegruppe_id bigint(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY jagdbezirk_meldegruppe (jagdbezirk_id, meldegruppe_id),
            KEY jagdbezirk_id (jagdbezirk_id),
            KEY meldegruppe_id (meldegruppe_id)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_submissions_v2 (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            wildart_id bigint(20) NOT NULL,
            eigenjagdbezirk_id bigint(20) NOT NULL,
            category varchar(100) NOT NULL,
            harvest_date datetime NOT NULL,
            wus_number varchar(50) DEFAULT NULL,
            notes text DEFAULT NULL,
            internal_note text,
            submitted_by_user_id bigint(20) DEFAULT NULL,
            submitted_by_email varchar(255) DEFAULT NULL,
            submitted_at datetime DEFAULT CURRENT_TIMESTAMP,
            status varchar(50) DEFAULT 'pending_email',
            verification_token varchar(64) DEFAULT NULL,
            verified_at datetime DEFAULT NULL,
            approved_by_user_id bigint(20) DEFAULT NULL,
            approved_at datetime DEFAULT NULL,
            approval_comment text,
            time_to_email_verify int(11) DEFAULT NULL,
            time_to_approval int(11) DEFAULT NULL,
            total_processing_time int(11) DEFAULT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY wildart_id (wildart_id),
            KEY eigenjagdbezirk_id (eigenjagdbezirk_id),
            KEY status (status),
            KEY harvest_date (harvest_date)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_moderation_history (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            submission_id bigint(20) NOT NULL,
            action varchar(50) NOT NULL,
            performed_by_user_id bigint(20) DEFAULT NULL,
            performed_by_email varchar(255) DEFAULT NULL,
            old_status varchar(50) DEFAULT NULL,
            new_status varchar(50) DEFAULT NULL,
            comment text,
            performed_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY submission_id (submission_id),
            KEY performed_by_user_id (performed_by_user_id),
            KEY action (action)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_activity_log (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) DEFAULT NULL,
            user_email varchar(255) DEFAULT NULL,
            ip_address_hash varchar(64),
            action varchar(100) NOT NULL,
            entity_type varchar(50) DEFAULT NULL,
            entity_id bigint(20) DEFAULT NULL,
            details text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset_collate;" );

        dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}hgmh_email_log (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            submission_id bigint(20) DEFAULT NULL,
            email_type varchar(50) NOT NULL,
            recipient_email varchar(255) NOT NULL,
            subject varchar(255) DEFAULT NULL,
            body text,
            status varchar(20) DEFAULT 'sent',
            error_message text,
            sent_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY submission_id (submission_id),
            KEY email_type (email_type),
            KEY recipient_email (recipient_email),
            KEY sent_at (sent_at)
        ) $charset_collate;" );
    }

    /**
     * Create the meldegruppen configuration table for wildart-specific settings
     */
    public function create_meldegruppen_config_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'hgmh_meldegruppen_config';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            wildart varchar(50) NULL,
            meldegruppe varchar(100) NOT NULL,
            jagdbezirke text,
            kategorie varchar(100) DEFAULT NULL,
            limit_value int(11) DEFAULT NULL,
            limit_mode enum('meldegruppen_specific','hegegemeinschaft_total') DEFAULT 'meldegruppen_specific',
            is_wildart_specific tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            KEY wildart_idx (wildart),
            KEY meldegruppe_idx (meldegruppe),
            KEY wildart_meldegruppe_kategorie_idx (wildart, meldegruppe, kategorie)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        }

        /**
        * Create the meldegruppen-specific limits table
        */
    public function create_meldegruppen_limits_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            species varchar(50) NOT NULL,
            meldegruppe varchar(100) NULL,
            category varchar(100) NOT NULL,
            max_count int(11) NOT NULL DEFAULT 0,
            allow_exceeding tinyint(1) NOT NULL DEFAULT 0,
            has_custom_limits tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_species_meldegruppe_category (species, meldegruppe, category),
            KEY species_idx (species),
            KEY meldegruppe_idx (meldegruppe),
            KEY category_idx (category)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
     
    /**
     * @deprecated Use HGMH_Submission_Repository::create_from_names() (kept for access via abschussplan_hgmh()->database).
     */
    public function insert_submission($data) {
        return (new HGMH_Submission_Repository())->create_from_names($data);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::get_submissions() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_submissions($limit = 10, $offset = 0, $approved_only = false) {
        return (new HGMH_Submission_Repository())->get_submissions($limit, $offset, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::find_as_array() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_submission_by_id($id) {
        return (new HGMH_Submission_Repository())->find_as_array($id);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions($approved_only = false) {
        return (new HGMH_Submission_Repository())->count_submissions($approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_this_month() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_this_month() {
        return (new HGMH_Submission_Repository())->count_submissions_this_month();
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_active_users() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_active_users() {
        return (new HGMH_Submission_Repository())->count_active_users();
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_by_species_category() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_by_species_category($species, $category) {
        return (new HGMH_Submission_Repository())->count_submissions_by_species_category($species, $category);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::delete() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_submission($id) {
        return (new HGMH_Submission_Repository())->delete($id);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::update_nonempty_fields() (kept for access via abschussplan_hgmh()->database).
     */
    public function update_submission($id, $data) {
        return (new HGMH_Submission_Repository())->update_nonempty_fields($id, $data);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::delete_submissions_by_species() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_submissions_by_species($species) {
        return (new HGMH_Submission_Repository())->delete_submissions_by_species($species);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::get_category_counts() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_category_counts($species = '', $meldegruppe = '', $jagdbezirk = '') {
        return (new HGMH_Submission_Repository())->get_category_counts($species, $meldegruppe, $jagdbezirk);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::get_submissions_by_species() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_submissions_by_species($limit = 10, $offset = 0, $species = '', $approved_only = false) {
        return (new HGMH_Submission_Repository())->get_submissions_by_species($limit, $offset, $species, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_by_species() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_by_species($species = '', $approved_only = false) {
        return (new HGMH_Submission_Repository())->count_submissions_by_species($species, $approved_only);
    }
     
    /**
     * @deprecated Use HGMH_Submission_Repository::get_submissions_by_species_and_meldegruppe() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_submissions_by_species_and_meldegruppe($species, $meldegruppe, $limit = 10, $offset = 0, $approved_only = false) {
        return (new HGMH_Submission_Repository())->get_submissions_by_species_and_meldegruppe($species, $meldegruppe, $limit, $offset, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_by_species_and_meldegruppe() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_by_species_and_meldegruppe($species, $meldegruppe, $approved_only = false) {
        return (new HGMH_Submission_Repository())->count_submissions_by_species_and_meldegruppe($species, $meldegruppe, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::get_submissions_by_meldegruppe() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_submissions_by_meldegruppe($meldegruppe, $limit = 10, $offset = 0, $approved_only = false) {
        return (new HGMH_Submission_Repository())->get_submissions_by_meldegruppe($meldegruppe, $limit, $offset, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_by_meldegruppe() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_by_meldegruppe($meldegruppe, $approved_only = false) {
        return (new HGMH_Submission_Repository())->count_submissions_by_meldegruppe($meldegruppe, $approved_only);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::check_wus_exists() (kept for access via abschussplan_hgmh()->database).
     */
    public function check_wus_exists($wus_number) {
        return (new HGMH_Submission_Repository())->check_wus_exists($wus_number);
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::is_wildart_specific_enabled() (kept for access via abschussplan_hgmh()->database).
     */
    public function is_wildart_specific_enabled() {
        return (new AHGMH_Meldegruppe_Repository())->is_wildart_specific_enabled();
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::set_wildart_specific_mode() (kept for access via abschussplan_hgmh()->database).
     */
    public function set_wildart_specific_mode($enabled) {
        (new AHGMH_Meldegruppe_Repository())->set_wildart_specific_mode($enabled);
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::get_for_wildart_by_mode() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_meldegruppen_for_wildart($wildart = '') {
        return (new AHGMH_Meldegruppe_Repository())->get_for_wildart_by_mode($wildart);
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::get_global_names() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_global_meldegruppen() {
        return (new AHGMH_Meldegruppe_Repository())->get_global_names();
    }
    
    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::exists_unsanitized() (kept for access via abschussplan_hgmh()->database).
     */
    public function meldegruppe_exists_for_wildart($wildart, $meldegruppe) {
        return (new AHGMH_Meldegruppe_Repository())->exists_unsanitized($wildart, $meldegruppe);
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::save_config_table_rows() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_meldegruppen_config($wildart, $meldegruppen, $jagdbezirke_map = array()) {
        (new AHGMH_Meldegruppe_Repository())->save_config_table_rows($wildart, $meldegruppen, $jagdbezirke_map);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::delete_all_submissions() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_all_submissions() {
        return (new HGMH_Submission_Repository())->delete_all_submissions();
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::meldegruppe_has_custom_limits() (kept for access via abschussplan_hgmh()->database).
     */
    public function meldegruppe_has_custom_limits($species, $meldegruppe) {
        return (new AHGMH_Limits_Repository())->meldegruppe_has_custom_limits($species, $meldegruppe);
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::get_meldegruppen_limits() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_meldegruppen_limits($species, $meldegruppe = null) {
        return (new AHGMH_Limits_Repository())->get_meldegruppen_limits($species, $meldegruppe);
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::get_meldegruppen_allow_exceeding() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_meldegruppen_allow_exceeding($species, $meldegruppe = null) {
        return (new AHGMH_Limits_Repository())->get_meldegruppen_allow_exceeding($species, $meldegruppe);
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::save_meldegruppen_limits() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_meldegruppen_limits($species, $meldegruppe, $limits, $allow_exceeding = array(), $has_custom_limits = true) {
        return (new AHGMH_Limits_Repository())->save_meldegruppen_limits($species, $meldegruppe, $limits, $allow_exceeding, $has_custom_limits);
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::toggle_meldegruppe_custom_limits() (kept for access via abschussplan_hgmh()->database).
     */
    public function toggle_meldegruppe_custom_limits($species, $meldegruppe, $has_custom_limits) {
        return (new AHGMH_Limits_Repository())->toggle_meldegruppe_custom_limits($species, $meldegruppe, $has_custom_limits);
    }

    /**
     * @deprecated Use AHGMH_Limits_Repository::get_applicable_limits() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_applicable_limits($species, $meldegruppe, $category) {
        return (new AHGMH_Limits_Repository())->get_applicable_limits($species, $meldegruppe, $category);
    }
    
    /**
     * Remove all plugin data (for uninstall)
     */
    public static function cleanup_database() {
        global $wpdb;

        $tables = array(
            'hgmh_submissions_v2',
            'hgmh_eigenjagdbezirke',
            'hgmh_jagdbezirk_meldegruppen',
            'hgmh_meldegruppen',
            'hgmh_wildarten',
            'hgmh_moderation_history',
            'hgmh_activity_log',
            'hgmh_email_log',
            'hgmh_meldegruppen_config',
            'hgmh_meldegruppen_limits',
        );

        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
        }
    }
    
    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::get_all_flat() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_jagdbezirke() {
        return (new AHGMH_Jagdbezirk_Repository())->get_all_flat();
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::get_active_flat() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_active_jagdbezirke() {
        return (new AHGMH_Jagdbezirk_Repository())->get_active_flat();
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::insert_legacy() (kept for access via abschussplan_hgmh()->database).
     */
    public function insert_jagdbezirk($data) {
        return (new AHGMH_Jagdbezirk_Repository())->insert_legacy($data);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::update_legacy() (kept for access via abschussplan_hgmh()->database).
     */
    public function update_jagdbezirk($id, $data) {
        return (new AHGMH_Jagdbezirk_Repository())->update_legacy($id, $data);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::delete_row() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_jagdbezirk($id) {
        return (new AHGMH_Jagdbezirk_Repository())->delete_row($id);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::delete_all() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_all_jagdbezirke() {
        return (new AHGMH_Jagdbezirk_Repository())->delete_all();
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::get_by_wildart() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_wildart_jagdbezirke($wildart) {
        return (new AHGMH_Jagdbezirk_Repository())->get_by_wildart($wildart);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::save_for_wildart() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_wildart_jagdbezirk($wildart, $jagdbezirk_data) {
        return (new AHGMH_Jagdbezirk_Repository())->save_for_wildart($wildart, $jagdbezirk_data);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::save_global() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_global_jagdbezirk($jagdbezirk_data) {
        return (new AHGMH_Jagdbezirk_Repository())->save_global($jagdbezirk_data);
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::clear_global() (kept for access via abschussplan_hgmh()->database).
     */
    public function clear_global_jagdbezirke() {
        return (new AHGMH_Jagdbezirk_Repository())->clear_global();
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::clear_wildart_specific() (kept for access via abschussplan_hgmh()->database).
     */
    public function clear_wildart_jagdbezirke() {
        return (new AHGMH_Jagdbezirk_Repository())->clear_wildart_specific();
    }

    /**
     * @deprecated Use AHGMH_Meldegruppe_Repository::get_all_names_from_table() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_all_meldegruppen() {
        return (new AHGMH_Meldegruppe_Repository())->get_all_names_from_table();
    }

    /**
     * @deprecated Use AHGMH_Jagdbezirk_Repository::get_by_meldegruppe_name() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_jagdbezirke_by_meldegruppe($meldegruppe) {
        return (new AHGMH_Jagdbezirk_Repository())->get_by_meldegruppe_name($meldegruppe);
    }

    /**
     * @deprecated Use AHGMH_Summary_Service::get_public_summary_data() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_public_summary_data($species = '', $meldegruppe = '') {
        return (new AHGMH_Summary_Service())->get_public_summary_data($species, $meldegruppe);
    }
    
    /**
     * @deprecated Use AHGMH_Wildart_Repository::initialize_settings() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_wildart($wildart_name) {
        return (new AHGMH_Wildart_Repository())->initialize_settings($wildart_name);
    }
    
    /**
     * @deprecated Use AHGMH_Wildart_Repository::delete_data() (kept for access via abschussplan_hgmh()->database).
     */
    public function delete_wildart($wildart_name, $confirm_delete_data = false) {
        return (new AHGMH_Wildart_Repository())->delete_data($wildart_name, $confirm_delete_data);
    }
    
    /**
     * @deprecated Use AHGMH_Wildart_Repository::save_categories_unchecked() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_wildart_categories($wildart, $categories) {
        return (new AHGMH_Wildart_Repository())->save_categories_unchecked($wildart, $categories);
    }
    
    /**
     * @deprecated Use AHGMH_Wildart_Repository::save_meldegruppen_to_config_table() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_wildart_meldegruppen($wildart, $meldegruppen) {
        return (new AHGMH_Wildart_Repository())->save_meldegruppen_to_config_table($wildart, $meldegruppen);
    }
    
    /**
     * @deprecated Use AHGMH_Wildart_Repository::get_overview_stats() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_wildart_overview_stats($wildart) {
        return (new AHGMH_Wildart_Repository())->get_overview_stats($wildart);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::set_wildart_limit_mode() (kept for access via abschussplan_hgmh()->database).
     */
    public function set_wildart_limit_mode($wildart, $mode) {
        return (new AHGMH_Limits_Repository())->set_wildart_limit_mode($wildart, $mode);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::get_wildart_limit_mode() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_wildart_limit_mode($wildart) {
        return (new AHGMH_Limits_Repository())->get_wildart_limit_mode($wildart);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::save_meldegruppen_limit() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_meldegruppen_limit($wildart, $meldegruppe, $kategorie, $limit) {
        return (new AHGMH_Limits_Repository())->save_meldegruppen_limit($wildart, $meldegruppe, $kategorie, $limit);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::save_hegegemeinschaft_limit() (kept for access via abschussplan_hgmh()->database).
     */
    public function save_hegegemeinschaft_limit($wildart, $kategorie, $limit) {
        return (new AHGMH_Limits_Repository())->save_hegegemeinschaft_limit($wildart, $kategorie, $limit);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::get_hegegemeinschaft_limit() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_hegegemeinschaft_limit($wildart, $kategorie) {
        return (new AHGMH_Limits_Repository())->get_hegegemeinschaft_limit($wildart, $kategorie);
    }
    
    /**
     * @deprecated Use AHGMH_Summary_Service::get_status_badge() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_status_badge($ist, $soll) {
        return (new AHGMH_Summary_Service())->get_status_badge($ist, $soll);
    }
    
    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_by_species_category_meldegruppe() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_by_species_category_meldegruppe($species, $category, $meldegruppe) {
        return (new HGMH_Submission_Repository())->count_submissions_by_species_category_meldegruppe($species, $category, $meldegruppe);
    }
    
    /**
     * @deprecated Use AHGMH_Limits_Repository::get_applicable_limit() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_applicable_limit($species, $meldegruppe, $category) {
        return (new AHGMH_Limits_Repository())->get_applicable_limit($species, $meldegruppe, $category);
    }

    /**
     * @deprecated Use AHGMH_Wildart_Repository::has_submissions() (kept for access via abschussplan_hgmh()->database).
     */
    public function check_wildart_has_submissions($wildart) {
        return (new AHGMH_Wildart_Repository())->has_submissions($wildart);
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_this_month_by_status() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_this_month_by_status() {
        return (new HGMH_Submission_Repository())->count_submissions_this_month_by_status();
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::count_submissions_last_month() (kept for access via abschussplan_hgmh()->database).
     */
    public function count_submissions_last_month() {
        return (new HGMH_Submission_Repository())->count_submissions_last_month();
    }

    /**
     * @deprecated Use HGMH_Submission_Repository::get_status_counts_by_species() (kept for access via abschussplan_hgmh()->database).
     */
    public function get_status_counts_by_species() {
        return (new HGMH_Submission_Repository())->get_status_counts_by_species();
    }
}
