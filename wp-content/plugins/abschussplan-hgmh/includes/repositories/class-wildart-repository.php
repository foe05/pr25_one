<?php
/**
 * Wildart Repository Class
 * Data access layer for wildart operations
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Repository for handling wildart data persistence
 */
class AHGMH_Wildart_Repository {

    /**
     * @var wpdb
     */
    private $wpdb;

    /**
     * Submissions table name
     *
     * @var string
     */
    private $submissions_table;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->submissions_table = $wpdb->prefix . 'hgmh_submissions_v2';
    }

    /**
     * Option key for storing wildarten list
     */
    private $wildarten_option_key = 'ahgmh_species';

    /**
     * Option key prefix for wildart categories
     */
    private $categories_option_prefix = 'ahgmh_categories_';

    /**
     * Option key for wildart meldegruppen configuration
     */
    private $meldegruppen_option_key = 'ahgmh_wildart_meldegruppen';

    /**
     * Option key for wildart limit modes
     */
    private $limit_modes_option_key = 'ahgmh_limit_modes';

    /**
     * Option key for wildart limits
     */
    private $limits_option_key = 'ahgmh_wildart_limits';

    /**
     * Get all wildarten
     *
     * @return array Array of wildart names
     */
    public function get_all() {
        $wildarten = get_option($this->wildarten_option_key, ['Rotwild', 'Damwild', 'Rehwild']);

        // Sanitize output
        if (!is_array($wildarten)) {
            return ['Rotwild', 'Damwild', 'Rehwild'];
        }

        return array_map('sanitize_text_field', $wildarten);
    }

    /**
     * Get wildart by name (acts as ID in this system)
     *
     * @param string $wildart_name The wildart name
     * @return array|null Wildart data or null if not found
     */
    public function get_by_id($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $wildarten = $this->get_all();

        if (!in_array($wildart_name, $wildarten, true)) {
            return null;
        }

        return [
            'name' => $wildart_name,
            'categories' => $this->get_categories($wildart_name),
            'meldegruppen' => $this->get_meldegruppen($wildart_name),
            'limit_mode' => $this->get_limit_mode($wildart_name),
            'limits' => $this->get_limits($wildart_name)
        ];
    }

    /**
     * Check if a wildart exists
     *
     * @param string $wildart_name The wildart name
     * @return bool True if exists
     */
    public function exists($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $wildarten = $this->get_all();

        return in_array($wildart_name, $wildarten, true);
    }

    /**
     * Create a new wildart
     *
     * @param string $wildart_name The wildart name
     * @return bool True on success, false on failure
     * @throws Exception If wildart already exists or name is invalid
     */
    public function create($wildart_name) {
        $wildart_name = sanitize_text_field(trim($wildart_name));

        if (empty($wildart_name)) {
            throw new Exception('Wildart-Name darf nicht leer sein');
        }

        $wildarten = $this->get_all();

        if (in_array($wildart_name, $wildarten, true)) {
            throw new Exception('Wildart existiert bereits');
        }

        $wildarten[] = $wildart_name;
        $result = update_option($this->wildarten_option_key, $wildarten);

        if ($result) {
            // Initialize default categories for new wildart
            $this->initialize_default_categories($wildart_name);

            // Initialize default meldegruppen
            $this->initialize_default_meldegruppen($wildart_name);
        }

        return $result;
    }

    /**
     * Update a wildart (rename)
     *
     * @param string $old_name Current wildart name
     * @param string $new_name New wildart name
     * @return bool True on success, false on failure
     * @throws Exception If wildart not found or new name already exists
     */
    public function update($old_name, $new_name) {
        $old_name = sanitize_text_field(trim($old_name));
        $new_name = sanitize_text_field(trim($new_name));

        if (empty($new_name)) {
            throw new Exception('Neuer Wildart-Name darf nicht leer sein');
        }

        if ($old_name === $new_name) {
            return true; // No change needed
        }

        $wildarten = $this->get_all();
        $key = array_search($old_name, $wildarten, true);

        if ($key === false) {
            throw new Exception('Wildart nicht gefunden');
        }

        if (in_array($new_name, $wildarten, true)) {
            throw new Exception('Neue Wildart-Name existiert bereits');
        }

        // Update wildarten list
        $wildarten[$key] = $new_name;
        $result = update_option($this->wildarten_option_key, $wildarten);

        if ($result) {
            // Migrate categories
            $old_categories_key = $this->categories_option_prefix . sanitize_key($old_name);
            $new_categories_key = $this->categories_option_prefix . sanitize_key($new_name);
            $categories = get_option($old_categories_key, []);
            update_option($new_categories_key, $categories);
            delete_option($old_categories_key);

            // Migrate meldegruppen configuration
            $meldegruppen = get_option($this->meldegruppen_option_key, []);
            if (isset($meldegruppen[$old_name])) {
                $meldegruppen[$new_name] = $meldegruppen[$old_name];
                unset($meldegruppen[$old_name]);
                update_option($this->meldegruppen_option_key, $meldegruppen);
            }

            // Migrate limit modes
            $limit_modes = get_option($this->limit_modes_option_key, []);
            if (isset($limit_modes[$old_name])) {
                $limit_modes[$new_name] = $limit_modes[$old_name];
                unset($limit_modes[$old_name]);
                update_option($this->limit_modes_option_key, $limit_modes);
            }

            // Migrate limits
            $limits = get_option($this->limits_option_key, []);
            if (isset($limits[$old_name])) {
                $limits[$new_name] = $limits[$old_name];
                unset($limits[$old_name]);
                update_option($this->limits_option_key, $limits);
            }
        }

        return $result;
    }

    /**
     * Delete a wildart
     *
     * @param string $wildart_name The wildart name
     * @return bool True on success, false on failure
     * @throws Exception If wildart not found
     */
    public function delete($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $wildarten = $this->get_all();
        $key = array_search($wildart_name, $wildarten, true);

        if ($key === false) {
            throw new Exception('Wildart nicht gefunden');
        }

        // Remove from list
        unset($wildarten[$key]);
        $wildarten = array_values($wildarten); // Re-index array
        $result = update_option($this->wildarten_option_key, $wildarten);

        if ($result) {
            // Clean up related data
            $this->cleanup_wildart_data($wildart_name);
        }

        return $result;
    }

    /**
     * Get categories for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return array Array of category names
     */
    public function get_categories($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $categories_key = $this->categories_option_prefix . sanitize_key($wildart_name);
        $categories = get_option($categories_key, []);

        // If no categories exist, return defaults
        if (empty($categories)) {
            return $this->get_default_categories($wildart_name);
        }

        return is_array($categories) ? array_map('sanitize_text_field', $categories) : [];
    }

    /**
     * Save categories for a wildart
     *
     * @param string $wildart_name The wildart name
     * @param array $categories Array of category names
     * @return bool True on success, false on failure
     * @throws Exception If wildart not found
     */
    public function save_categories($wildart_name, $categories) {
        $wildart_name = sanitize_text_field($wildart_name);

        if (!$this->exists($wildart_name)) {
            throw new Exception('Wildart nicht gefunden');
        }

        // Sanitize and filter categories
        $sanitized_categories = [];
        if (is_array($categories)) {
            foreach ($categories as $category) {
                $category = sanitize_text_field(trim($category));
                if (!empty($category)) {
                    $sanitized_categories[] = $category;
                }
            }
        }

        $categories_key = $this->categories_option_prefix . sanitize_key($wildart_name);
        return update_option($categories_key, $sanitized_categories);
    }

    /**
     * Get meldegruppen for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return array Array of meldegruppen names
     */
    public function get_meldegruppen($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $meldegruppen = get_option($this->meldegruppen_option_key, []);

        if (isset($meldegruppen[$wildart_name]) && is_array($meldegruppen[$wildart_name])) {
            return array_map('sanitize_text_field', $meldegruppen[$wildart_name]);
        }

        // Return default meldegruppen
        return ['Gruppe_A', 'Gruppe_B'];
    }

    /**
     * Save meldegruppen for a wildart
     *
     * @param string $wildart_name The wildart name
     * @param array $meldegruppen Array of meldegruppen names
     * @return bool True on success, false on failure
     * @throws Exception If wildart not found
     */
    public function save_meldegruppen($wildart_name, $meldegruppen) {
        $wildart_name = sanitize_text_field($wildart_name);

        if (!$this->exists($wildart_name)) {
            throw new Exception('Wildart nicht gefunden');
        }

        // Sanitize and filter meldegruppen
        $sanitized_meldegruppen = [];
        if (is_array($meldegruppen)) {
            foreach ($meldegruppen as $meldegruppe) {
                $meldegruppe = sanitize_text_field(trim($meldegruppe));
                if (!empty($meldegruppe)) {
                    $sanitized_meldegruppen[] = $meldegruppe;
                }
            }
        }

        $all_meldegruppen = get_option($this->meldegruppen_option_key, []);
        $all_meldegruppen[$wildart_name] = $sanitized_meldegruppen;

        return update_option($this->meldegruppen_option_key, $all_meldegruppen);
    }

    /**
     * Get limit mode for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return string 'meldegruppen_specific' or 'hegegemeinschaft_total'
     */
    public function get_limit_mode($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $limit_modes = get_option($this->limit_modes_option_key, []);

        if (isset($limit_modes[$wildart_name])) {
            $mode = $limit_modes[$wildart_name];

            // Migration: Convert old 'jagdbezirk_specific' to 'meldegruppen_specific'
            if ($mode === 'jagdbezirk_specific') {
                $limit_modes[$wildart_name] = 'meldegruppen_specific';
                update_option($this->limit_modes_option_key, $limit_modes);
                return 'meldegruppen_specific';
            }

            return $mode;
        }

        // Default to intelligent detection
        $limits = $this->get_limits($wildart_name);
        return !empty($limits) ? 'meldegruppen_specific' : 'hegegemeinschaft_total';
    }

    /**
     * Set limit mode for a wildart
     *
     * @param string $wildart_name The wildart name
     * @param string $mode 'meldegruppen_specific' or 'hegegemeinschaft_total'
     * @return bool True on success, false on failure
     * @throws Exception If mode is invalid
     */
    public function set_limit_mode($wildart_name, $mode) {
        $wildart_name = sanitize_text_field($wildart_name);
        $mode = sanitize_text_field($mode);

        if (!in_array($mode, ['meldegruppen_specific', 'hegegemeinschaft_total'], true)) {
            throw new Exception('Ungültiger Limit-Modus');
        }

        $limit_modes = get_option($this->limit_modes_option_key, []);
        $limit_modes[$wildart_name] = $mode;

        return update_option($this->limit_modes_option_key, $limit_modes);
    }

    /**
     * Get limits for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return array Array of limits configuration
     */
    public function get_limits($wildart_name) {
        $wildart_name = sanitize_text_field($wildart_name);
        $limits = get_option($this->limits_option_key, []);

        return isset($limits[$wildart_name]) && is_array($limits[$wildart_name])
            ? $limits[$wildart_name]
            : [];
    }

    /**
     * Save limits for a wildart
     *
     * @param string $wildart_name The wildart name
     * @param array $limits Limits configuration
     * @return bool True on success, false on failure
     * @throws Exception If wildart not found
     */
    public function save_limits($wildart_name, $limits) {
        $wildart_name = sanitize_text_field($wildart_name);

        if (!$this->exists($wildart_name)) {
            throw new Exception('Wildart nicht gefunden');
        }

        $all_limits = get_option($this->limits_option_key, []);
        $all_limits[$wildart_name] = $limits;

        return update_option($this->limits_option_key, $all_limits);
    }

    /**
     * Initialize default categories for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return void
     */
    private function initialize_default_categories($wildart_name) {
        $default_categories = $this->get_default_categories($wildart_name);
        if (!empty($default_categories)) {
            $this->save_categories($wildart_name, $default_categories);
        }
    }

    /**
     * Initialize default meldegruppen for a wildart
     *
     * @param string $wildart_name The wildart name
     * @return void
     */
    private function initialize_default_meldegruppen($wildart_name) {
        $meldegruppen = get_option($this->meldegruppen_option_key, []);

        // Only initialize if not already set
        if (!isset($meldegruppen[$wildart_name]) || empty($meldegruppen[$wildart_name])) {
            $this->save_meldegruppen($wildart_name, ['Gruppe_A', 'Gruppe_B']);
        }
    }

    /**
     * Get default categories for a wildart species
     *
     * @param string $wildart_name The wildart name
     * @return array Array of default category names
     */
    private function get_default_categories($wildart_name) {
        $defaults = [
            'Rotwild' => [
                'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)',
                'Hirschkalb (AK 0)', 'Schmalspießer (AK1)', 'Junger Hirsch (AK 2)',
                'Mittelalter Hirsch (AK 3)', 'Alter Hirsch (AK 4)'
            ],
            'Damwild' => [
                'Wildkalb (AK0)', 'Schmaltier (AK 1)', 'Alttier (AK 2)',
                'Hirschkalb (AK 0)', 'Schmalspießer (AK1)', 'Junger Hirsch (AK 2)',
                'Mittelalter Hirsch (AK 3)', 'Alter Hirsch (AK 4)'
            ],
            'Rehwild' => [
                'Rehkitz', 'Rehgeiß', 'Rehbock'
            ]
        ];

        return isset($defaults[$wildart_name]) ? $defaults[$wildart_name] : [];
    }

    /**
     * Save wildart order
     *
     * @param array $ordered_wildarten Array of wildart names in desired order
     * @return bool True on success
     */
    public function save_order($ordered_wildarten) {
        $ordered_wildarten = array_map('sanitize_text_field', $ordered_wildarten);

        // Verify all wildarten exist
        $existing = $this->get_all();
        foreach ($ordered_wildarten as $wildart) {
            if (!in_array($wildart, $existing, true)) {
                return false; // Invalid wildart in order
            }
        }

        return update_option($this->wildarten_option_key, $ordered_wildarten);
    }

    /**
     * Clean up wildart-related data when deleting
     *
     * @param string $wildart_name The wildart name
     * @return void
     */
    private function cleanup_wildart_data($wildart_name) {
        // Remove categories
        $categories_key = $this->categories_option_prefix . sanitize_key($wildart_name);
        delete_option($categories_key);

        // Remove from meldegruppen
        $meldegruppen = get_option($this->meldegruppen_option_key, []);
        if (isset($meldegruppen[$wildart_name])) {
            unset($meldegruppen[$wildart_name]);
            update_option($this->meldegruppen_option_key, $meldegruppen);
        }

        // Remove from limits
        $limits = get_option($this->limits_option_key, []);
        if (isset($limits[$wildart_name])) {
            unset($limits[$wildart_name]);
            update_option($this->limits_option_key, $limits);
        }

        // Remove from limit modes
        $limit_modes = get_option($this->limit_modes_option_key, []);
        if (isset($limit_modes[$wildart_name])) {
            unset($limit_modes[$wildart_name]);
            update_option($this->limit_modes_option_key, $limit_modes);
        }
    }

    /**
     * Save wildart (creates or updates wildart-specific settings)
     *
     * Unlike create(): does not add the name to the species list, only initializes the category option and the (empty) meldegruppen config.
     */
    public function initialize_settings($wildart_name) {
        // Sanitize wildart name
        $wildart_name = sanitize_text_field($wildart_name);
        
        if (empty($wildart_name)) {
            throw new Exception(__('Wildart Name ist erforderlich.', 'abschussplan-hgmh'));
        }
        
        // Initialize empty categories and meldegruppen for new wildart
        $categories_key = 'ahgmh_categories_' . sanitize_key($wildart_name);
        if (!get_option($categories_key, false)) {
            update_option($categories_key, array());
        }
        
        // Initialize wildart-specific meldegruppen configuration
        $this->initialize_meldegruppen_config($wildart_name);
        
        return true;
    }

    /**
     * Delete wildart and optionally its data
     *
     * Unlike delete(): does not touch the species option; with $confirm_delete_data it removes submissions, the wildarten row, config/limit rows and options, otherwise it does nothing.
     */
    public function delete_data($wildart_name, $confirm_delete_data = false) {
        $wpdb = $this->wpdb;
        
        $wildart_name = sanitize_text_field($wildart_name);
        
        if (empty($wildart_name)) {
            throw new Exception(__('Wildart Name ist erforderlich.', 'abschussplan-hgmh'));
        }
        
        if ($confirm_delete_data) {
            // Delete all submissions for this wildart (look up ID first)
            $w_table    = $wpdb->prefix . 'hgmh_wildarten';
            $wildart_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $w_table WHERE name = %s",
                $wildart_name
            ) );

            if ($wildart_id) {
                $wpdb->delete($this->submissions_table, array('wildart_id' => $wildart_id), array('%d'));

                // Remove the wildart entry itself
                $wpdb->delete($w_table, array('id' => $wildart_id), array('%d'));
            }

            // Delete wildart-specific meldegruppen configuration
            $meldegruppen_config_table = $wpdb->prefix . 'hgmh_meldegruppen_config';
            $deleted_config = $wpdb->delete(
                $meldegruppen_config_table,
                array('wildart' => $wildart_name),
                array('%s')
            );
            
            // Delete wildart-specific limits
            $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
            $deleted_limits = $wpdb->delete(
                $limits_table,
                array('wildart' => $wildart_name),
                array('%s')
            );
            
            // Delete wildart-specific options
            $categories_key = 'ahgmh_categories_' . sanitize_key($wildart_name);
            delete_option($categories_key);
            
            $limits_key = 'abschuss_category_limits_' . sanitize_key($wildart_name);
            delete_option($limits_key);
        }
        
        return true;
    }

    /**
     * Save wildart categories
     *
     * Unlike save_categories(): no exists() check (throws on an empty name instead) and always returns true.
     */
    public function save_categories_unchecked($wildart, $categories) {
        $wildart = sanitize_text_field($wildart);
        
        if (empty($wildart)) {
            throw new Exception(__('Wildart ist erforderlich.', 'abschussplan-hgmh'));
        }
        
        // Sanitize categories
        $sanitized_categories = array();
        foreach ($categories as $category) {
            $category = sanitize_text_field(trim($category));
            if (!empty($category)) {
                $sanitized_categories[] = $category;
            }
        }
        
        // Save categories to wildart-specific option
        $categories_key = 'ahgmh_categories_' . sanitize_key($wildart);
        update_option($categories_key, $sanitized_categories);
        
        return true;
    }

    /**
     * Save wildart meldegruppen
     *
     * Unlike save_meldegruppen(): writes rows to the hgmh_meldegruppen_config table, not to the ahgmh_wildart_meldegruppen option.
     */
    public function save_meldegruppen_to_config_table($wildart, $meldegruppen) {
        $wpdb = $this->wpdb;
        
        $wildart = sanitize_text_field($wildart);
        
        if (empty($wildart)) {
            throw new Exception(__('Wildart ist erforderlich.', 'abschussplan-hgmh'));
        }
        
        // Sanitize meldegruppen
        $sanitized_meldegruppen = array();
        foreach ($meldegruppen as $meldegruppe) {
            $meldegruppe = sanitize_text_field(trim($meldegruppe));
            if (!empty($meldegruppe)) {
                $sanitized_meldegruppen[] = $meldegruppe;
            }
        }
        
        $meldegruppen_config_table = $wpdb->prefix . 'hgmh_meldegruppen_config';
        
        // Clear existing meldegruppen for this wildart
        $wpdb->delete(
            $meldegruppen_config_table,
            array('wildart' => $wildart),
            array('%s')
        );
        
        // Insert new meldegruppen
        foreach ($sanitized_meldegruppen as $meldegruppe) {
            $wpdb->insert(
                $meldegruppen_config_table,
                array(
                    'wildart' => $wildart,
                    'meldegruppe' => $meldegruppe,
                    'active' => 1,
                    'created_at' => current_time('mysql')
                ),
                array('%s', '%s', '%d', '%s')
            );
        }
        
        return true;
    }

    /**
     * Get overview statistics for a wildart
     */
    public function get_overview_stats($wildart) {
        $wpdb = $this->wpdb;
        
        $wildart = sanitize_text_field($wildart);
        $categories = get_option('ahgmh_categories_' . sanitize_key($wildart), array());
        
        $limits_repo = new AHGMH_Limits_Repository();
        $total_limit = 0;
        $total_current = 0;
        
        foreach ($categories as $category) {
            // Get default limits for this species
            $limits = $limits_repo->get_meldegruppen_limits($wildart, null);
            $limit = isset($limits[$category]) ? intval($limits[$category]) : 0;
            
            // Count submissions for this species and category
            $current = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(*) 
                FROM {$this->submissions_table} 
                WHERE game_species = %s AND field2 = %s
            ", $wildart, $category));
            
            $total_limit += $limit;
            $total_current += intval($current);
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
     * Check if wildart has any submissions
     *
     * @param string $wildart Wildart name
     * @return bool True if submissions exist, false otherwise
     */
    public function has_submissions($wildart) {
        $wpdb = $this->wpdb;

        $wildart = sanitize_text_field($wildart);

        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $this->submissions_table WHERE game_species = %s",
            $wildart
        );

        $count = $wpdb->get_var($query);

        return (int) $count > 0;
    }

    /**
     * Initialize wildart-specific meldegruppen configuration
     */
    private function initialize_meldegruppen_config($wildart) {
        $wpdb = $this->wpdb;
        
        $meldegruppen_config_table = $wpdb->prefix . 'hgmh_meldegruppen_config';
        
        // Check if configuration already exists
        $existing = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) FROM $meldegruppen_config_table WHERE wildart = %s
        ", $wildart));
        
        if ($existing == 0) {
            // Initialize with empty configuration - user will add meldegruppen later
            // This ensures the wildart exists in the system even without meldegruppen
            $this->save_meldegruppen_to_config_table($wildart, array());
        }
        
        return true;
    }
}
