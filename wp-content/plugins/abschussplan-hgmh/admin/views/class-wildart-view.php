<?php
/**
 * Wildart View - Renders Master-Detail UI
 *
 * Uses WordPress-native postbox and form-table patterns.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Wildart_View {

    /** @var AHGMH_Limits_View */
    private $limits_view;

    public function __construct() {
        $this->limits_view = new AHGMH_Limits_View();
    }

    /**
     * Render Wildarten configuration page (promoted from settings sub-tab)
     */
    public function render_page($active_tab) {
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
     * Render Master-Detail UI for wildart configuration
     *
     * @param array $wildarten List of configured species
     */
    public function render_master_detail_ui($wildarten) {
        ?>
        <div class="ahgmh-wildart-config" style="display: grid; grid-template-columns: 280px 1fr; gap: 20px; margin-top: 20px;">
            <!-- Master Panel (Left Sidebar) -->
            <div class="postbox" style="margin: 0;">
                <div class="postbox-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <h2 class="hndle" style="border: 0;"><?php echo esc_html__('Wildarten', 'abschussplan-hgmh'); ?></h2>
                    <div style="padding-right: 12px;">
                        <button id="add-new-wildart" class="button button-primary button-small">
                            <?php echo esc_html__('+ Neue Wildart', 'abschussplan-hgmh'); ?>
                        </button>
                    </div>
                </div>
                <div class="inside" style="padding: 0;">
                    <div class="wildart-list" id="sortable-wildart-list">
                        <?php if (!empty($wildarten)): ?>
                            <?php foreach ($wildarten as $index => $wildart): ?>
                                <div class="wildart-item <?php echo $index === 0 ? 'active' : ''; ?>"
                                     data-wildart="<?php echo esc_attr($wildart); ?>"
                                     data-order="<?php echo esc_attr($index); ?>"
                                     style="display: flex; align-items: center; gap: 8px; padding: 10px 12px; border-bottom: 1px solid #f0f0f1; cursor: pointer;<?php echo $index === 0 ? ' background: #f0f6fc;' : ''; ?>">
                                    <span class="wildart-drag-handle dashicons dashicons-menu" title="<?php echo esc_attr__('Ziehen zum Sortieren', 'abschussplan-hgmh'); ?>" style="color: #c3c4c7; cursor: move;"></span>
                                    <span class="wildart-name" style="flex: 1; font-weight: 600;"><?php echo esc_html($wildart); ?></span>
                                    <button class="wildart-delete button-link" data-wildart="<?php echo esc_attr($wildart); ?>" title="<?php echo esc_attr__('Loeschen', 'abschussplan-hgmh'); ?>" style="color: #b32d2e; text-decoration: none;">
                                        <span class="dashicons dashicons-trash"></span>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p style="padding: 20px; text-align: center; color: #646970;">
                                <?php echo esc_html__('Noch keine Wildarten konfiguriert.', 'abschussplan-hgmh'); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($wildarten)): ?>
                        <div class="wildart-sort-actions" style="padding: 10px 12px;">
                            <button id="save-wildart-order" class="button button-secondary" style="display: none; width: 100%;">
                                <span class="dashicons dashicons-yes" style="margin-top: 4px;"></span>
                                <?php echo esc_html__('Reihenfolge speichern', 'abschussplan-hgmh'); ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Detail Panel (Right) -->
            <div class="postbox ahgmh-detail-panel" style="margin: 0;">
                <div class="postbox-header">
                    <h2 class="hndle"><?php echo esc_html__('Konfiguration', 'abschussplan-hgmh'); ?></h2>
                </div>
                <div class="inside">
                    <div class="detail-placeholder" style="display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 300px; color: #646970;">
                        <span class="dashicons dashicons-admin-settings" style="font-size: 48px; width: 48px; height: 48px; margin-bottom: 15px;"></span>
                        <p><?php echo esc_html__('Waehlen Sie eine Wildart aus der Liste, um die Konfiguration zu bearbeiten.', 'abschussplan-hgmh'); ?></p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render detail panel for specific wildart
     *
     * @param string $wildart Species name
     * @param array  $config  Species configuration
     * @return string Rendered HTML
     */
    public function render_detail_panel($wildart, $config) {
        ob_start();
        ?>
        <div class="wildart-detail" data-wildart="<?php echo esc_attr($wildart); ?>">
            <h3 style="margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #f0f0f1;">
                <?php echo esc_html($wildart); ?> &mdash; <?php echo esc_html__('Konfiguration', 'abschussplan-hgmh'); ?>
            </h3>

            <!-- Categories Configuration -->
            <div style="margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid #f0f0f1;">
                <h4 style="margin-top: 0;"><?php echo esc_html__('Kategorien', 'abschussplan-hgmh'); ?></h4>
                <p class="description" style="margin-bottom: 10px;">
                    <?php echo esc_html__('Definieren Sie die Unterkategorien fuer diese Wildart (z.B. Geschlecht, Altersklasse).', 'abschussplan-hgmh'); ?>
                </p>
                <div id="categories-list">
                    <?php if (!empty($config['categories'])): ?>
                        <?php foreach ($config['categories'] as $category): ?>
                            <div class="config-item" style="display: flex; gap: 8px; margin-bottom: 8px;">
                                <input type="text" class="category-input regular-text" value="<?php echo esc_attr($category); ?>" data-original="<?php echo esc_attr($category); ?>" />
                                <button type="button" class="button remove-item" data-type="category" data-value="<?php echo esc_attr($category); ?>">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div style="display: flex; gap: 8px; margin-top: 8px;">
                    <input type="text" id="new-category-input" class="regular-text" placeholder="<?php echo esc_attr__('Neue Kategorie...', 'abschussplan-hgmh'); ?>" />
                    <button id="add-category" class="button">+ <?php echo esc_html__('Hinzufuegen', 'abschussplan-hgmh'); ?></button>
                </div>
                <p class="submit" style="margin-bottom: 0;">
                    <button class="button button-primary save-categories" data-wildart="<?php echo esc_attr($wildart); ?>">
                        <?php echo esc_html__('Kategorien speichern', 'abschussplan-hgmh'); ?>
                    </button>
                </p>
            </div>

            <!-- Meldegruppen Configuration -->
            <div style="margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid #f0f0f1;">
                <h4 style="margin-top: 0;"><?php echo esc_html__('Meldegruppen', 'abschussplan-hgmh'); ?></h4>
                <p class="description" style="margin-bottom: 10px;">
                    <?php echo esc_html__('Definieren Sie die Meldegruppen (Reviere/Bereiche) fuer diese Wildart.', 'abschussplan-hgmh'); ?>
                </p>
                <div id="meldegruppen-list">
                    <?php if (!empty($config['meldegruppen'])): ?>
                        <?php foreach ($config['meldegruppen'] as $meldegruppe): ?>
                            <div class="config-item" style="display: flex; gap: 8px; margin-bottom: 8px;">
                                <input type="text" class="meldegruppe-input regular-text" value="<?php echo esc_attr($meldegruppe); ?>" data-original="<?php echo esc_attr($meldegruppe); ?>" />
                                <button type="button" class="button remove-item" data-type="meldegruppe" data-value="<?php echo esc_attr($meldegruppe); ?>">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div style="display: flex; gap: 8px; margin-top: 8px;">
                    <input type="text" id="new-meldegruppe-input" class="regular-text" placeholder="<?php echo esc_attr__('Neue Meldegruppe...', 'abschussplan-hgmh'); ?>" />
                    <button id="add-meldegruppe" class="button">+ <?php echo esc_html__('Hinzufuegen', 'abschussplan-hgmh'); ?></button>
                </div>
                <p class="submit" style="margin-bottom: 0;">
                    <button class="button button-primary save-meldegruppen" data-wildart="<?php echo esc_attr($wildart); ?>">
                        <?php echo esc_html__('Meldegruppen speichern', 'abschussplan-hgmh'); ?>
                    </button>
                </p>
            </div>

            <!-- Meldegruppen-Konfiguration: Obleute & Jagdbezirke -->
            <?php if (!empty($config['meldegruppen'])): ?>
            <div style="margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid #f0f0f1;">
                <h4 style="margin-top: 0;"><?php echo esc_html__('Meldegruppen-Konfiguration', 'abschussplan-hgmh'); ?></h4>
                <p class="description" style="margin-bottom: 12px;">
                    <?php echo esc_html__('Weisen Sie jeder Meldegruppe einen Obmann und Jagdbezirke zu.', 'abschussplan-hgmh'); ?>
                </p>

                <?php foreach ($config['meldegruppen'] as $meldegruppe):
                    // Find the DB ID for this meldegruppe
                    $mg_db_id = 0;
                    foreach ($config['meldegruppen_db'] as $db_row) {
                        if ($db_row['name'] === $meldegruppe) {
                            $mg_db_id = (int) $db_row['id'];
                            break;
                        }
                    }
                    $obmann = $config['obmann_assignments'][$meldegruppe] ?? null;
                ?>
                <div class="meldegruppe-setup-card"
                     data-meldegruppe="<?php echo esc_attr($meldegruppe); ?>"
                     data-meldegruppe-id="<?php echo esc_attr($mg_db_id); ?>"
                     style="border: 1px solid #c3c4c7; border-radius: 4px; padding: 14px 16px; margin-bottom: 14px; background: #fafafa;">

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #e0e0e0;">
                        <strong style="font-size: 14px;"><?php echo esc_html($meldegruppe); ?></strong>
                        <?php if ($mg_db_id === 0): ?>
                            <span style="font-size: 11px; color: #996d01; background: #fff8e5; padding: 2px 8px; border-radius: 3px;">
                                <?php echo esc_html__('Meldegruppen zuerst speichern', 'abschussplan-hgmh'); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- 2a) Obmann -->
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px; flex-wrap: wrap;">
                        <label style="font-weight: 600; min-width: 70px; font-size: 13px;">
                            <?php echo esc_html__('Obmann:', 'abschussplan-hgmh'); ?>
                        </label>
                        <select class="mg-obmann-select"
                                data-wildart="<?php echo esc_attr($wildart); ?>"
                                data-meldegruppe="<?php echo esc_attr($meldegruppe); ?>">
                            <option value="0"><?php echo esc_html__('— kein Obmann —', 'abschussplan-hgmh'); ?></option>
                            <?php foreach ($config['wp_users'] as $user): ?>
                                <option value="<?php echo esc_attr($user['id']); ?>"
                                    <?php selected($obmann['user_id'] ?? 0, $user['id']); ?>>
                                    <?php echo esc_html($user['display_name']); ?> (<?php echo esc_html($user['user_login']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button"
                                class="button mg-save-obmann"
                                data-wildart="<?php echo esc_attr($wildart); ?>"
                                data-meldegruppe="<?php echo esc_attr($meldegruppe); ?>">
                            <?php echo esc_html__('Speichern', 'abschussplan-hgmh'); ?>
                        </button>
                        <?php if ($obmann): ?>
                            <button type="button"
                                    class="button-link mg-remove-obmann"
                                    data-wildart="<?php echo esc_attr($wildart); ?>"
                                    data-user-id="<?php echo esc_attr($obmann['user_id']); ?>"
                                    title="<?php echo esc_attr__('Obmann entfernen', 'abschussplan-hgmh'); ?>"
                                    style="color: #b32d2e;">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <!-- 2b) Jagdbezirke -->
                    <?php if (!empty($config['jagdbezirke'])): ?>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 6px; font-size: 13px;">
                            <?php echo esc_html__('Jagdbezirke:', 'abschussplan-hgmh'); ?>
                        </label>
                        <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
                            <?php foreach ($config['jagdbezirke'] as $jb):
                                $is_checked = $mg_db_id > 0 && in_array($mg_db_id, $jb['meldegruppe_ids'], true);
                            ?>
                                <label style="display: flex; align-items: center; gap: 5px; font-weight: 400; font-size: 13px; cursor: pointer;">
                                    <input type="checkbox"
                                           class="mg-jagdbezirk-cb"
                                           data-jagdbezirk-id="<?php echo esc_attr($jb['id']); ?>"
                                           data-meldegruppe-id="<?php echo esc_attr($mg_db_id); ?>"
                                           <?php checked($is_checked, true); ?> />
                                    <?php echo esc_html($jb['name']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="button"
                                class="button mg-save-jagdbezirke"
                                data-meldegruppe-id="<?php echo esc_attr($mg_db_id); ?>"
                                <?php if ($mg_db_id === 0) echo 'disabled'; ?>>
                            <?php echo esc_html__('Jagdbezirke speichern', 'abschussplan-hgmh'); ?>
                        </button>
                    </div>
                    <?php else: ?>
                        <p style="color: #646970; font-size: 12px; margin: 0;">
                            <?php echo esc_html__('Noch keine Jagdbezirke konfiguriert.', 'abschussplan-hgmh'); ?>
                        </p>
                    <?php endif; ?>

                </div><!-- .meldegruppe-setup-card -->
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Limits Configuration -->
            <div>
                <h4 style="margin-top: 0;"><?php echo esc_html__('Abschuss-Limits', 'abschussplan-hgmh'); ?></h4>
                <p class="description" style="margin-bottom: 10px;">
                    <?php echo esc_html__('Legen Sie fest, wie die Soll-Werte (Kontingente) aufgeteilt werden.', 'abschussplan-hgmh'); ?>
                </p>

                <!-- Limit Mode Selection -->
                <fieldset style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 6px; cursor: pointer;">
                        <input type="radio" name="limit_mode_<?php echo esc_attr($wildart); ?>" value="meldegruppen_specific" class="limit-mode-radio" data-wildart="<?php echo esc_attr($wildart); ?>" <?php checked($config['limit_mode'], 'meldegruppen_specific'); ?>>
                        <strong><?php echo esc_html__('Meldegruppen-spezifische Limits', 'abschussplan-hgmh'); ?></strong>
                        <span style="display: block; margin-left: 24px; color: #646970; font-size: 12px;">
                            <?php echo esc_html__('Jede Meldegruppe erhaelt ein eigenes Kontingent pro Kategorie.', 'abschussplan-hgmh'); ?>
                        </span>
                    </label>
                    <label style="display: block; cursor: pointer;">
                        <input type="radio" name="limit_mode_<?php echo esc_attr($wildart); ?>" value="hegegemeinschaft_total" class="limit-mode-radio" data-wildart="<?php echo esc_attr($wildart); ?>" <?php checked($config['limit_mode'], 'hegegemeinschaft_total'); ?>>
                        <strong><?php echo esc_html__('Hegegemeinschaft-Gesamt-Limits', 'abschussplan-hgmh'); ?></strong>
                        <span style="display: block; margin-left: 24px; color: #646970; font-size: 12px;">
                            <?php echo esc_html__('Ein gemeinsames Kontingent fuer die gesamte Hegegemeinschaft pro Kategorie.', 'abschussplan-hgmh'); ?>
                        </span>
                    </label>
                </fieldset>

                <!-- Limits Table -->
                <div class="limits-configuration">
                    <?php $this->render_limits_table($wildart, $config); ?>
                </div>

                <p class="submit" style="margin-bottom: 0;">
                    <button class="button button-primary save-limits-btn" data-wildart="<?php echo esc_attr($wildart); ?>">
                        <?php echo esc_html__('Limits speichern', 'abschussplan-hgmh'); ?>
                    </button>
                </p>
            </div>
        </div>
        <?php
        // Note: All JavaScript handlers are in admin-modern.js
        return ob_get_clean();
    }

    /**
     * Render limits table
     *
     * @param string $wildart Species name
     * @param array  $config  Species configuration including categories, meldegruppen, limits, limit_mode
     */
    private function render_limits_table($wildart, $config) {
        $categories = $config['categories'] ?? [];
        $meldegruppen = $config['meldegruppen'] ?? [];
        $limits = $config['limits'] ?? [];
        $mode = $config['limit_mode'] ?? 'meldegruppen_specific';

        if (empty($categories)) {
            ?>
            <div class="notice notice-warning inline" style="margin: 0;">
                <p><?php echo esc_html__('Bitte konfigurieren Sie zuerst Kategorien fuer diese Wildart.', 'abschussplan-hgmh'); ?></p>
            </div>
            <?php
            return;
        }

        if (empty($meldegruppen)) {
            ?>
            <div class="notice notice-warning inline" style="margin: 0;">
                <p><?php echo esc_html__('Bitte konfigurieren Sie zuerst Meldegruppen fuer diese Wildart.', 'abschussplan-hgmh'); ?></p>
            </div>
            <?php
            return;
        }

        ?>
        <div class="limits-table-container">
            <?php if ($mode === 'meldegruppen_specific'): ?>
                <!-- Meldegruppen-spezifische Limits Tabelle -->
                <table class="wp-list-table widefat striped limits-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Kategorie', 'abschussplan-hgmh'); ?></th>
                            <?php foreach ($meldegruppen as $meldegruppe): ?>
                                <th style="text-align: center;"><?php echo esc_html($meldegruppe); ?></th>
                            <?php endforeach; ?>
                            <th style="text-align: center;"><?php echo esc_html__('Gesamt', 'abschussplan-hgmh'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <td><strong><?php echo esc_html($category); ?></strong></td>
                                <?php foreach ($meldegruppen as $meldegruppe): ?>
                                    <td style="text-align: center;">
                                        <input type="number"
                                               class="limit-input small-text limit-validation"
                                               data-meldegruppe="<?php echo esc_attr($meldegruppe); ?>"
                                               data-kategorie="<?php echo esc_attr($category); ?>"
                                               value="<?php echo esc_attr($limits[$meldegruppe][$category] ?? '0'); ?>"
                                               min="0"
                                               step="1"
                                               title="<?php echo esc_attr__('Nur positive Zahlen erlaubt', 'abschussplan-hgmh'); ?>" />
                                    </td>
                                <?php endforeach; ?>
                                <td style="text-align: center;">
                                    <span id="gesamt_<?php echo esc_attr(preg_replace('/[^a-z0-9]/', '_', strtolower($category))); ?>" class="gesamt-value" style="font-weight: 600;">
                                        <?php
                                        $gesamt = 0;
                                        foreach ($meldegruppen as $mg) {
                                            $gesamt += intval($limits[$mg][$category] ?? 0);
                                        }
                                        echo esc_html($gesamt);
                                        ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php else: ?>
                <!-- Hegegemeinschaft-Gesamt-Limits Tabelle -->
                <table class="wp-list-table widefat striped limits-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('Kategorie', 'abschussplan-hgmh'); ?></th>
                            <th style="text-align: center;"><?php echo esc_html__('Gesamt-Limit', 'abschussplan-hgmh'); ?></th>
                            <th style="text-align: center;"><?php echo esc_html__('Status', 'abschussplan-hgmh'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <td><strong><?php echo esc_html($category); ?></strong></td>
                                <td style="text-align: center;">
                                    <input type="number"
                                           class="limit-input small-text limit-validation"
                                           data-meldegruppe="gesamt"
                                           data-kategorie="<?php echo esc_attr($category); ?>"
                                           value="<?php echo esc_attr($limits['gesamt'][$category] ?? '0'); ?>"
                                           min="0"
                                           step="1"
                                           title="<?php echo esc_attr__('Nur positive Zahlen erlaubt', 'abschussplan-hgmh'); ?>" />
                                </td>
                                <td style="text-align: center;">
                                    <span style="display: inline-block; background: #00a32a; color: #fff; padding: 3px 10px; border-radius: 3px; font-size: 12px; font-weight: 600;">
                                        <span class="dashicons dashicons-yes-alt" style="font-size: 14px; width: 14px; height: 14px; margin-top: 1px;"></span>
                                        <?php echo esc_html__('Aktiv', 'abschussplan-hgmh'); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
        // Note: All JavaScript handlers are in admin-modern.js
    }
}
