<?php
/**
 * Summary Service Class
 * IST/SOLL summary data (categories, limits, counts, allow_exceeding) for the public summary
 * table and the REST summary route, plus the limit status badge.
 * Moved from AHGMH_Database_Handler (Phase D); counts come from HGMH_Submission_Repository.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Builds the public summary data
 */
final class AHGMH_Summary_Service {

    /**
     * @var HGMH_Submission_Repository
     */
    private $submissions;

    /**
     * Constructor
     */
    public function __construct() {
        $this->submissions = new HGMH_Submission_Repository();
    }

    /**
     * Get public summary data based on parameter combination
     * 
     * @param string $species Optional species filter
     * @param string $meldegruppe Optional meldegruppe filter
     * @return array Summary data with categories, limits, counts, allow_exceeding
     */
    public function get_public_summary_data($species = '', $meldegruppe = '') {
        $available_species = get_option('ahgmh_species', array('Rotwild', 'Damwild'));
        
        // Initialize data structure
        $summary_data = array(
            'categories' => array(),
            'limits' => array(),
            'counts' => array(),
            'allow_exceeding' => array()
        );
        
        if (empty($species) && empty($meldegruppe)) {
            // Case 1: Show Hegegemeinschafts-Gesamt-Statistiken (all species and meldegruppen)
            $summary_data = $this->get_total_summary_data($available_species);
            
        } elseif (!empty($species) && empty($meldegruppe)) {
            // Case 2: Show specific species, all meldegruppen for this species
            $summary_data = $this->get_species_summary_data($species);
            
        } elseif (empty($species) && !empty($meldegruppe)) {
            // Case 3: Show specific meldegruppe (treated as jagdbezirk), all species for this meldegruppe
            $summary_data = $this->get_meldegruppe_summary_data($meldegruppe, $available_species);
            
        } else {
            // Case 4: Show specific species + meldegruppe (treated as jagdbezirk) combination
            $summary_data = $this->get_specific_summary_data($species, $meldegruppe);
        }
        
        return $summary_data;
    }

    /**
     * Get the limit mode for a specific species
     *
     * @param string $species Species name
     * @return string 'meldegruppen_specific' or 'hegegemeinschaft_total'
     */
    private function get_limit_mode($species) {
        $limit_modes = get_option('ahgmh_limit_modes', array());
        $original_mode = isset($limit_modes[$species]) ? $limit_modes[$species] : null; // NULL = never explicitly set
        
        // Migration: Convert old 'jagdbezirk_specific' back to 'meldegruppen_specific' for compatibility
        if ($original_mode === 'jagdbezirk_specific') {
            $limit_modes[$species] = 'meldegruppen_specific';
            update_option('ahgmh_limit_modes', $limit_modes);
            return 'meldegruppen_specific';
        } else if ($original_mode === null) {
            // Never explicitly set - intelligent detection based on data structure
            $all_limits = get_option('ahgmh_wildart_limits', array());
            $species_data = isset($all_limits[$species]) ? $all_limits[$species] : array();
            
            // Admin structure is always: species -> meldegruppe -> category -> value
            // So we always have meldegruppen_specific structure now
            // Default to meldegruppen_specific for new admin system
            return 'meldegruppen_specific';
        }
        
        return $original_mode;
    }

    /**
     * Get total summary data for all species and meldegruppen
     * 
     * @param array $species_list Available species
     * @return array Summary data
     */
    private function get_total_summary_data($species_list) {
        $all_categories = array();
        $combined_limits = array();
        $combined_counts = array();
        $combined_allow_exceeding = array();
        
        foreach ($species_list as $species) {
            $categories_key = 'ahgmh_categories_' . sanitize_key($species);
            $species_categories = get_option($categories_key, array());
            
            foreach ($species_categories as $category) {
                if (!in_array($category, $all_categories)) {
                    $all_categories[] = $category;
                }
                
                // Get the limit mode for this species
                $limit_mode = $this->get_limit_mode($species);
                
                // Get limits from new admin system  
                $all_limits = get_option('ahgmh_wildart_limits', array());
                $species_limits = isset($all_limits[$species]) ? $all_limits[$species] : array();
                
                if ($limit_mode === 'hegegemeinschaft_total') {
                    // Mode 1: Use Hegegemeinschaft total limits - sum all meldegruppen for this category
                    $limit_value = 0;
                    foreach ($species_limits as $meldegruppe => $categories) {
                        if (is_array($categories) && isset($categories[$category])) {
                            $limit_value += (int) $categories[$category];
                        }
                    }
                } else {
                    // Mode 2: Jagdbezirk-spezifische Limits - sum all meldegruppe-specific limits
                    $limit_value = 0;
                    foreach ($species_limits as $meldegruppe => $categories) {
                        if (is_array($categories) && isset($categories[$category])) {
                            $limit_value += (int) $categories[$category];
                        }
                    }
                }
                
                // Accumulate limits
                if (!isset($combined_limits[$category])) {
                    $combined_limits[$category] = 0;
                }
                $combined_limits[$category] += $limit_value;
                
                // Get counts for this species/category (COUNTED_STATUSES: approved + verified pending)
                $category_counts = $this->submissions->get_category_counts($species);
                $count_value = isset($category_counts[$category]) ? (int) $category_counts[$category] : 0;
                
                // Accumulate counts
                if (!isset($combined_counts[$category])) {
                    $combined_counts[$category] = 0;
                }
                $combined_counts[$category] += $count_value;
                
                // Get allow_exceeding (use OR logic - if any species allows, show as allowed)
                $exceeding_key = 'abschuss_category_allow_exceeding_' . sanitize_key($species);
                $species_exceeding = get_option($exceeding_key, array());
                $exceeding_value = isset($species_exceeding[$category]) ? (bool) $species_exceeding[$category] : false;
                
                if (!isset($combined_allow_exceeding[$category])) {
                    $combined_allow_exceeding[$category] = false;
                }
                $combined_allow_exceeding[$category] = $combined_allow_exceeding[$category] || $exceeding_value;
            }
        }
        
        return array(
            'categories' => $all_categories,
            'limits' => $combined_limits,
            'counts' => $combined_counts,
            'allow_exceeding' => $combined_allow_exceeding
        );
    }

    /**
     * Get summary data for specific species (all meldegruppen)
     * 
     * @param string $species Species name
     * @return array Summary data
     */
    private function get_species_summary_data($species) {
        $categories_key = 'ahgmh_categories_' . sanitize_key($species);
        $categories = get_option($categories_key, array());
        
        // Get limits from new admin system  
        $limits = array();
        $all_limits = get_option('ahgmh_wildart_limits', array());
        $species_limits = isset($all_limits[$species]) ? $all_limits[$species] : array();
        
        foreach ($categories as $category) {
            $limit_mode = $this->get_limit_mode($species);
            
            // Calculate limit based on admin storage structure
            $limit_value = 0;
            foreach ($species_limits as $meldegruppe => $categories_data) {
                if (is_array($categories_data) && isset($categories_data[$category])) {
                    $limit_value += (int) $categories_data[$category];
                }
            }
            
            $limits[$category] = $limit_value;
        }
        
        // Get allow_exceeding from new admin system (fallback to old system)
        $allow_exceeding = array();
        foreach ($categories as $category) {
            // Try new system first
            if (isset($species_limits[$category . '_allow_exceeding'])) {
                $allow_exceeding[$category] = (bool) $species_limits[$category . '_allow_exceeding'];
            } else {
                // Fallback to old system
                $exceeding_key = 'abschuss_category_allow_exceeding_' . sanitize_key($species);
                $old_exceeding = get_option($exceeding_key, array());
                $allow_exceeding[$category] = isset($old_exceeding[$category]) ? (bool) $old_exceeding[$category] : false;
            }
        }
        
        // Count approved + verified pending submissions (COUNTED_STATUSES)
        $counts = $this->submissions->get_category_counts($species);

        return array(
            'categories' => $categories,
            'limits' => $limits,
            'counts' => $counts,
            'allow_exceeding' => $allow_exceeding
        );
    }

    /**
     * Get summary data for specific meldegruppe (treated as jagdbezirk - all species)
     * 
     * @param string $meldegruppe Meldegruppe name (treated as jagdbezirk internally)
     * @param array $species_list Available species
     * @return array Summary data
     */
    private function get_meldegruppe_summary_data($meldegruppe, $species_list) {
        $all_categories = array();
        $combined_limits = array();
        $combined_counts = array();
        $combined_allow_exceeding = array();
        
        foreach ($species_list as $species) {
            $categories_key = 'ahgmh_categories_' . sanitize_key($species);
            $species_categories = get_option($categories_key, array());
            
            // Get the limit mode for this species
            $limit_mode = $this->get_limit_mode($species);
            
            foreach ($species_categories as $category) {
                if (!in_array($category, $all_categories)) {
                    $all_categories[] = $category;
                }
                
                // Get limits from new admin system
                $all_limits = get_option('ahgmh_wildart_limits', array());
                $species_limits = isset($all_limits[$species]) ? $all_limits[$species] : array();
                
                // Determine limits based on mode
                $limit_value = 0;
                if ($limit_mode === 'hegegemeinschaft_total') {
                    // Mode 1: Gesamt-Hegegemeinschaft Limits
                    // Jagdbezirk-gefilterte Tabellen zeigen KEINE Limits (= 0)
                    $limit_value = 0;
                } else {
                    // Mode 2: Jagdbezirk-spezifische Limits  
                    // Zeige spezifische Limits für diese Meldegruppe
                    if (isset($species_limits[$meldegruppe]) && is_array($species_limits[$meldegruppe])) {
                        $limit_value = isset($species_limits[$meldegruppe][$category]) ? (int) $species_limits[$meldegruppe][$category] : 0;
                    }
                }
                
                // For jagdbezirk view, we don't accumulate limits across species
                if (!isset($combined_limits[$category])) {
                    $combined_limits[$category] = $limit_value;
                }
                
                // Get counts for this species/category/meldegruppe (COUNTED_STATUSES, direct filtering as jagdbezirk)
                $category_counts = $this->submissions->get_category_counts($species, '', $meldegruppe);
                $count_value = isset($category_counts[$category]) ? (int) $category_counts[$category] : 0;
                
                // Accumulate counts across species for this jagdbezirk
                if (!isset($combined_counts[$category])) {
                    $combined_counts[$category] = 0;
                }
                $combined_counts[$category] += $count_value;
                
                // Get allow_exceeding
                $exceeding_key = 'abschuss_category_allow_exceeding_' . sanitize_key($species);
                $species_exceeding = get_option($exceeding_key, array());
                $exceeding_value = isset($species_exceeding[$category]) ? (bool) $species_exceeding[$category] : false;
                
                if (!isset($combined_allow_exceeding[$category])) {
                    $combined_allow_exceeding[$category] = false;
                }
                $combined_allow_exceeding[$category] = $combined_allow_exceeding[$category] || $exceeding_value;
            }
        }
        
        return array(
            'categories' => $all_categories,
            'limits' => $combined_limits,
            'counts' => $combined_counts,
            'allow_exceeding' => $combined_allow_exceeding
        );
    }

    /**
     * Get summary data for specific species + meldegruppe combination
     * 
     * @param string $species Species name
     * @param string $meldegruppe Meldegruppe name (treated as jagdbezirk internally)
     * @return array Summary data
     */
    private function get_specific_summary_data($species, $meldegruppe) {
        $categories_key = 'ahgmh_categories_' . sanitize_key($species);
        $categories = get_option($categories_key, array());
        
        // Get the limit mode for this species
        $limit_mode = $this->get_limit_mode($species);
        
        // Get limits from new admin system
        $all_limits = get_option('ahgmh_wildart_limits', array());
        $species_limits = isset($all_limits[$species]) ? $all_limits[$species] : array();
        
        // Determine limits based on mode
        $limits = array();
        foreach ($categories as $category) {
            if ($limit_mode === 'hegegemeinschaft_total') {
                // Mode 1: Gesamt-Hegegemeinschaft Limits
                // Species + Jagdbezirk combination zeigt KEINE Limits
                $limits[$category] = 0;
            } else {
                // Mode 2: Jagdbezirk-spezifische Limits  
                // Zeige spezifische Limits für diese Meldegruppe
                $limit_value = 0;
                if (isset($species_limits[$meldegruppe]) && is_array($species_limits[$meldegruppe])) {
                    $limit_value = isset($species_limits[$meldegruppe][$category]) ? (int) $species_limits[$meldegruppe][$category] : 0;
                }
                $limits[$category] = $limit_value;
            }
        }
        
        $exceeding_key = 'abschuss_category_allow_exceeding_' . sanitize_key($species);
        $allow_exceeding = get_option($exceeding_key, array());
        
        // Get counts for specific species + meldegruppe (COUNTED_STATUSES, direct filtering as jagdbezirk)
        $counts = $this->submissions->get_category_counts($species, '', $meldegruppe);

        return array(
            'categories' => $categories,
            'limits' => $limits,
            'counts' => $counts,
            'allow_exceeding' => $allow_exceeding
        );
    }

    /**
     * Get status badge for limit comparison
     * 
     * @param int $ist Current count
     * @param int $soll Target limit
     * @return string HTML status badge
     */
    public function get_status_badge($ist, $soll) {
        if ($soll <= 0) {
            return '<span class="status-badge status-na">⚪ N/A</span>';
        }
        
        $percentage = round(($ist / $soll) * 100);
        
        if ($percentage < 80) {
            return '<span class="status-badge status-low">🟢 ' . $percentage . '%</span>';
        } elseif ($percentage < 95) {
            return '<span class="status-badge status-medium">🟡 ' . $percentage . '%</span>';
        } elseif ($percentage <= 110) {
            return '<span class="status-badge status-high">🔴 ' . $percentage . '%</span>';
        } else {
            return '<span class="status-badge status-exceeded">🔥 ' . $percentage . '%</span>';
        }
    }
}
