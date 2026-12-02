<?php
/**
 * Limits Repository Class
 * Data access layer for hunting limits (meldegruppen limits, hegegemeinschaft totals, limit modes).
 * Moved verbatim from AHGMH_Database_Handler.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Repository for limit configuration and lookup
 */
final class AHGMH_Limits_Repository {

    /**
     * @var wpdb
     */
    private $wpdb;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Check if meldegruppe has custom limits for a species
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name
     * @return bool
     */
    public function meldegruppe_has_custom_limits($species, $meldegruppe) {
        $wpdb = $this->wpdb;
        
        $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        
        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $limits_table 
             WHERE species = %s AND meldegruppe = %s AND has_custom_limits = 1",
            $species,
            $meldegruppe
        );
        
        return (int) $wpdb->get_var($query) > 0;
    }

    /**
     * Get limits for specific meldegruppe and species
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name (NULL for species defaults)
     * @return array Array of category => limit
     */
    public function get_meldegruppen_limits($species, $meldegruppe = null) {
        $wpdb = $this->wpdb;
        
        $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        
        if ($meldegruppe === null) {
            // Get species default limits (for meldegruppen without custom limits)
            $query = $wpdb->prepare(
                "SELECT category, max_count FROM $limits_table 
                 WHERE species = %s AND meldegruppe IS NULL",
                $species
            );
        } else {
            // Get meldegruppe-specific limits
            $query = $wpdb->prepare(
                "SELECT category, max_count FROM $limits_table 
                 WHERE species = %s AND meldegruppe = %s",
                $species,
                $meldegruppe
            );
        }
        
        $results = $wpdb->get_results($query, ARRAY_A);
        
        $limits = array();
        foreach ($results as $result) {
            $limits[$result['category']] = (int) $result['max_count'];
        }
        
        return $limits;
    }

    /**
     * Get allow exceeding settings for specific meldegruppe and species
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name (NULL for species defaults)
     * @return array Array of category => allow_exceeding
     */
    public function get_meldegruppen_allow_exceeding($species, $meldegruppe = null) {
        $wpdb = $this->wpdb;
        
        $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        
        if ($meldegruppe === null) {
            // Get species default settings
            $query = $wpdb->prepare(
                "SELECT category, allow_exceeding FROM $limits_table 
                 WHERE species = %s AND meldegruppe IS NULL",
                $species
            );
        } else {
            // Get meldegruppe-specific settings
            $query = $wpdb->prepare(
                "SELECT category, allow_exceeding FROM $limits_table 
                 WHERE species = %s AND meldegruppe = %s",
                $species,
                $meldegruppe
            );
        }
        
        $results = $wpdb->get_results($query, ARRAY_A);
        
        $settings = array();
        foreach ($results as $result) {
            $settings[$result['category']] = (bool) $result['allow_exceeding'];
        }
        
        return $settings;
    }

    /**
     * Save limits configuration for meldegruppe
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name (NULL for species defaults)
     * @param array $limits Array of category => limit
     * @param array $allow_exceeding Array of category => allow_exceeding
     * @param bool $has_custom_limits Whether this meldegruppe uses custom limits
     */
    public function save_meldegruppen_limits($species, $meldegruppe, $limits, $allow_exceeding = array(), $has_custom_limits = true) {
        $wpdb = $this->wpdb;
        
        $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        
        // First, delete existing limits for this species/meldegruppe combination
        if ($meldegruppe === null) {
            $wpdb->delete($limits_table, array('species' => $species, 'meldegruppe' => null), array('%s', '%s'));
        } else {
            $wpdb->delete($limits_table, array('species' => $species, 'meldegruppe' => $meldegruppe), array('%s', '%s'));
        }
        
        // Insert new limits
        foreach ($limits as $category => $limit) {
            $allow_exceed = isset($allow_exceeding[$category]) ? (bool) $allow_exceeding[$category] : false;
            
            $wpdb->insert(
                $limits_table,
                array(
                    'species' => $species,
                    'meldegruppe' => $meldegruppe,
                    'category' => $category,
                    'max_count' => (int) $limit,
                    'allow_exceeding' => $allow_exceed ? 1 : 0,
                    'has_custom_limits' => $has_custom_limits ? 1 : 0
                ),
                array('%s', '%s', '%s', '%d', '%d', '%d')
            );
        }
    }

    /**
     * Toggle custom limits setting for a meldegruppe
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name
     * @param bool $has_custom_limits Whether meldegruppe should use custom limits
     */
    public function toggle_meldegruppe_custom_limits($species, $meldegruppe, $has_custom_limits) {
        $wpdb = $this->wpdb;
        
        $limits_table = $wpdb->prefix . 'hgmh_meldegruppen_limits';
        
        if (!$has_custom_limits) {
            // Delete custom limits, meldegruppe will fall back to species defaults
            $wpdb->delete(
                $limits_table,
                array('species' => $species, 'meldegruppe' => $meldegruppe),
                array('%s', '%s')
            );
        } else {
            // Initialize with species default limits if they exist
            $default_limits = $this->get_meldegruppen_limits($species, null);
            $default_exceeding = $this->get_meldegruppen_allow_exceeding($species, null);
            
            if (!empty($default_limits)) {
                $this->save_meldegruppen_limits($species, $meldegruppe, $default_limits, $default_exceeding, true);
            }
        }
    }

    /**
     * Get applicable limits for a specific species/meldegruppe/category combination
     * Falls back to species defaults if meldegruppe doesn't have custom limits
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name
     * @param string $category Category name
     * @return array Array with 'limit' and 'allow_exceeding' keys
     */
    public function get_applicable_limits($species, $meldegruppe, $category) {
        // Check if meldegruppe has custom limits
        if ($this->meldegruppe_has_custom_limits($species, $meldegruppe)) {
            $meldegruppe_limits = $this->get_meldegruppen_limits($species, $meldegruppe);
            $meldegruppe_exceeding = $this->get_meldegruppen_allow_exceeding($species, $meldegruppe);
            
            if (isset($meldegruppe_limits[$category])) {
                return array(
                    'limit' => $meldegruppe_limits[$category],
                    'allow_exceeding' => isset($meldegruppe_exceeding[$category]) ? $meldegruppe_exceeding[$category] : false
                );
            }
        }
        
        // Fall back to species defaults
        $default_limits = $this->get_meldegruppen_limits($species, null);
        $default_exceeding = $this->get_meldegruppen_allow_exceeding($species, null);
        
        return array(
            'limit' => isset($default_limits[$category]) ? $default_limits[$category] : 0,
            'allow_exceeding' => isset($default_exceeding[$category]) ? $default_exceeding[$category] : false
        );
    }

    /**
     * Get applicable limit for species/meldegruppe/category combination
     * Implements fallback logic: meldegruppe-specific > hegegemeinschaft total > old system
     *
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name (can be null for total limits)
     * @param string $category Category name
     * @return int
     */
    public function get_applicable_limit($species, $meldegruppe, $category) {
        $wpdb = $this->wpdb;

        if (!empty($meldegruppe)) {
            // Try to get meldegruppe-specific limit from config table
            $meldegruppen_config_table = $wpdb->prefix . 'hgmh_meldegruppen_config';
            $limit_value = $wpdb->get_var($wpdb->prepare("
                SELECT limit_value FROM $meldegruppen_config_table
                WHERE wildart = %s AND meldegruppe = %s AND kategorie = %s
                  AND limit_value IS NOT NULL AND limit_mode = 'meldegruppen_specific'
            ", sanitize_text_field($species), sanitize_text_field($meldegruppe), sanitize_text_field($category)));

            if ($limit_value !== null) {
                return intval($limit_value);
            }
        }

        // Fallback to hegegemeinschaft total limit
        $hegegemeinschaft_limit = $this->get_hegegemeinschaft_limit($species, $category);
        if ($hegegemeinschaft_limit > 0) {
            return $hegegemeinschaft_limit;
        }

        // Final fallback to old WordPress options system
        $limits_key = 'abschuss_category_limits_' . sanitize_key($species);
        $species_limits = get_option($limits_key, array());
        return isset($species_limits[$category]) ? intval($species_limits[$category]) : 0;
    }

    /**
     * Save meldegruppen-specific limit
     * 
     * @param string $wildart Wildart name
     * @param string $meldegruppe Meldegruppe name
     * @param string $kategorie Category name
     * @param int $limit Limit value
     * @return bool|int
     */
    public function save_meldegruppen_limit($wildart, $meldegruppe, $kategorie, $limit) {
        $wpdb = $this->wpdb;
        
        $meldegruppen_config_table = $wpdb->prefix . 'hgmh_meldegruppen_config';
        
        // Check if entry exists
        $existing_id = $wpdb->get_var($wpdb->prepare("
            SELECT id FROM $meldegruppen_config_table 
            WHERE wildart = %s AND meldegruppe = %s AND kategorie = %s
        ", sanitize_text_field($wildart), sanitize_text_field($meldegruppe), sanitize_text_field($kategorie)));
        
        $data = array(
            'wildart' => sanitize_text_field($wildart),
            'meldegruppe' => sanitize_text_field($meldegruppe),
            'kategorie' => sanitize_text_field($kategorie),
            'limit_value' => intval($limit),
            'limit_mode' => 'meldegruppen_specific'
        );
        
        if ($existing_id) {
            // Update existing
            return $wpdb->update(
                $meldegruppen_config_table,
                $data,
                array('id' => $existing_id),
                array('%s', '%s', '%s', '%d', '%s'),
                array('%d')
            );
        } else {
            // Insert new
            $data['active'] = 1;
            $data['created_at'] = current_time('mysql');
            return $wpdb->insert(
                $meldegruppen_config_table,
                $data,
                array('%s', '%s', '%s', '%d', '%s', '%d', '%s')
            );
        }
    }

    /**
     * Save hegegemeinschaft total limit
     * 
     * @param string $wildart Wildart name
     * @param string $kategorie Category name
     * @param int $limit Limit value
     * @return bool
     */
    public function save_hegegemeinschaft_limit($wildart, $kategorie, $limit) {
        $wildart = sanitize_text_field($wildart);
        $kategorie = sanitize_text_field($kategorie);
        $limit = intval($limit);
        
        $option_key = "ahgmh_hegegemeinschaft_limit_" . sanitize_key($wildart) . "_" . sanitize_key($kategorie);
        return update_option($option_key, $limit);
    }

    /**
     * Get hegegemeinschaft total limit
     * 
     * @param string $wildart Wildart name
     * @param string $kategorie Category name
     * @return int
     */
    public function get_hegegemeinschaft_limit($wildart, $kategorie) {
        $wildart = sanitize_text_field($wildart);
        $kategorie = sanitize_text_field($kategorie);
        
        $option_key = "ahgmh_hegegemeinschaft_limit_" . sanitize_key($wildart) . "_" . sanitize_key($kategorie);
        return intval(get_option($option_key, 0));
    }

    /**
     * Get wildart limit mode
     * 
     * @param string $wildart Wildart name
     * @return string 'meldegruppen_specific' or 'hegegemeinschaft_total'
     */
    public function get_wildart_limit_mode($wildart) {
        $wildart = sanitize_text_field($wildart);
        return get_option("ahgmh_limit_mode_" . sanitize_key($wildart), 'meldegruppen_specific');
    }

    /**
     * Set wildart limit mode
     * 
     * @param string $wildart Wildart name
     * @param string $mode 'meldegruppen_specific' or 'hegegemeinschaft_total'
     * @return bool
     */
    public function set_wildart_limit_mode($wildart, $mode) {
        $wildart = sanitize_text_field($wildart);
        $mode = sanitize_text_field($mode);
        
        if (!in_array($mode, array('meldegruppen_specific', 'hegegemeinschaft_total'))) {
            $mode = 'hegegemeinschaft_total'; // Default fallback
        }
        
        return update_option("ahgmh_limit_mode_" . sanitize_key($wildart), $mode);
    }
}
