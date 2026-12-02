<?php
/**
 * Limits View - Renders the limits configuration of a wildart
 *
 * SOLL/IST limits matrix (Meldegruppen-specific or Hegegemeinschaft total).
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Limits_View {

    /**
     * Render limits configuration for wildart
     */
    public function render($wildart, $categories, $meldegruppen) {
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
        $submission_repo = new HGMH_Submission_Repository();
        $ist_values = array();
        
        try {
            foreach ($meldegruppen as $meldegruppe) {
                foreach ($categories as $category) {
                    if (method_exists($submission_repo, 'count_submissions_by_species_category_meldegruppe')) {
                        $ist_values[$meldegruppe][$category] = $submission_repo->count_submissions_by_species_category_meldegruppe($wildart, $category, $meldegruppe);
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
                             AND s.status IN ('" . implode("','", HGMH_Submission_Repository::COUNTED_STATUSES) . "')",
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
}
