<?php
/**
 * Obmann View
 * Renders the Obmann assignments table
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Obmann_View {

    /**
     * Render Obmann Assignments Table
     */
    public function render_assignments_table($assignments) {
        if (empty($assignments)) {
            echo '<div class="ahgmh-no-data">';
            echo '<p>' . esc_html__('Noch keine Obmann-Zuweisungen vorhanden.', 'abschussplan-hgmh') . '</p>';
            echo '</div>';
            return;
        }
        ?>

        <table class="wp-list-table widefat fixed striped ahgmh-obmann-table">
            <thead>
                <tr>
                    <th class="manage-column column-user"><?php echo esc_html__('Benutzername', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-name"><?php echo esc_html__('Name', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-email"><?php echo esc_html__('E-Mail', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-wildart"><?php echo esc_html__('Wildart', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-meldegruppe"><?php echo esc_html__('Meldegruppe', 'abschussplan-hgmh'); ?></th>
                    <th class="manage-column column-actions"><?php echo esc_html__('Aktionen', 'abschussplan-hgmh'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $assignment): ?>
                <tr data-user-id="<?php echo esc_attr($assignment->user_id); ?>" 
                    data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                    data-wildart-display="<?php echo esc_attr(ucfirst(str_replace('_', '', $assignment->wildart))); ?>">
                    <td class="column-user">
                        <strong><?php echo esc_html($assignment->user_login); ?></strong>
                    </td>
                    <td class="column-name">
                        <?php echo esc_html($assignment->display_name); ?>
                    </td>
                    <td class="column-email">
                        <a href="mailto:<?php echo esc_attr($assignment->user_email); ?>">
                            <?php echo esc_html($assignment->user_email); ?>
                        </a>
                    </td>
                    <td class="column-wildart">
                        <span class="ahgmh-badge ahgmh-badge-wildart">
                            <?php echo esc_html(ucfirst(str_replace('_', '', $assignment->wildart))); ?>
                        </span>
                    </td>
                    <td class="column-meldegruppe">
                        <span class="ahgmh-badge ahgmh-badge-meldegruppe">
                            <?php echo esc_html($assignment->meldegruppe); ?>
                        </span>
                    </td>
                    <td class="column-actions">
                        <button type="button" class="button button-small edit-assignment" 
                                data-user-id="<?php echo esc_attr($assignment->user_id); ?>"
                                data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                                data-meldegruppe="<?php echo esc_attr($assignment->meldegruppe); ?>"
                                title="<?php echo esc_attr__( 'Zuweisung bearbeiten', 'abschussplan-hgmh' ); ?>">
                            <i class="dashicons dashicons-edit"></i>
                        </button>
                        <button type="button" class="button button-small button-link-delete remove-assignment" 
                                data-user-id="<?php echo esc_attr($assignment->user_id); ?>"
                                data-wildart="<?php echo esc_attr($assignment->wildart); ?>"
                                title="<?php echo esc_attr__( 'Zuweisung entfernen', 'abschussplan-hgmh' ); ?>">
                            <i class="dashicons dashicons-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php
    }
}
