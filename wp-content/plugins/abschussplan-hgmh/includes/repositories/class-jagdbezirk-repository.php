<?php
/**
 * Jagdbezirk Repository Class
 * Data access layer for Eigenjagdbezirke (hunting districts) operations
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Repository for handling Jagdbezirk (Eigenjagdbezirk) data persistence
 */
class AHGMH_Jagdbezirk_Repository {

    /**
     * WordPress database instance
     *
     * @var wpdb
     */
    private $wpdb;

    /**
     * Table name for Eigenjagdbezirke
     *
     * @var string
     */
    private $table_name;

    /**
     * Table name for Meldegruppen
     *
     * @var string
     */
    private $meldegruppen_table;

    /**
     * Junction table for many-to-many relationship between Jagdbezirke and Meldegruppen
     *
     * @var string
     */
    private $junction_table;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table_name = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $this->meldegruppen_table = $wpdb->prefix . 'hgmh_meldegruppen';
        $this->junction_table = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
    }

    /**
     * Ensure junction table exists (for many-to-many relationship)
     * This creates a proper junction table if the schema wasn't set up with it
     */
    public function ensure_junction_table() {
        $charset_collate = $this->wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$this->junction_table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            jagdbezirk_id bigint(20) NOT NULL,
            meldegruppe_id bigint(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY jagdbezirk_meldegruppe (jagdbezirk_id, meldegruppe_id),
            KEY jagdbezirk_id (jagdbezirk_id),
            KEY meldegruppe_id (meldegruppe_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Get all Jagdbezirke with their assigned Meldegruppen
     *
     * @param bool $only_active Only return active Jagdbezirke
     * @return array Array of Jagdbezirke with Meldegruppen
     */
    public function get_all($only_active = true) {
        $where_clause = $only_active ? "WHERE e.is_active = 1" : "";

        $query = "SELECT e.*,
                         GROUP_CONCAT(DISTINCT m.id ORDER BY m.name) as meldegruppe_ids,
                         GROUP_CONCAT(DISTINCT m.name ORDER BY m.name SEPARATOR ', ') as meldegruppen_names
                  FROM {$this->table_name} e
                  LEFT JOIN {$this->junction_table} jm ON e.id = jm.jagdbezirk_id
                  LEFT JOIN {$this->meldegruppen_table} m ON jm.meldegruppe_id = m.id
                  {$where_clause}
                  GROUP BY e.id
                  ORDER BY e.name ASC";

        $results = $this->wpdb->get_results($query, ARRAY_A);

        // Parse the comma-separated IDs into arrays
        foreach ($results as &$row) {
            $row['meldegruppe_ids'] = !empty($row['meldegruppe_ids'])
                ? array_map('intval', explode(',', $row['meldegruppe_ids']))
                : [];
        }

        return $results ?: [];
    }

    /**
     * Get a single Jagdbezirk by ID
     *
     * @param int $id Jagdbezirk ID
     * @return array|null Jagdbezirk data or null if not found
     */
    public function get_by_id($id) {
        $id = absint($id);

        $query = $this->wpdb->prepare(
            "SELECT e.*,
                    GROUP_CONCAT(DISTINCT m.id ORDER BY m.name) as meldegruppe_ids,
                    GROUP_CONCAT(DISTINCT m.name ORDER BY m.name SEPARATOR ', ') as meldegruppen_names
             FROM {$this->table_name} e
             LEFT JOIN {$this->junction_table} jm ON e.id = jm.jagdbezirk_id
             LEFT JOIN {$this->meldegruppen_table} m ON jm.meldegruppe_id = m.id
             WHERE e.id = %d
             GROUP BY e.id",
            $id
        );

        $result = $this->wpdb->get_row($query, ARRAY_A);

        if ($result) {
            $result['meldegruppe_ids'] = !empty($result['meldegruppe_ids'])
                ? array_map('intval', explode(',', $result['meldegruppe_ids']))
                : [];
        }

        return $result;
    }

    /**
     * Get Jagdbezirk by name
     *
     * @param string $name Jagdbezirk name
     * @return array|null Jagdbezirk data or null if not found
     */
    public function get_by_name($name) {
        $name = sanitize_text_field($name);

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table_name} WHERE name = %s",
            $name
        );

        return $this->wpdb->get_row($query, ARRAY_A);
    }

    /**
     * Create a new Jagdbezirk
     *
     * @param array $data Jagdbezirk data (name, description, is_active)
     * @return int|false Inserted ID or false on failure
     */
    public function create($data) {
        $name = sanitize_text_field($data['name'] ?? '');
        $description = sanitize_textarea_field($data['description'] ?? '');
        $is_active = isset($data['is_active']) ? absint($data['is_active']) : 1;

        if (empty($name)) {
            return false;
        }

        // Check if name already exists
        if ($this->get_by_name($name)) {
            return false;
        }

        $result = $this->wpdb->insert(
            $this->table_name,
            [
                'name' => $name,
                'description' => $description,
                'is_active' => $is_active,
                'meldegruppe_id' => 0, // Default value for legacy column
                'created_at' => current_time('mysql')
            ],
            ['%s', '%s', '%d', '%d', '%s']
        );

        if ($result === false) {
            return false;
        }

        return $this->wpdb->insert_id;
    }

    /**
     * Update an existing Jagdbezirk
     *
     * @param int $id Jagdbezirk ID
     * @param array $data Updated data
     * @return bool True on success, false on failure
     */
    public function update($id, $data) {
        $id = absint($id);

        if ($id <= 0) {
            return false;
        }

        $update_data = [];
        $formats = [];

        if (isset($data['name'])) {
            $name = sanitize_text_field($data['name']);
            if (empty($name)) {
                return false;
            }

            // Check if name already exists for different ID
            $existing = $this->get_by_name($name);
            if ($existing && intval($existing['id']) !== $id) {
                return false;
            }

            $update_data['name'] = $name;
            $formats[] = '%s';
        }

        if (isset($data['description'])) {
            $update_data['description'] = sanitize_textarea_field($data['description']);
            $formats[] = '%s';
        }

        if (isset($data['is_active'])) {
            $update_data['is_active'] = absint($data['is_active']);
            $formats[] = '%d';
        }

        if (empty($update_data)) {
            return true; // Nothing to update
        }

        $result = $this->wpdb->update(
            $this->table_name,
            $update_data,
            ['id' => $id],
            $formats,
            ['%d']
        );

        return $result !== false;
    }

    /**
     * Delete a Jagdbezirk (soft delete by setting is_active = 0)
     *
     * @param int $id Jagdbezirk ID
     * @param bool $hard_delete If true, permanently delete the record
     * @return bool True on success, false on failure
     */
    public function delete($id, $hard_delete = false) {
        $id = absint($id);

        if ($id <= 0) {
            return false;
        }

        if ($hard_delete) {
            // Remove all Meldegruppen assignments first
            $this->remove_all_meldegruppen($id);

            // Then delete the Jagdbezirk
            $result = $this->wpdb->delete(
                $this->table_name,
                ['id' => $id],
                ['%d']
            );
            return $result !== false;
        }

        // Soft delete
        return $this->update($id, ['is_active' => 0]);
    }

    /**
     * Restore a soft-deleted Jagdbezirk
     *
     * @param int $id Jagdbezirk ID
     * @return bool True on success, false on failure
     */
    public function restore($id) {
        return $this->update($id, ['is_active' => 1]);
    }

    /**
     * Check if a Jagdbezirk has associated submissions
     *
     * @param int $id Jagdbezirk ID
     * @return bool True if has submissions, false otherwise
     */
    public function has_submissions($id) {
        $id = absint($id);

        $submissions_table = $this->wpdb->prefix . 'hgmh_submissions_v2';

        $count = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$submissions_table} WHERE eigenjagdbezirk_id = %d",
            $id
        ));

        return intval($count) > 0;
    }

    /**
     * Assign Meldegruppen to a Jagdbezirk
     *
     * @param int $jagdbezirk_id Jagdbezirk ID
     * @param array $meldegruppe_ids Array of Meldegruppe IDs
     * @return bool True on success, false on failure
     */
    public function assign_meldegruppen($jagdbezirk_id, $meldegruppe_ids) {
        $jagdbezirk_id = absint($jagdbezirk_id);

        if ($jagdbezirk_id <= 0) {
            return false;
        }

        // Ensure junction table exists
        $this->ensure_junction_table();

        // Remove existing assignments
        $this->remove_all_meldegruppen($jagdbezirk_id);

        // Add new assignments
        if (!empty($meldegruppe_ids) && is_array($meldegruppe_ids)) {
            foreach ($meldegruppe_ids as $meldegruppe_id) {
                $meldegruppe_id = absint($meldegruppe_id);
                if ($meldegruppe_id > 0) {
                    $this->wpdb->insert(
                        $this->junction_table,
                        [
                            'jagdbezirk_id' => $jagdbezirk_id,
                            'meldegruppe_id' => $meldegruppe_id,
                            'created_at' => current_time('mysql')
                        ],
                        ['%d', '%d', '%s']
                    );
                }
            }
        }

        return true;
    }

    /**
     * Remove all Meldegruppen assignments from a Jagdbezirk
     *
     * @param int $jagdbezirk_id Jagdbezirk ID
     * @return bool True on success
     */
    public function remove_all_meldegruppen($jagdbezirk_id) {
        $jagdbezirk_id = absint($jagdbezirk_id);

        $this->wpdb->delete(
            $this->junction_table,
            ['jagdbezirk_id' => $jagdbezirk_id],
            ['%d']
        );

        return true;
    }

    /**
     * Sync which Jagdbezirke belong to a specific Meldegruppe.
     *
     * For each Jagdbezirk:
     *   - if in $jagdbezirk_ids → ensure the junction row exists
     *   - if NOT in $jagdbezirk_ids → remove the junction row
     *
     * @param int   $meldegruppe_id  DB ID of the Meldegruppe
     * @param int[] $jagdbezirk_ids  IDs of Jagdbezirke that should be in this Meldegruppe
     * @return bool
     */
    public function save_jagdbezirke_for_meldegruppe( int $meldegruppe_id, array $jagdbezirk_ids ): bool {
        if ( $meldegruppe_id <= 0 ) {
            return false;
        }

        $this->ensure_junction_table();

        $jagdbezirk_ids = array_filter( array_map( 'absint', $jagdbezirk_ids ) );

        // Remove the junction row for any Jagdbezirk that is no longer in this Meldegruppe
        if ( ! empty( $jagdbezirk_ids ) ) {
            $placeholders = implode( ', ', array_fill( 0, count( $jagdbezirk_ids ), '%d' ) );
            $this->wpdb->query(
                $this->wpdb->prepare(
                    "DELETE FROM {$this->junction_table}
                     WHERE meldegruppe_id = %d AND jagdbezirk_id NOT IN ($placeholders)",
                    array_merge( [ $meldegruppe_id ], $jagdbezirk_ids )
                )
            );
        } else {
            // All removed
            $this->wpdb->delete( $this->junction_table, [ 'meldegruppe_id' => $meldegruppe_id ], [ '%d' ] );
        }

        // Insert any missing rows (INSERT IGNORE to avoid duplicates)
        foreach ( $jagdbezirk_ids as $jb_id ) {
            $exists = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT id FROM {$this->junction_table} WHERE jagdbezirk_id = %d AND meldegruppe_id = %d",
                    $jb_id, $meldegruppe_id
                )
            );
            if ( ! $exists ) {
                $this->wpdb->insert(
                    $this->junction_table,
                    [ 'jagdbezirk_id' => $jb_id, 'meldegruppe_id' => $meldegruppe_id, 'created_at' => current_time( 'mysql' ) ],
                    [ '%d', '%d', '%s' ]
                );
            }
        }

        return true;
    }

    /**
     * Get all Meldegruppen assigned to a Jagdbezirk
     *
     * @param int $jagdbezirk_id Jagdbezirk ID
     * @return array Array of Meldegruppen
     */
    public function get_assigned_meldegruppen($jagdbezirk_id) {
        $jagdbezirk_id = absint($jagdbezirk_id);

        $query = $this->wpdb->prepare(
            "SELECT m.* FROM {$this->meldegruppen_table} m
             INNER JOIN {$this->junction_table} jm ON m.id = jm.meldegruppe_id
             WHERE jm.jagdbezirk_id = %d
             ORDER BY m.name ASC",
            $jagdbezirk_id
        );

        return $this->wpdb->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Get all available Meldegruppen (for assignment dropdown)
     *
     * @param bool $only_active Only return active Meldegruppen
     * @return array Array of Meldegruppen
     */
    public function get_all_meldegruppen($only_active = true) {
        $where_clause = $only_active ? "WHERE is_active = 1" : "";
        $query        = "SELECT * FROM {$this->meldegruppen_table} {$where_clause} ORDER BY name ASC";

        $results = $this->wpdb->get_results($query, ARRAY_A) ?: [];

        // If the DB table is empty, sync from WordPress options so the Jagdbezirk
        // form can see Meldegruppen configured via the Wildart-Config UI.
        if ( empty( $results ) ) {
            $this->sync_meldegruppen_from_options();
            $results = $this->wpdb->get_results($query, ARRAY_A) ?: [];
        }

        return $results;
    }

    /**
     * Sync Meldegruppen for a single Wildart into the DB tables.
     * Called immediately after saving Meldegruppen via the Wildart-Config UI.
     *
     * @param string $wildart_name Wildart name
     * @param array  $meldegruppen Array of Meldegruppe names
     */
    public function sync_meldegruppen_for_wildart( string $wildart_name, array $meldegruppen ): void {
        $wildarten_table = $this->wpdb->prefix . 'hgmh_wildarten';
        $wildart_name    = sanitize_text_field( $wildart_name );

        if ( empty( $wildart_name ) || empty( $meldegruppen ) ) {
            return;
        }

        // Get or create the Wildart row
        $wildart_id = (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT id FROM {$wildarten_table} WHERE name = %s",
                $wildart_name
            )
        );

        if ( ! $wildart_id ) {
            $this->wpdb->insert(
                $wildarten_table,
                [ 'name' => $wildart_name, 'is_active' => 1 ],
                [ '%s', '%d' ]
            );
            $wildart_id = (int) $this->wpdb->insert_id;
        }

        if ( ! $wildart_id ) {
            return;
        }

        // Collect the names that should exist after this save
        $desired_names = [];
        foreach ( $meldegruppen as $meldegruppe_name ) {
            $meldegruppe_name = sanitize_text_field( trim( $meldegruppe_name ) );
            if ( empty( $meldegruppe_name ) ) {
                continue;
            }
            $desired_names[] = $meldegruppe_name;

            $exists = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT id FROM {$this->meldegruppen_table} WHERE wildart_id = %d AND name = %s",
                    $wildart_id,
                    $meldegruppe_name
                )
            );

            if ( ! $exists ) {
                $this->wpdb->insert(
                    $this->meldegruppen_table,
                    [ 'wildart_id' => $wildart_id, 'name' => $meldegruppe_name, 'is_active' => 1 ],
                    [ '%d', '%s', '%d' ]
                );
            } else {
                // Ensure the row is active
                $this->wpdb->update(
                    $this->meldegruppen_table,
                    [ 'is_active' => 1 ],
                    [ 'wildart_id' => $wildart_id, 'name' => $meldegruppe_name ],
                    [ '%d' ],
                    [ '%d', '%s' ]
                );
            }
        }

        // Deactivate rows that were removed from the list
        if ( ! empty( $desired_names ) ) {
            $placeholders = implode( ', ', array_fill( 0, count( $desired_names ), '%s' ) );
            $this->wpdb->query(
                $this->wpdb->prepare(
                    "UPDATE {$this->meldegruppen_table}
                     SET is_active = 0
                     WHERE wildart_id = %d AND name NOT IN ($placeholders)",
                    array_merge( [ $wildart_id ], $desired_names )
                )
            );
        } else {
            // All meldegruppen removed — deactivate all for this wildart
            $this->wpdb->update(
                $this->meldegruppen_table,
                [ 'is_active' => 0 ],
                [ 'wildart_id' => $wildart_id ],
                [ '%d' ],
                [ '%d' ]
            );
        }
    }

    /**
     * Sync Meldegruppen (and their Wildarten) from WordPress options into the
     * DB tables used by the Jagdbezirk system.
     *
     * Bridges the gap between the options-based Wildart-Config and the
     * DB-based Jagdbezirk system. Safe to call multiple times (INSERT IGNORE).
     */
    private function sync_meldegruppen_from_options() {
        $wildarten_table  = $this->wpdb->prefix . 'hgmh_wildarten';
        $all_meldegruppen = get_option( 'ahgmh_wildart_meldegruppen', [] );

        if ( empty( $all_meldegruppen ) || ! is_array( $all_meldegruppen ) ) {
            return;
        }

        foreach ( $all_meldegruppen as $wildart_name => $meldegruppen ) {
            if ( empty( $meldegruppen ) || ! is_array( $meldegruppen ) ) {
                continue;
            }

            $wildart_name = sanitize_text_field( $wildart_name );

            // Get or create Wildart row in hgmh_wildarten
            $wildart_id = (int) $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT id FROM {$wildarten_table} WHERE name = %s",
                    $wildart_name
                )
            );

            if ( ! $wildart_id ) {
                $this->wpdb->insert(
                    $wildarten_table,
                    [ 'name' => $wildart_name, 'is_active' => 1 ],
                    [ '%s', '%d' ]
                );
                $wildart_id = (int) $this->wpdb->insert_id;
            }

            if ( ! $wildart_id ) {
                continue;
            }

            // Insert each Meldegruppe (skip duplicates)
            foreach ( $meldegruppen as $meldegruppe_name ) {
                $meldegruppe_name = sanitize_text_field( trim( $meldegruppe_name ) );
                if ( empty( $meldegruppe_name ) ) {
                    continue;
                }

                $exists = $this->wpdb->get_var(
                    $this->wpdb->prepare(
                        "SELECT id FROM {$this->meldegruppen_table}
                         WHERE wildart_id = %d AND name = %s",
                        $wildart_id,
                        $meldegruppe_name
                    )
                );

                if ( ! $exists ) {
                    $this->wpdb->insert(
                        $this->meldegruppen_table,
                        [
                            'wildart_id' => $wildart_id,
                            'name'       => $meldegruppe_name,
                            'is_active'  => 1,
                        ],
                        [ '%d', '%s', '%d' ]
                    );
                }
            }
        }
    }

    /**
     * Get Jagdbezirke by Meldegruppe ID
     *
     * @param int $meldegruppe_id Meldegruppe ID
     * @return array Array of Jagdbezirke
     */
    public function get_by_meldegruppe($meldegruppe_id) {
        $meldegruppe_id = absint($meldegruppe_id);

        $query = $this->wpdb->prepare(
            "SELECT e.* FROM {$this->table_name} e
             INNER JOIN {$this->junction_table} jm ON e.id = jm.jagdbezirk_id
             WHERE jm.meldegruppe_id = %d AND e.is_active = 1
             ORDER BY e.name ASC",
            $meldegruppe_id
        );

        return $this->wpdb->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Count total Jagdbezirke
     *
     * @param bool $only_active Only count active Jagdbezirke
     * @return int Count
     */
    public function count($only_active = true) {
        $where_clause = $only_active ? "WHERE is_active = 1" : "";

        $count = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->table_name} {$where_clause}"
        );

        return intval($count);
    }

    /**
     * Search Jagdbezirke by name
     *
     * @param string $search_term Search term
     * @return array Array of matching Jagdbezirke
     */
    public function search($search_term) {
        $search_term = '%' . $this->wpdb->esc_like(sanitize_text_field($search_term)) . '%';

        $query = $this->wpdb->prepare(
            "SELECT * FROM {$this->table_name}
             WHERE name LIKE %s AND is_active = 1
             ORDER BY name ASC",
            $search_term
        );

        return $this->wpdb->get_results($query, ARRAY_A) ?: [];
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::get_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Get all Eigenjagdbezirke
     *
     * @return array
     */
    public function get_all_flat() {
        $wpdb = $this->wpdb;

        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        return $wpdb->get_results(
            "SELECT e.id, e.name AS jagdbezirk, m.name AS meldegruppe, e.description AS bemerkung, e.is_active AS active
             FROM $e e
             LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
             LEFT JOIN $m m ON jm.meldegruppe_id = m.id
             ORDER BY e.name ASC",
            ARRAY_A
        ) ?: array();
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::get_active_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Get active Eigenjagdbezirke
     *
     * @return array
     */
    public function get_active_flat() {
        $wpdb = $this->wpdb;

        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        return $wpdb->get_results(
            "SELECT e.id, e.name AS jagdbezirk, m.name AS meldegruppe, e.description AS bemerkung
             FROM $e e
             LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
             LEFT JOIN $m m ON jm.meldegruppe_id = m.id
             WHERE e.is_active = 1
             ORDER BY e.name ASC",
            ARRAY_A
        ) ?: array();
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::insert_jagdbezirk()); Ergebnisform/Verhalten unveraendert.
     *
     * Insert new Eigenjagdbezirk
     *
     * @param array $data Keys: jagdbezirk (name), meldegruppe_id or meldegruppe (name), bemerkung
     * @return int|false Insert ID or false
     */
    public function insert_legacy($data) {
        $wpdb = $this->wpdb;

        $e = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $m = $wpdb->prefix . 'hgmh_meldegruppen';

        // Resolve meldegruppe_id
        if (!empty($data['meldegruppe_id'])) {
            $meldegruppe_id = absint($data['meldegruppe_id']);
        } elseif (!empty($data['meldegruppe'])) {
            $meldegruppe_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $m WHERE name = %s",
                sanitize_text_field($data['meldegruppe'])
            ));
        } else {
            $meldegruppe_id = 0;
        }

        $result = $wpdb->insert(
            $e,
            array(
                'name'          => sanitize_text_field($data['jagdbezirk']),
                'meldegruppe_id' => $meldegruppe_id,
                'description'   => isset($data['bemerkung']) ? sanitize_textarea_field($data['bemerkung']) : '',
                'is_active'     => isset($data['ungueltig']) && $data['ungueltig'] ? 0 : 1,
            ),
            array('%s', '%d', '%s', '%d')
        );

        return $result ? $wpdb->insert_id : false;
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::update_jagdbezirk()); Ergebnisform/Verhalten unveraendert.
     *
     * Update Eigenjagdbezirk
     *
     * @param int   $id   Record ID
     * @param array $data Keys: jagdbezirk, meldegruppe_id or meldegruppe, bemerkung, ungueltig
     * @return int|false
     */
    public function update_legacy($id, $data) {
        $wpdb = $this->wpdb;

        $e = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $m = $wpdb->prefix . 'hgmh_meldegruppen';

        $update = array('name' => sanitize_text_field($data['jagdbezirk']));

        if (!empty($data['meldegruppe_id'])) {
            $update['meldegruppe_id'] = absint($data['meldegruppe_id']);
        } elseif (!empty($data['meldegruppe'])) {
            $update['meldegruppe_id'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $m WHERE name = %s",
                sanitize_text_field($data['meldegruppe'])
            ));
        }

        if (isset($data['bemerkung'])) {
            $update['description'] = sanitize_textarea_field($data['bemerkung']);
        }

        if (isset($data['ungueltig'])) {
            $update['is_active'] = $data['ungueltig'] ? 0 : 1;
        }

        return $wpdb->update($e, $update, array('id' => $id), null, array('%d'));
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::delete_jagdbezirk()); Ergebnisform/Verhalten unveraendert.
     *
     * Delete Eigenjagdbezirk
     *
     * @param int $id
     * @return int|false
     */
    public function delete_row($id) {
        $wpdb = $this->wpdb;
        return $wpdb->delete($wpdb->prefix . 'hgmh_eigenjagdbezirke', array('id' => $id), array('%d'));
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::delete_all_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Delete all Eigenjagdbezirke
     *
     * @return int|false
     */
    public function delete_all() {
        $wpdb = $this->wpdb;
        return $wpdb->query("DELETE FROM {$wpdb->prefix}hgmh_eigenjagdbezirke");
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::get_wildart_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Get eigenjagdbezirke for a specific wildart (via meldegruppe relationship)
     *
     * @param string $wildart Wildart name
     * @return array
     */
    public function get_by_wildart($wildart) {
        $wpdb = $this->wpdb;

        $e = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $m = $wpdb->prefix . 'hgmh_meldegruppen';
        $w = $wpdb->prefix . 'hgmh_wildarten';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.name AS jagdbezirk, m.name AS meldegruppe, e.description AS bemerkung
             FROM $e e
             INNER JOIN $m m ON e.meldegruppe_id = m.id
             INNER JOIN $w w ON m.wildart_id = w.id
             WHERE w.name = %s AND e.is_active = 1
             ORDER BY e.name ASC",
            sanitize_text_field($wildart)
        ), ARRAY_A) ?: array();
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::save_wildart_jagdbezirk()); Ergebnisform/Verhalten unveraendert.
     *
     * Save an eigenjagdbezirk for a specific wildart
     *
     * @param string $wildart         Wildart name
     * @param array  $jagdbezirk_data Keys: jagdbezirk, meldegruppe, bemerkung
     * @return int|false
     */
    public function save_for_wildart($wildart, $jagdbezirk_data) {
        $data = array_merge($jagdbezirk_data, array('wildart' => $wildart));
        return $this->insert_legacy($data);
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::save_global_jagdbezirk()); Ergebnisform/Verhalten unveraendert.
     *
     * Save a global eigenjagdbezirk (no specific wildart)
     *
     * @param array $jagdbezirk_data Keys: jagdbezirk, meldegruppe, bemerkung
     * @return int|false
     */
    public function save_global($jagdbezirk_data) {
        return $this->insert_legacy($jagdbezirk_data);
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::clear_global_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Deactivate all eigenjagdbezirke not assigned to a specific wildart
     *
     * @return int|false
     */
    public function clear_global() {
        $wpdb = $this->wpdb;
        return $wpdb->query("DELETE FROM {$wpdb->prefix}hgmh_eigenjagdbezirke WHERE meldegruppe_id = 0 OR meldegruppe_id IS NULL");
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::clear_wildart_jagdbezirke()); Ergebnisform/Verhalten unveraendert.
     *
     * Deactivate all wildart-specific eigenjagdbezirke
     *
     * @return int|false
     */
    public function clear_wildart_specific() {
        $wpdb = $this->wpdb;
        $e = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $m = $wpdb->prefix . 'hgmh_meldegruppen';
        return $wpdb->query(
            "DELETE e FROM $e e INNER JOIN $m m ON e.meldegruppe_id = m.id WHERE m.wildart_id > 0"
        );
    }

    /**
     * Handler-Variante (Phase D, vorher AHGMH_Database_Handler::get_jagdbezirke_by_meldegruppe()); Ergebnisform/Verhalten unveraendert.
     *
     * Get Eigenjagdbezirke by Meldegruppe name.
     *
     * @param string $meldegruppe Meldegruppe name
     * @return array
     */
    public function get_by_meldegruppe_name($meldegruppe) {
        $wpdb = $this->wpdb;

        $meldegruppe = sanitize_text_field($meldegruppe);

        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.name AS jagdbezirk, m.name AS meldegruppe, e.description AS bemerkung
             FROM $e e
             INNER JOIN $jm jm ON e.id = jm.jagdbezirk_id
             INNER JOIN $m m ON jm.meldegruppe_id = m.id
             WHERE m.name = %s AND e.is_active = 1
             ORDER BY e.name ASC",
            $meldegruppe
        ), ARRAY_A) ?: array();
    }
}
