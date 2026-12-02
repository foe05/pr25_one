<?php
/**
 * Submissions View
 * Renders the submissions table of the Meldungen page
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Submissions_View {

    /**
     * Render submissions table tab
     */
    public function render_table(array $args = array()) {
        $submission_repo = new HGMH_Submission_Repository();
        $species_list = get_option('ahgmh_species', array('Rotwild', 'Damwild'));

        // Get parameters
        $per_page = 20;
        $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($page - 1) * $per_page;
        $species_filter = isset($_GET['species']) ? sanitize_text_field($_GET['species']) : '';

        // Get submissions
        $submissions = $submission_repo->get_submissions_by_species($per_page, $offset, $species_filter);
        $total_submissions = $submission_repo->count_submissions_by_species($species_filter);
        $total_pages = ceil($total_submissions / $per_page);

        // Get jagdbezirke for bulk assign dropdown
        $jagdbezirke = (new AHGMH_Jagdbezirk_Repository())->get_all_flat();

        ?>
        <div class="ahgmh-panel">
            <div class="tablenav top">
                <div class="alignleft actions" style="margin-left: 10px;">
                    <form method="get" style="display: inline-block;">
                        <input type="hidden" name="page" value="abschussplan-hgmh-data">
                        <input type="hidden" name="tab" value="submissions">
                        <select name="species" onchange="this.form.submit()">
                            <option value=""><?php echo esc_html__('Alle Wildarten', 'abschussplan-hgmh'); ?></option>
                            <?php foreach ($species_list as $species): ?>
                                <option value="<?php echo esc_attr($species); ?>" <?php selected($species_filter, $species); ?>>
                                    <?php echo esc_html($species); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>

                    <button class="button button-secondary ahgmh-export-btn" data-format="csv" data-species="<?php echo esc_attr($species_filter); ?>">
                        <span class="dashicons dashicons-download"></span>
                        <?php echo esc_html__('Aktuelle Auswahl exportieren', 'abschussplan-hgmh'); ?>
                    </button>
                </div>

                <!-- Hidden jagdbezirke data for JS -->
                <script type="text/javascript">
                    var ahgmh_jagdbezirke = <?php echo json_encode(array_map(function($jb) { return $jb['jagdbezirk']; }, $jagdbezirke)); ?>;
                </script>
                
                <?php if ($total_pages > 1): ?>
                <div class="tablenav-pages">
                    <span class="displaying-num">
                        <?php printf(esc_html__('%s Einträge', 'abschussplan-hgmh'), number_format_i18n($total_submissions)); ?>
                    </span>
                    <?php
                    $page_links = paginate_links(array(
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => __('&laquo;'),
                        'next_text' => __('&raquo;'),
                        'total' => $total_pages,
                        'current' => $page,
                        'type' => 'plain'
                    ));
                    if ($page_links) {
                        echo '<span class="pagination-links">' . $page_links . '</span>';
                    }
                    ?>
                </div>
                <?php endif; ?>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <td id="cb" class="manage-column column-cb check-column">
                            <label class="screen-reader-text" for="cb-select-all-1"><?php echo esc_html__('Alle auswählen', 'abschussplan-hgmh'); ?></label>
                            <input id="cb-select-all-1" type="checkbox">
                        </td>
                        <th scope="col"><?php echo esc_html__('ID', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Wildart', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Kategorie', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('WUS-Nummer', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Interne Notiz', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Bemerkung', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Meldegruppe', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Jagdbezirk', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Datum', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Status', 'abschussplan-hgmh'); ?></th>
                        <th scope="col"><?php echo esc_html__('Aktionen', 'abschussplan-hgmh'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($submissions)): ?>
                        <tr>
                            <td colspan="11" style="text-align: center; padding: 20px;">
                                <?php echo esc_html__('Keine Meldungen gefunden.', 'abschussplan-hgmh'); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $status_labels = array(
                            'pending_email'    => array('label' => 'E-Mail ausstehend', 'color' => '#f0ad4e'),
                            'pending'          => array('label' => 'Warten auf Freigabe', 'color' => '#f39c12'),
                            'approved'         => array('label' => 'Freigegeben', 'color' => '#5cb85c'),
                            'rejected'         => array('label' => 'Abgelehnt', 'color' => '#d9534f'),
                        );
                        $pending_statuses = array('pending_email', 'pending', 'email_verified', 'pending_approval');
                        ?>
                        <?php foreach ($submissions as $submission): ?>
                            <?php
                            $sub_status = $submission['status'] ?? 'pending_email';
                            $status_info = isset($status_labels[$sub_status])
                                ? $status_labels[$sub_status]
                                : array('label' => esc_html($sub_status), 'color' => '#777');
                            ?>
                            <tr>
                                <th scope="row" class="check-column">
                                    <label class="screen-reader-text" for="cb-select-<?php echo esc_attr($submission['id']); ?>">
                                        <?php printf(esc_html__('Meldung %s auswählen', 'abschussplan-hgmh'), $submission['id']); ?>
                                    </label>
                                    <input id="cb-select-<?php echo esc_attr($submission['id']); ?>"
                                           type="checkbox"
                                           name="submission[]"
                                           value="<?php echo esc_attr($submission['id']); ?>"
                                           class="ahgmh-submission-checkbox">
                                </th>
                                <td><?php echo esc_html($submission['id']); ?></td>
                                <td><?php echo esc_html($submission['wildart_name'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['category'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['wus_number'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['internal_note'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['notes'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['meldegruppe_name'] ?? ''); ?></td>
                                <td><?php echo esc_html($submission['eigenjagdbezirk_name'] ?? ''); ?></td>
                                <td><?php echo esc_html(mysql2date('d.m.Y H:i', $submission['submitted_at'])); ?></td>
                                <td>
                                    <span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:600;color:#fff;background:<?php echo esc_attr($status_info['color']); ?>;">
                                        <?php echo esc_html($status_info['label']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (in_array($sub_status, $pending_statuses)): ?>
                                    <button class="button button-small ahgmh-admin-approve-submission"
                                            style="color:#fff;background:#5cb85c;border-color:#4cae4c;"
                                            data-id="<?php echo esc_attr($submission['id']); ?>">
                                        <?php echo esc_html__('Freigeben', 'abschussplan-hgmh'); ?>
                                    </button>
                                    <button class="button button-small ahgmh-admin-reject-submission"
                                            style="color:#fff;background:#d9534f;border-color:#d43f3a;"
                                            data-id="<?php echo esc_attr($submission['id']); ?>">
                                        <?php echo esc_html__('Ablehnen', 'abschussplan-hgmh'); ?>
                                    </button>
                                    <?php endif; ?>
                                    <button class="button button-small button-secondary ahgmh-edit-submission"
                                            data-id="<?php echo esc_attr($submission['id']); ?>">
                                        <?php echo esc_html__('Bearbeiten', 'abschussplan-hgmh'); ?>
                                    </button>
                                    <button class="button button-small button-link-delete ahgmh-delete-submission"
                                            data-id="<?php echo esc_attr($submission['id']); ?>"
                                            data-nonce="<?php echo wp_create_nonce('ahgmh_delete_submission'); ?>">
                                        <?php echo esc_html__('Löschen', 'abschussplan-hgmh'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
