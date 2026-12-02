<?php
/**
 * Settings View
 * Renders the tabs of the Einstellungen page
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Settings_View {

    /**
     * Render database settings tab
     */
    public function render_database_settings() {
        $stats = ( new AHGMH_Dashboard_Service() )->get_dashboard_stats();
        ?>
        <div class="ahgmh-panel">
            <h2><?php echo esc_html__('Datenbank-Verwaltung', 'abschussplan-hgmh'); ?></h2>
            
            <!-- Database Status -->
            <div class="ahgmh-settings-section">
                <h3><?php echo esc_html__('Datenbank-Status', 'abschussplan-hgmh'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Tabellen-Status', 'abschussplan-hgmh'); ?></th>
                        <td>
                            <span class="dashicons dashicons-yes-alt" style="color: green;"></span>
                            <?php echo esc_html__('Datenbanktabellen sind aktiv', 'abschussplan-hgmh'); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Gesamte Datensätze', 'abschussplan-hgmh'); ?></th>
                        <td><?php echo esc_html($stats['total_submissions']); ?> <?php echo esc_html__('Meldungen', 'abschussplan-hgmh'); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Aktive Benutzer', 'abschussplan-hgmh'); ?></th>
                        <td><?php echo esc_html($stats['active_users']); ?> <?php echo esc_html__('Benutzer', 'abschussplan-hgmh'); ?></td>
                    </tr>
                </table>
            </div>

            <!-- Backup Information -->
            <div class="ahgmh-settings-section">
                <h3><?php echo esc_html__('Backup & Export', 'abschussplan-hgmh'); ?></h3>
                <p><?php echo esc_html__('Erstellen Sie regelmäßig Backups Ihrer Daten:', 'abschussplan-hgmh'); ?></p>
                
                <button class="button button-primary ahgmh-export-btn" data-format="csv" data-species="">
                    <span class="dashicons dashicons-download"></span>
                    <?php echo esc_html__('Vollständiges Backup (CSV)', 'abschussplan-hgmh'); ?>
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Render Logging-Einstellungen Tab
     */
    public function render_logging_settings() {
        $api_key = get_option( 'hege_log_api_key', '' );
        ?>
        <div class="ahgmh-panel">
            <h2><?php echo esc_html__( 'Zentrales Logging', 'abschussplan-hgmh' ); ?></h2>

            <div class="ahgmh-settings-section">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="hege_log_api_key"><?php echo esc_html__( 'Logging API-Key', 'abschussplan-hgmh' ); ?></label>
                        </th>
                        <td>
                            <input type="password"
                                   id="hege_log_api_key"
                                   name="hege_log_api_key"
                                   value="<?php echo esc_attr( $api_key ); ?>"
                                   class="regular-text"
                                   autocomplete="off" />
                            <p class="description">
                                <?php echo esc_html__( 'API-Key für das zentrale Nutzungs-Logging. Leer lassen um Logging zu deaktivieren.', 'abschussplan-hgmh' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <p>
                    <button type="button" class="button button-primary" id="ahgmh-save-log-api-key">
                        <?php echo esc_html__( 'Speichern', 'abschussplan-hgmh' ); ?>
                    </button>
                    <span id="ahgmh-log-api-key-status" style="margin-left: 10px;"></span>
                </p>
            </div>
        </div>

        <script>
        jQuery(function($) {
            $('#ahgmh-save-log-api-key').on('click', function() {
                var $btn = $(this);
                var $status = $('#ahgmh-log-api-key-status');
                $btn.prop('disabled', true);
                $status.text('<?php echo esc_js( __( 'Speichert...', 'abschussplan-hgmh' ) ); ?>');

                $.post(ajaxurl, {
                    action: 'ahgmh_save_log_api_key',
                    nonce: '<?php echo wp_create_nonce( 'ahgmh_admin_nonce' ); ?>',
                    api_key: $('#hege_log_api_key').val()
                }, function(response) {
                    $btn.prop('disabled', false);
                    if (response.success) {
                        $status.html('<span style="color:green;">' + response.data + '</span>');
                    } else {
                        $status.html('<span style="color:red;">' + response.data + '</span>');
                    }
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Render Migrations settings tab
     */
    public function render_migrations_tab() {
        // Initialize migration manager
        $migration_manager = new AHGMH_Migration_Manager();
        $current_version = $migration_manager->get_current_version();
        $migrations = $migration_manager->get_available_migrations();
        $latest_version = !empty($migrations) ? max(array_keys($migrations)) : 0;
        $is_up_to_date = ($current_version >= $latest_version);
        ?>
        <div class="ahgmh-settings-panel">
            <h2 class="panel-title">
                <span class="dashicons dashicons-update"></span>
                <?php echo esc_html__('Datenbank-Migrationen', 'abschussplan-hgmh'); ?>
            </h2>
            <p class="panel-description">
                <?php echo esc_html__('Verwalten Sie die Datenbankschema-Versionen und Migrationen.', 'abschussplan-hgmh'); ?>
            </p>

            <!-- Current Status -->
            <div class="ahgmh-migration-status">
                <div class="status-card <?php echo $is_up_to_date ? 'status-success' : 'status-warning'; ?>">
                    <div class="status-icon">
                        <span class="dashicons <?php echo $is_up_to_date ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                    </div>
                    <div class="status-content">
                        <h3><?php echo esc_html__('Aktuelle Schema-Version', 'abschussplan-hgmh'); ?>: <?php echo esc_html($current_version); ?></h3>
                        <p>
                            <?php if ($is_up_to_date): ?>
                                <?php echo esc_html__('Ihre Datenbank ist auf dem neuesten Stand.', 'abschussplan-hgmh'); ?>
                            <?php else: ?>
                                <?php echo sprintf(
                                    esc_html__('Es sind %d ausstehende Migration(en) verfuegbar. Neueste Version: %d', 'abschussplan-hgmh'),
                                    $latest_version - $current_version,
                                    $latest_version
                                ); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Migration Actions -->
            <div class="ahgmh-migration-actions">
                <button type="button" class="button button-primary" id="run-all-migrations" <?php echo $is_up_to_date ? 'disabled' : ''; ?>>
                    <span class="dashicons dashicons-update"></span>
                    <?php echo esc_html__('Alle Migrationen ausfuehren', 'abschussplan-hgmh'); ?>
                </button>
                <button type="button" class="button" id="refresh-migration-status">
                    <span class="dashicons dashicons-image-rotate"></span>
                    <?php echo esc_html__('Status aktualisieren', 'abschussplan-hgmh'); ?>
                </button>
            </div>

            <!-- Migrations List -->
            <div class="ahgmh-migrations-list">
                <h3><?php echo esc_html__('Verfuegbare Migrationen', 'abschussplan-hgmh'); ?></h3>
                <?php if (empty($migrations)): ?>
                    <p class="no-migrations"><?php echo esc_html__('Keine Migrationen gefunden.', 'abschussplan-hgmh'); ?></p>
                <?php else: ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__('Version', 'abschussplan-hgmh'); ?></th>
                                <th><?php echo esc_html__('Name', 'abschussplan-hgmh'); ?></th>
                                <th><?php echo esc_html__('Status', 'abschussplan-hgmh'); ?></th>
                                <th><?php echo esc_html__('Aktionen', 'abschussplan-hgmh'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($migrations as $version => $migration): ?>
                                <tr class="migration-row <?php echo $migration['applied'] ? 'applied' : 'pending'; ?>">
                                    <td><strong><?php echo esc_html($version); ?></strong></td>
                                    <td><?php echo esc_html(ucfirst($migration['name'])); ?></td>
                                    <td>
                                        <?php if ($migration['applied']): ?>
                                            <span class="migration-status applied">
                                                <span class="dashicons dashicons-yes-alt"></span>
                                                <?php echo esc_html__('Angewendet', 'abschussplan-hgmh'); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="migration-status pending">
                                                <span class="dashicons dashicons-clock"></span>
                                                <?php echo esc_html__('Ausstehend', 'abschussplan-hgmh'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!$migration['applied']): ?>
                                            <button type="button" class="button button-small run-single-migration" data-version="<?php echo esc_attr($version); ?>">
                                                <?php echo esc_html__('Ausfuehren', 'abschussplan-hgmh'); ?>
                                            </button>
                                        <?php elseif ($version > 0): ?>
                                            <button type="button" class="button button-small button-link-delete rollback-migration" data-version="<?php echo esc_attr($version - 1); ?>">
                                                <?php echo esc_html__('Zuruecksetzen', 'abschussplan-hgmh'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Migration Log -->
            <div class="ahgmh-migration-log" id="migration-log" style="display: none;">
                <h3><?php echo esc_html__('Migrationsprotokoll', 'abschussplan-hgmh'); ?></h3>
                <div class="log-content" id="migration-log-content"></div>
            </div>
        </div>

        <style>
            .ahgmh-migration-status { margin: 20px 0; }
            .status-card { display: flex; align-items: center; padding: 15px 20px; border-radius: 4px; background: #f0f0f1; border-left: 4px solid #72aee6; }
            .status-card.status-success { background: #edfaef; border-left-color: #00a32a; }
            .status-card.status-warning { background: #fcf9e8; border-left-color: #dba617; }
            .status-icon { margin-right: 15px; }
            .status-icon .dashicons { font-size: 36px; width: 36px; height: 36px; }
            .status-success .status-icon .dashicons { color: #00a32a; }
            .status-warning .status-icon .dashicons { color: #dba617; }
            .status-content h3 { margin: 0 0 5px; }
            .status-content p { margin: 0; color: #646970; }
            .ahgmh-migration-actions { margin: 20px 0; display: flex; gap: 10px; }
            .ahgmh-migration-actions .dashicons { margin-right: 5px; vertical-align: middle; }
            .ahgmh-migrations-list { margin: 20px 0; }
            .migration-row.applied { background-color: #edfaef; }
            .migration-row.pending { background-color: #fcf9e8; }
            .migration-status { display: inline-flex; align-items: center; gap: 5px; }
            .migration-status.applied { color: #00a32a; }
            .migration-status.pending { color: #dba617; }
            .migration-status .dashicons { font-size: 16px; width: 16px; height: 16px; }
            .ahgmh-migration-log { margin-top: 20px; padding: 15px; background: #23282d; border-radius: 4px; }
            .ahgmh-migration-log h3 { color: #fff; margin-top: 0; }
            .log-content { font-family: monospace; font-size: 13px; color: #50c878; white-space: pre-wrap; max-height: 300px; overflow-y: auto; }
        </style>

        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Run all migrations
            $('#run-all-migrations').on('click', function() {
                var $btn = $(this);
                $btn.prop('disabled', true).text('<?php echo esc_js(__('Migrationen werden ausgefuehrt...', 'abschussplan-hgmh')); ?>');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ahgmh_run_migration',
                        nonce: ahgmhAdmin.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showMigrationLog(response.data.log);
                            location.reload();
                        } else {
                            alert(response.data.message || '<?php echo esc_js(__('Migration fehlgeschlagen', 'abschussplan-hgmh')); ?>');
                            $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> <?php echo esc_js(__('Alle Migrationen ausfuehren', 'abschussplan-hgmh')); ?>');
                        }
                    },
                    error: function() {
                        alert('<?php echo esc_js(__('Fehler bei der Kommunikation mit dem Server', 'abschussplan-hgmh')); ?>');
                        $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> <?php echo esc_js(__('Alle Migrationen ausfuehren', 'abschussplan-hgmh')); ?>');
                    }
                });
            });

            // Run single migration
            $('.run-single-migration').on('click', function() {
                var version = $(this).data('version');
                var $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ahgmh_run_migration',
                        target_version: version,
                        nonce: ahgmhAdmin.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showMigrationLog(response.data.log);
                            location.reload();
                        } else {
                            alert(response.data.message || '<?php echo esc_js(__('Migration fehlgeschlagen', 'abschussplan-hgmh')); ?>');
                            $btn.prop('disabled', false);
                        }
                    }
                });
            });

            // Rollback migration
            $('.rollback-migration').on('click', function() {
                if (!confirm('<?php echo esc_js(__('Sind Sie sicher, dass Sie diese Migration zuruecksetzen moechten? Dies kann Datenverlust verursachen!', 'abschussplan-hgmh')); ?>')) {
                    return;
                }

                var version = $(this).data('version');
                var $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'ahgmh_rollback_migration',
                        target_version: version,
                        nonce: ahgmhAdmin.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            showMigrationLog(response.data.log);
                            location.reload();
                        } else {
                            alert(response.data.message || '<?php echo esc_js(__('Rollback fehlgeschlagen', 'abschussplan-hgmh')); ?>');
                            $btn.prop('disabled', false);
                        }
                    }
                });
            });

            // Refresh status
            $('#refresh-migration-status').on('click', function() {
                location.reload();
            });

            // Show migration log
            function showMigrationLog(log) {
                if (log && log.length > 0) {
                    $('#migration-log').show();
                    $('#migration-log-content').text(log.join('\n'));
                }
            }
        });
        </script>
        <?php
    }
}
