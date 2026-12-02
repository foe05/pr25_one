<?php
/**
 * Dashboard View - Renders dashboard UI components
 *
 * HTML of the main dashboard page and the WordPress dashboard widget.
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Dashboard_View {

    /**
     * @var AHGMH_Dashboard_Service
     */
    private $service;

    public function __construct(AHGMH_Dashboard_Service $service) {
        $this->service = $service;
    }

    /**
     * Render modern dashboard with widgets
     */
    public function render_dashboard() {
        $database = abschussplan_hgmh()->database;
        $stats = $this->service->get_dashboard_stats();
        $plugin_info = $this->service->get_plugin_info();
        ?>
        <div class="wrap ahgmh-admin-modern">
            <h1 class="ahgmh-page-title">
                <span class="dashicons dashicons-chart-pie"></span>
                <?php echo esc_html__('Abschussplan HGMH - Dashboard', 'abschussplan-hgmh'); ?>
                <span class="ahgmh-version-badge">v<?php echo esc_html($plugin_info['version']); ?></span>
            </h1>

            <!-- Top Stats Cards -->
            <div class="ahgmh-dashboard-stats">
                <div class="ahgmh-stat-card">
                    <div class="stat-icon dashicons dashicons-list-view"></div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo esc_html($stats['total_submissions']); ?></div>
                        <div class="stat-label"><?php echo esc_html__('Gesamte Meldungen', 'abschussplan-hgmh'); ?></div>
                    </div>
                </div>

                <div class="ahgmh-stat-card">
                    <div class="stat-icon dashicons dashicons-calendar-alt"></div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo esc_html($stats['submissions_this_month']); ?></div>
                        <div class="stat-label"><?php echo esc_html__('Dieser Monat', 'abschussplan-hgmh'); ?></div>
                        <?php if ($stats['submissions_last_month'] > 0): ?>
                        <div class="stat-details stat-trend <?php echo $stats['month_change'] >= 0 ? 'positive' : 'negative'; ?>">
                            <?php
                            $arrow = $stats['month_change'] >= 0 ? '&#9650;' : '&#9660;';
                            echo $arrow . ' ' . abs($stats['month_change_percent']) . '% ' . esc_html__('ggü. Vormonat', 'abschussplan-hgmh');
                            ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $last_submission = $this->service->get_last_submission_info();
                if ($last_submission): ?>
                <div class="ahgmh-stat-card highlight">
                    <div class="stat-icon dashicons dashicons-calendar-alt"></div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo esc_html($last_submission['wus_number']); ?></div>
                        <div class="stat-label"><?php echo esc_html__('Letzte WUS-Nummer', 'abschussplan-hgmh'); ?></div>
                        <div class="stat-details">
                            <?php echo esc_html($last_submission['species'] . ' - ' . mysql2date('d.m.Y', $last_submission['date'])); ?>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div class="ahgmh-stat-card">
                    <div class="stat-icon dashicons dashicons-calendar-alt"></div>
                    <div class="stat-content">
                        <div class="stat-number">-</div>
                        <div class="stat-label"><?php echo esc_html__('Noch keine Meldungen', 'abschussplan-hgmh'); ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="ahgmh-stat-card">
                    <div class="stat-icon dashicons dashicons-location"></div>
                    <div class="stat-content">
                        <div class="stat-number"><?php echo esc_html($stats['species_count']); ?></div>
                        <div class="stat-label"><?php echo esc_html__('Wildarten', 'abschussplan-hgmh'); ?></div>
                    </div>
                </div>
            </div>

            <!-- This Month Status Panel -->
            <div class="ahgmh-dashboard-row">
                <div class="ahgmh-panel ahgmh-month-status">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-calendar-alt"></span>
                        <?php echo esc_html__('Dieser Monat - Status-Übersicht', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="month-status-grid">
                        <div class="status-item status-pending">
                            <span class="status-icon dashicons dashicons-clock"></span>
                            <span class="status-count"><?php echo esc_html($stats['this_month_by_status']['pending']); ?></span>
                            <span class="status-label"><?php echo esc_html__('Ausstehend', 'abschussplan-hgmh'); ?></span>
                        </div>
                        <div class="status-item status-approved">
                            <span class="status-icon dashicons dashicons-yes-alt"></span>
                            <span class="status-count"><?php echo esc_html($stats['this_month_by_status']['approved']); ?></span>
                            <span class="status-label"><?php echo esc_html__('Genehmigt', 'abschussplan-hgmh'); ?></span>
                        </div>
                        <div class="status-item status-rejected">
                            <span class="status-icon dashicons dashicons-dismiss"></span>
                            <span class="status-count"><?php echo esc_html($stats['this_month_by_status']['rejected']); ?></span>
                            <span class="status-label"><?php echo esc_html__('Abgelehnt', 'abschussplan-hgmh'); ?></span>
                        </div>
                        <div class="status-item status-total">
                            <span class="status-icon dashicons dashicons-chart-bar"></span>
                            <span class="status-count"><?php echo esc_html($stats['this_month_by_status']['total']); ?></span>
                            <span class="status-label"><?php echo esc_html__('Gesamt', 'abschussplan-hgmh'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ahgmh-dashboard-content">
                <!-- Quick Actions Panel -->
                <div class="ahgmh-panel ahgmh-quick-actions">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php echo esc_html__('Schnellaktionen', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="quick-actions-grid">
                        <a href="<?php echo admin_url('admin.php?page=abschussplan-hgmh-data'); ?>" class="quick-action-btn">
                            <span class="dashicons dashicons-list-view"></span>
                            <?php echo esc_html__('Alle Meldungen', 'abschussplan-hgmh'); ?>
                        </a>
                        <button class="quick-action-btn" id="quick-export">
                            <span class="dashicons dashicons-download"></span>
                            <?php echo esc_html__('CSV Export', 'abschussplan-hgmh'); ?>
                        </button>
                        <a href="<?php echo admin_url('admin.php?page=abschussplan-hgmh-settings'); ?>" class="quick-action-btn">
                            <span class="dashicons dashicons-admin-settings"></span>
                            <?php echo esc_html__('Einstellungen', 'abschussplan-hgmh'); ?>
                        </a>
                    </div>
                </div>

                <!-- Species Status Panel -->
                <div class="ahgmh-panel ahgmh-species-status">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-chart-line"></span>
                        <?php echo esc_html__('Status nach Wildart', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="species-status-content">
                        <?php $this->render_species_status($stats['species_status_counts']); ?>
                    </div>
                </div>

                <!-- Species Progress Panel -->
                <div class="ahgmh-panel ahgmh-species-progress">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-chart-area"></span>
                        <?php echo esc_html__('Erfüllungsstand Abschussplan', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="species-progress-content">
                        <?php $this->render_species_progress($stats['species_progress']); ?>
                    </div>
                </div>

                <!-- Recent Activity Panel -->
                <div class="ahgmh-panel ahgmh-recent-activity">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-clock"></span>
                        <?php echo esc_html__('Letzte Aktivitäten', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="recent-activity-content">
                        <?php $this->render_recent_activity($stats['recent_submissions']); ?>
                    </div>
                </div>

                <!-- Shortcode Reference Panel -->
                <div class="ahgmh-panel ahgmh-shortcodes">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-editor-code"></span>
                        <?php echo esc_html__('Shortcode Referenz', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="shortcodes-content">
                        <?php $this->render_shortcode_reference(); ?>
                    </div>
                </div>

                <!-- Plugin Info Panel -->
                <div class="ahgmh-panel ahgmh-plugin-info">
                    <h2 class="panel-title">
                        <span class="dashicons dashicons-info"></span>
                        <?php echo esc_html__('Plugin-Informationen', 'abschussplan-hgmh'); ?>
                    </h2>
                    <div class="plugin-info-content">
                        <?php $this->render_plugin_info($plugin_info); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render species progress bars
     */
    private function render_species_progress($progress_data) {
        foreach ($progress_data as $data) {
            $status_class = 'low';
            if ($data['percentage'] >= 90) {
                $status_class = 'high';
            } elseif ($data['percentage'] >= 70) {
                $status_class = 'medium';
            }
            ?>
            <div class="species-progress-item">
                <div class="species-info">
                    <span class="species-name"><?php echo esc_html($data['species']); ?></span>
                    <span class="species-numbers"><?php echo esc_html($data['current'] . '/' . $data['limit']); ?></span>
                </div>
                <div class="progress-bar-container">
                    <div class="progress-bar">
                        <div class="progress-fill <?php echo esc_attr($status_class); ?>" 
                             style="width: <?php echo esc_attr(min($data['percentage'], 100)); ?>%"></div>
                    </div>
                    <span class="progress-percentage"><?php echo esc_html($data['percentage']); ?>%</span>
                </div>
            </div>
            <?php
        }
    }

    /**
     * Render recent activity
     */
    private function render_recent_activity($recent_submissions) {
        if (empty($recent_submissions)) {
            echo '<p class="no-activity">' . esc_html__('Keine aktuellen Aktivitäten', 'abschussplan-hgmh') . '</p>';
            return;
        }
        
        foreach ($recent_submissions as $submission) {
            $user = get_userdata($submission['user_id']);
            $user_name = $user ? $user->display_name : __('Unbekannter Benutzer', 'abschussplan-hgmh');
            $time_ago = human_time_diff(strtotime((string) $submission['created_at']), current_time('timestamp'));
            ?>
            <div class="activity-item">
                <div class="activity-icon">
                    <span class="dashicons dashicons-plus-alt"></span>
                </div>
                <div class="activity-content">
                    <span class="activity-user"><?php echo esc_html($user_name); ?></span>
                    <span class="activity-action"><?php echo esc_html__('hat eine Meldung hinzugefügt:', 'abschussplan-hgmh'); ?></span>
                    <span class="activity-details"><?php echo esc_html($submission['game_species'] . ' - ' . $submission['field2']); ?></span>
                    <span class="activity-time"><?php echo esc_html(sprintf(__('vor %s', 'abschussplan-hgmh'), $time_ago)); ?></span>
                </div>
            </div>
            <?php
        }
    }

    /**
     * Render species status counts by approval state
     */
    private function render_species_status($species_status_counts) {
        if (empty($species_status_counts)) {
            echo '<p class="no-data">' . esc_html__('Keine Daten vorhanden.', 'abschussplan-hgmh') . '</p>';
            return;
        }

        ?>
        <table class="ahgmh-species-status-table">
            <thead>
                <tr>
                    <th><?php echo esc_html__('Wildart', 'abschussplan-hgmh'); ?></th>
                    <th class="status-col status-pending"><?php echo esc_html__('Ausstehend', 'abschussplan-hgmh'); ?></th>
                    <th class="status-col status-approved"><?php echo esc_html__('Genehmigt', 'abschussplan-hgmh'); ?></th>
                    <th class="status-col status-rejected"><?php echo esc_html__('Abgelehnt', 'abschussplan-hgmh'); ?></th>
                    <th class="status-col status-total"><?php echo esc_html__('Gesamt', 'abschussplan-hgmh'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($species_status_counts as $species => $counts): ?>
                <tr>
                    <td class="species-name"><?php echo esc_html($species); ?></td>
                    <td class="status-count pending"><?php echo esc_html($counts['pending']); ?></td>
                    <td class="status-count approved"><?php echo esc_html($counts['approved']); ?></td>
                    <td class="status-count rejected"><?php echo esc_html($counts['rejected']); ?></td>
                    <td class="status-count total"><?php echo esc_html($counts['total']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render plugin information panel
     */
    private function render_plugin_info($plugin_info) {
        ?>
        <div class="plugin-info-grid">
            <div class="info-section">
                <h3><?php echo esc_html__('Versionen', 'abschussplan-hgmh'); ?></h3>
                <table class="info-table">
                    <tr>
                        <td><?php echo esc_html__('Plugin-Version:', 'abschussplan-hgmh'); ?></td>
                        <td><strong><?php echo esc_html($plugin_info['version']); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php echo esc_html__('Datenbank-Version:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['db_version']); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo esc_html__('WordPress:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['wp_version']); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo esc_html__('PHP:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['php_version']); ?></td>
                    </tr>
                </table>
            </div>

            <div class="info-section">
                <h3><?php echo esc_html__('Anforderungen', 'abschussplan-hgmh'); ?></h3>
                <table class="info-table">
                    <tr>
                        <td><?php echo esc_html__('WordPress mind.:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['requires_wp']); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo esc_html__('Getestet bis:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['tested_up_to']); ?></td>
                    </tr>
                    <tr>
                        <td><?php echo esc_html__('PHP mind.:', 'abschussplan-hgmh'); ?></td>
                        <td><?php echo esc_html($plugin_info['requires_php']); ?></td>
                    </tr>
                </table>
            </div>

            <div class="info-section">
                <h3><?php echo esc_html__('Links', 'abschussplan-hgmh'); ?></h3>
                <div class="github-links">
                    <a href="<?php echo esc_url($plugin_info['github_repo']); ?>" target="_blank" class="github-link">
                        <span class="dashicons dashicons-admin-site-alt3"></span>
                        <?php echo esc_html__('GitHub Repository', 'abschussplan-hgmh'); ?>
                    </a>
                    <a href="<?php echo esc_url($plugin_info['github_issues']); ?>" target="_blank" class="github-link">
                        <span class="dashicons dashicons-warning"></span>
                        <?php echo esc_html__('Fehler melden', 'abschussplan-hgmh'); ?>
                    </a>
                    <a href="<?php echo esc_url($plugin_info['github_repo'] . '#readme'); ?>" target="_blank" class="github-link">
                        <span class="dashicons dashicons-book"></span>
                        <?php echo esc_html__('Dokumentation', 'abschussplan-hgmh'); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render shortcode reference
     */
    private function render_shortcode_reference() {
        $shortcodes = array(
            // Erfassungsformular
            array(
                'code' => '[abschuss_form species="Rotwild"]',
                'description' => __('Erfassungsformular - Zeigt das Abschussformular für eine bestimmte Wildart an (nur für angemeldete Benutzer)', 'abschussplan-hgmh'),
                'attributes' => __('species (Pflicht): Wildart (z.B. Rotwild, Damwild)', 'abschussplan-hgmh'),
                'category' => 'form'
            ),
            // Tabellen mit Moderation
            array(
                'code' => '[abschuss_table species="Rotwild" limit="10"]',
                'description' => __('Meldungstabelle mit Moderation - Zeigt alle Abschussmeldungen in einer Tabelle mit Bearbeitungsmöglichkeiten', 'abschussplan-hgmh'),
                'attributes' => __('species: Wildart filtern | limit: Einträge pro Seite (Standard: 10) | page: Seitennummer', 'abschussplan-hgmh'),
                'category' => 'table'
            ),
            array(
                'code' => '[abschuss_summary_table species="Rotwild"]',
                'description' => __('Zusammenfassungstabelle - Zeigt eine öffentliche Tabelle mit genehmigten Meldungen', 'abschussplan-hgmh'),
                'attributes' => __('species: Wildart filtern | meldegruppe: Jagdbezirk filtern', 'abschussplan-hgmh'),
                'category' => 'table'
            ),
            array(
                'code' => '[ahgmh_submissions]',
                'description' => __('Alternative Meldungstabelle - Legacy-Shortcode für Abschussmeldungen', 'abschussplan-hgmh'),
                'attributes' => __('Keine Parameter erforderlich', 'abschussplan-hgmh'),
                'category' => 'table'
            ),
            // Zusammenfassungen
            array(
                'code' => '[abschuss_summary species="Rotwild"]',
                'description' => __('Wildart-Zusammenfassung - Zeigt Statistiken und Ist/Soll-Vergleich für eine Wildart', 'abschussplan-hgmh'),
                'attributes' => __('species (Pflicht): Wildart für die Zusammenfassung', 'abschussplan-hgmh'),
                'category' => 'summary'
            ),
            array(
                'code' => '[abschuss_summary meldegruppe="Revier_Nord"]',
                'description' => __('Jagdbezirk-Zusammenfassung - Zeigt Statistiken für einen bestimmten Jagdbezirk', 'abschussplan-hgmh'),
                'attributes' => __('meldegruppe: Name des Jagdbezirks (intern als Jagdbezirk behandelt)', 'abschussplan-hgmh'),
                'category' => 'summary'
            ),
            array(
                'code' => '[abschuss_summary species="Rotwild" meldegruppe="Revier_Nord"]',
                'description' => __('Kombinierte Zusammenfassung - Zeigt Daten für Wildart + Jagdbezirk', 'abschussplan-hgmh'),
                'attributes' => __('Beide Filter kombinierbar für detaillierte Auswertung', 'abschussplan-hgmh'),
                'category' => 'summary'
            ),
            // Administration
            array(
                'code' => '[abschuss_limits species="Rotwild"]',
                'description' => __('Limits-Verwaltung - Zeigt und bearbeitet Abschusskontingente (nur für Administratoren)', 'abschussplan-hgmh'),
                'attributes' => __('species (Pflicht): Wildart für die Limits-Konfiguration', 'abschussplan-hgmh'),
                'category' => 'admin'
            ),
            array(
                'code' => '[abschuss_admin]',
                'description' => __('Admin-Bereich - Zeigt die vollständige Admin-Konfiguration auf einer Frontend-Seite', 'abschussplan-hgmh'),
                'attributes' => __('Keine Parameter - nur für Administratoren sichtbar', 'abschussplan-hgmh'),
                'category' => 'admin'
            ),
        );

        // Group by category
        $categories = array(
            'form' => __('Formulare', 'abschussplan-hgmh'),
            'table' => __('Tabellen', 'abschussplan-hgmh'),
            'summary' => __('Zusammenfassungen', 'abschussplan-hgmh'),
            'admin' => __('Administration', 'abschussplan-hgmh')
        );

        foreach ($categories as $cat_key => $cat_label) {
            $cat_shortcodes = array_filter($shortcodes, function($s) use ($cat_key) {
                return isset($s['category']) && $s['category'] === $cat_key;
            });

            if (!empty($cat_shortcodes)) {
                ?>
                <div class="shortcode-category">
                    <h4 class="category-title"><?php echo esc_html($cat_label); ?></h4>
                    <?php foreach ($cat_shortcodes as $shortcode): ?>
                    <div class="shortcode-item">
                        <div class="shortcode-code-wrapper">
                            <code class="shortcode-code"><?php echo esc_html($shortcode['code']); ?></code>
                        </div>
                        <div class="shortcode-info">
                            <span class="shortcode-description"><?php echo esc_html($shortcode['description']); ?></span>
                            <small class="shortcode-attributes"><?php echo esc_html($shortcode['attributes']); ?></small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php
            }
        }
    }

    /**
     * Render WordPress Dashboard Widget
     */
    public function render_dashboard_widget() {
        $stats = $this->service->get_dashboard_stats();
        ?>
        <div class="ahgmh-wp-dashboard-widget">
            <!-- Quick Stats -->
            <div class="ahgmh-wp-stats-grid">
                <div class="ahgmh-wp-stat-item">
                    <span class="dashicons dashicons-list-view ahgmh-wp-stat-icon"></span>
                    <div class="ahgmh-wp-stat-content">
                        <strong><?php echo esc_html($stats['total_submissions']); ?></strong>
                        <span><?php echo esc_html__('Gesamt', 'abschussplan-hgmh'); ?></span>
                    </div>
                </div>
                
                <div class="ahgmh-wp-stat-item">
                    <span class="dashicons dashicons-calendar-alt ahgmh-wp-stat-icon"></span>
                    <div class="ahgmh-wp-stat-content">
                        <strong><?php echo esc_html($stats['submissions_this_month']); ?></strong>
                        <span><?php echo esc_html__('Dieser Monat', 'abschussplan-hgmh'); ?></span>
                    </div>
                </div>
                
                <div class="ahgmh-wp-stat-item">
                    <span class="dashicons dashicons-groups ahgmh-wp-stat-icon"></span>
                    <div class="ahgmh-wp-stat-content">
                        <strong><?php echo esc_html($stats['active_users']); ?></strong>
                        <span><?php echo esc_html__('Aktive Jäger', 'abschussplan-hgmh'); ?></span>
                    </div>
                </div>
                
                <div class="ahgmh-wp-stat-item">
                    <span class="dashicons dashicons-location ahgmh-wp-stat-icon"></span>
                    <div class="ahgmh-wp-stat-content">
                        <strong><?php echo esc_html($stats['species_count']); ?></strong>
                        <span><?php echo esc_html__('Wildarten', 'abschussplan-hgmh'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Species Progress Summary -->
            <div class="ahgmh-wp-progress-section">
                <h4 class="ahgmh-wp-section-title">
                    <span class="dashicons dashicons-chart-line"></span>
                    <?php echo esc_html__('Wildarten Status', 'abschussplan-hgmh'); ?>
                </h4>
                
                <div class="ahgmh-wp-progress-list">
                    <?php 
                    $progress_data = array_slice($stats['species_progress'], 0, 3); // Show top 3
                    foreach ($progress_data as $data) {
                        $status_class = 'low';
                        $status_text = __('Gut', 'abschussplan-hgmh');
                        
                        if ($data['percentage'] >= 90) {
                            $status_class = 'high';
                            $status_text = __('Hoch', 'abschussplan-hgmh');
                        } elseif ($data['percentage'] >= 70) {
                            $status_class = 'medium';
                            $status_text = __('Mittel', 'abschussplan-hgmh');
                        }
                        ?>
                        <div class="ahgmh-wp-progress-item">
                            <div class="ahgmh-wp-progress-info">
                                <span class="species-name"><?php echo esc_html($data['species']); ?></span>
                                <span class="species-count"><?php echo esc_html($data['current'] . '/' . $data['limit']); ?></span>
                            </div>
                            <div class="ahgmh-wp-progress-bar">
                                <div class="progress-fill <?php echo esc_attr($status_class); ?>" 
                                     style="width: <?php echo esc_attr(min($data['percentage'], 100)); ?>%"></div>
                            </div>
                            <span class="ahgmh-wp-status-badge status-<?php echo esc_attr($status_class); ?>">
                                <?php echo esc_html($data['percentage']); ?>%
                            </span>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>

            <!-- Recent Activity -->
            <?php if (!empty($stats['recent_submissions'])) : ?>
            <div class="ahgmh-wp-activity-section">
                <h4 class="ahgmh-wp-section-title">
                    <span class="dashicons dashicons-clock"></span>
                    <?php echo esc_html__('Letzte Aktivitäten', 'abschussplan-hgmh'); ?>
                </h4>
                
                <div class="ahgmh-wp-activity-list">
                    <?php 
                    $recent_items = array_slice($stats['recent_submissions'], 0, 3); // Show 3 most recent
                    foreach ($recent_items as $submission) {
                        $user = get_userdata($submission['user_id']);
                        $user_name = $user ? $user->display_name : __('Unbekannt', 'abschussplan-hgmh');
                        $time_ago = human_time_diff(strtotime((string) $submission['created_at']), current_time('timestamp'));
                        ?>
                        <div class="ahgmh-wp-activity-item">
                            <span class="activity-user"><?php echo esc_html($user_name); ?></span>
                            <span class="activity-details"><?php echo esc_html($submission['game_species'] . ' - ' . $submission['field2']); ?></span>
                            <span class="activity-time"><?php echo esc_html(sprintf(__('vor %s', 'abschussplan-hgmh'), $time_ago)); ?></span>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Quick Actions -->
            <div class="ahgmh-wp-actions">
                <a href="<?php echo admin_url('admin.php?page=abschussplan-hgmh'); ?>" class="button button-primary">
                    <span class="dashicons dashicons-chart-pie"></span>
                    <?php echo esc_html__('Zum Dashboard', 'abschussplan-hgmh'); ?>
                </a>
                
                <a href="<?php echo admin_url('admin.php?page=abschussplan-hgmh-data'); ?>" class="button">
                    <span class="dashicons dashicons-list-view"></span>
                    <?php echo esc_html__('Alle Meldungen', 'abschussplan-hgmh'); ?>
                </a>
                
                <a href="<?php echo admin_url('admin-ajax.php?action=export_abschuss_csv'); ?>" 
                   class="button" target="_blank">
                    <span class="dashicons dashicons-download"></span>
                    <?php echo esc_html__('CSV Export', 'abschussplan-hgmh'); ?>
                </a>
            </div>
        </div>

        <style>
        .ahgmh-wp-dashboard-widget {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        .ahgmh-wp-stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .ahgmh-wp-stat-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px;
            background: #f9f9f9;
            border-radius: 6px;
            border-left: 3px solid #2271b1;
        }

        .ahgmh-wp-stat-icon {
            color: #2271b1;
            font-size: 20px;
            width: 20px;
            height: 20px;
        }

        .ahgmh-wp-stat-content strong {
            display: block;
            font-size: 18px;
            font-weight: 600;
            color: #1d2327;
            line-height: 1;
        }

        .ahgmh-wp-stat-content span {
            font-size: 11px;
            color: #646970;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .ahgmh-wp-section-title {
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 15px 0 10px 0;
            font-size: 13px;
            font-weight: 600;
            color: #1d2327;
            border-bottom: 1px solid #f0f0f1;
            padding-bottom: 5px;
        }

        .ahgmh-wp-section-title .dashicons {
            color: #2271b1;
            font-size: 16px;
            width: 16px;
            height: 16px;
        }

        .ahgmh-wp-progress-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid #f0f0f1;
        }

        .ahgmh-wp-progress-item:last-child {
            border-bottom: none;
        }

        .ahgmh-wp-progress-info {
            display: flex;
            flex-direction: column;
            min-width: 80px;
        }

        .ahgmh-wp-progress-info .species-name {
            font-weight: 600;
            font-size: 12px;
            color: #1d2327;
        }

        .ahgmh-wp-progress-info .species-count {
            font-size: 11px;
            color: #646970;
        }

        .ahgmh-wp-progress-bar {
            flex: 1;
            height: 6px;
            background: #f0f0f1;
            border-radius: 3px;
            overflow: hidden;
        }

        .ahgmh-wp-progress-bar .progress-fill {
            height: 100%;
            transition: width 0.3s ease;
        }

        .ahgmh-wp-progress-bar .progress-fill.low {
            background: #00a32a;
        }

        .ahgmh-wp-progress-bar .progress-fill.medium {
            background: #dba617;
        }

        .ahgmh-wp-progress-bar .progress-fill.high {
            background: #d63638;
        }

        .ahgmh-wp-status-badge {
            font-size: 10px;
            font-weight: 600;
            padding: 2px 6px;
            border-radius: 10px;
            min-width: 35px;
            text-align: center;
        }

        .ahgmh-wp-status-badge.status-low {
            background: #d1e7dd;
            color: #0f5132;
        }

        .ahgmh-wp-status-badge.status-medium {
            background: #fff3cd;
            color: #664d03;
        }

        .ahgmh-wp-status-badge.status-high {
            background: #f8d7da;
            color: #842029;
        }

        .ahgmh-wp-activity-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
            padding: 8px 0;
            border-bottom: 1px solid #f0f0f1;
        }

        .ahgmh-wp-activity-item:last-child {
            border-bottom: none;
        }

        .ahgmh-wp-activity-item .activity-user {
            font-weight: 600;
            font-size: 12px;
            color: #1d2327;
        }

        .ahgmh-wp-activity-item .activity-details {
            font-size: 11px;
            color: #2271b1;
        }

        .ahgmh-wp-activity-item .activity-time {
            font-size: 10px;
            color: #8c8f94;
        }

        .ahgmh-wp-actions {
            display: flex;
            gap: 8px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #f0f0f1;
            flex-wrap: wrap;
        }

        .ahgmh-wp-actions .button {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            font-size: 11px;
            height: auto;
            text-decoration: none;
        }

        .ahgmh-wp-actions .button .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
        }

        /* Responsive adjustments */
        @media (max-width: 782px) {
            .ahgmh-wp-stats-grid {
                grid-template-columns: 1fr;
            }
            
            .ahgmh-wp-actions {
                flex-direction: column;
            }
            
            .ahgmh-wp-actions .button {
                justify-content: center;
            }
        }
        </style>
        <?php
    }

    /**
     * Render dashboard widget configuration (optional)
     */
    public function render_dashboard_widget_config() {
        // Configuration options for the widget
        $show_progress = get_option('ahgmh_dashboard_show_progress', true);
        $show_activity = get_option('ahgmh_dashboard_show_activity', true);
        
        if (isset($_POST['ahgmh_dashboard_config'])) {
            update_option('ahgmh_dashboard_show_progress', isset($_POST['show_progress']));
            update_option('ahgmh_dashboard_show_activity', isset($_POST['show_activity']));
        }
        ?>
        <p>
            <label>
                <input type="checkbox" name="show_progress" <?php checked($show_progress); ?> />
                <?php echo esc_html__('Wildarten-Fortschritt anzeigen', 'abschussplan-hgmh'); ?>
            </label>
        </p>
        <p>
            <label>
                <input type="checkbox" name="show_activity" <?php checked($show_activity); ?> />
                <?php echo esc_html__('Letzte Aktivitäten anzeigen', 'abschussplan-hgmh'); ?>
            </label>
        </p>
        <input type="hidden" name="ahgmh_dashboard_config" value="1" />
        <?php
    }
}
