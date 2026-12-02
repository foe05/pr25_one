<?php
/**
 * Submission Repository Class
 * Data access layer for submission operations
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Repository class for handling submission database operations
 * Provides clean abstraction layer separating business logic from SQL
 *
 * Usage Examples:
 *
 * // Create new submission
 * $repo = new HGMH_Submission_Repository();
 * $submission_id = $repo->create([
 *     'wildart_id' => 1,
 *     'eigenjagdbezirk_id' => 2,
 *     'category' => 'AK1',
 *     'harvest_date' => '2024-01-15 14:30:00',
 *     'submitted_by_user_id' => 123
 * ]);
 *
 * // Find submission by ID
 * $submission = $repo->find($submission_id);
 *
 * // Update submission
 * $repo->update($submission_id, [
 *     'category' => 'AK2',
 *     'harvest_date' => '2024-01-15 15:00:00'
 * ]);
 *
 * // Get submissions for obmann (filtered by assigned meldegruppen)
 * $submissions = $repo->get_for_obmann($user_id, $wildart_id, 'pending');
 *
 * // Count submissions by status
 * $pending_count = $repo->count_by_status('pending', $obmann_user_id);
 *
 * // Update submission status with additional data
 * $repo->update_status($submission_id, 'approved', [
 *     'approved_by_user_id' => get_current_user_id(),
 *     'approved_at' => current_time('mysql')
 * ]);
 *
 * // Delete submission
 * $repo->delete($submission_id);
 */
class HGMH_Submission_Repository {
    /**
     * Statuses that count towards the IST value of a limit.
     * Approved and verified-but-not-yet-moderated submissions count;
     * unverified public submissions (pending_email) and rejected ones do not.
     */
    const COUNTED_STATUSES = array( 'approved', 'pending', 'pending_approval', 'email_verified', 'verified' );

    /**
     * Submissions table name
     */
    private $submissions_table;

    /**
     * Wildart reference table name
     */
    private $wildart_table;

    /**
     * Eigenjagdbezirk reference table name
     */
    private $eigenjagdbezirk_table;

    /**
     * Meldegruppe reference table name
     */
    private $meldegruppe_table;

    /**
     * WordPress database object
     */
    private $wpdb;

    /**
     * Constructor
     * Initializes table names based on WordPress table prefix
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->submissions_table = $wpdb->prefix . 'hgmh_submissions_v2';
        $this->wildart_table = $wpdb->prefix . 'hgmh_wildarten';
        $this->eigenjagdbezirk_table = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $this->meldegruppe_table = $wpdb->prefix . 'hgmh_meldegruppen';
    }

    /**
     * Find a submission by ID with enriched reference data
     *
     * Retrieves a submission record with joined reference data from wildart,
     * eigenjagdbezirk, and meldegruppe tables.
     *
     * @param int $id Submission ID
     * @return object|null Submission object with enriched data or null if not found
     */
    public function find($id) {
        $sql = $this->wpdb->prepare(
            "SELECT
                s.*,
                w.name as wildart_name,
                e.name as eigenjagdbezirk_name,
                m.name as meldegruppe_name
            FROM {$this->submissions_table} s
            LEFT JOIN {$this->wildart_table} w ON s.wildart_id = w.id
            LEFT JOIN {$this->eigenjagdbezirk_table} e ON s.eigenjagdbezirk_id = e.id
            LEFT JOIN {$this->wpdb->prefix}hgmh_jagdbezirk_meldegruppen jm ON e.id = jm.jagdbezirk_id
            LEFT JOIN {$this->meldegruppe_table} m ON jm.meldegruppe_id = m.id
            WHERE s.id = %d",
            $id
        );

        return $this->wpdb->get_row($sql);
    }

    /**
     * Create a new submission record
     *
     * Inserts a new submission into the database with required fields.
     *
     * @param array $data Submission data array with keys:
     *                    - wildart_id (int): ID of the wildart (game species)
     *                    - eigenjagdbezirk_id (int): ID of the eigenjagdbezirk (hunting district)
     *                    - meldegruppe_id (int): ID of the meldegruppe (reporting group)
     *                    - category (string): Category classification (e.g., 'AK1', 'AK2')
     *                    - harvest_date (string): Date and time of harvest (MySQL datetime format)
     *                    - submitted_by_user_id (int): WordPress user ID of submitter
     *                    - status (string, optional): Initial status (defaults to 'pending')
     * @return int|false New submission ID on success, false on failure
     */
    public function create($data) {
        // Prepare data for insertion
        $insert_data = array(
            'wildart_id'            => isset($data['wildart_id']) ? (int) $data['wildart_id'] : 0,
            'eigenjagdbezirk_id'    => isset($data['eigenjagdbezirk_id']) ? (int) $data['eigenjagdbezirk_id'] : 0,
            'category'              => isset($data['category']) ? sanitize_text_field($data['category']) : '',
            'harvest_date'          => isset($data['harvest_date']) ? sanitize_text_field($data['harvest_date']) : '',
            'wus_number'            => isset($data['wus_number']) ? sanitize_text_field($data['wus_number']) : null,
            'notes'                 => isset($data['notes']) ? sanitize_textarea_field($data['notes']) : null,
            'internal_note'         => isset($data['internal_note']) ? sanitize_textarea_field($data['internal_note']) : null,
            'submitted_by_user_id'  => isset($data['submitted_by_user_id']) ? (int) $data['submitted_by_user_id'] : 0,
            'submitted_by_email'    => isset($data['submitted_by_email']) ? sanitize_email($data['submitted_by_email']) : null,
            'status'                => isset($data['status']) ? sanitize_text_field($data['status']) : 'pending',
        );

        // Insert data with proper data types
        $result = $this->wpdb->insert(
            $this->submissions_table,
            $insert_data,
            array('%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
        );

        // Log error for debugging if WP_DEBUG is enabled
        if ($result === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository insert error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $result ? $this->wpdb->insert_id : false;
    }

    /**
     * Update an existing submission record
     *
     * Updates a submission record with the provided data.
     *
     * @param int $id Submission ID to update
     * @param array $data Submission data array with keys:
     *                    - wildart_id (int): ID of the wildart (game species)
     *                    - eigenjagdbezirk_id (int): ID of the eigenjagdbezirk (hunting district)
     *                    - meldegruppe_id (int): ID of the meldegruppe (reporting group)
     *                    - category (string): Category classification (e.g., 'AK1', 'AK2')
     *                    - harvest_date (string): Date and time of harvest (MySQL datetime format)
     *                    - submitted_by_user_id (int): WordPress user ID of submitter
     * @return bool True on success, false on failure
     */
    public function update($id, $data) {
        // Prepare data for update
        $update_data = array();
        $format = array();

        if (isset($data['wildart_id'])) {
            $update_data['wildart_id'] = (int) $data['wildart_id'];
            $format[] = '%d';
        }

        if (isset($data['eigenjagdbezirk_id'])) {
            $update_data['eigenjagdbezirk_id'] = (int) $data['eigenjagdbezirk_id'];
            $format[] = '%d';
        }

        if (isset($data['category'])) {
            $update_data['category'] = sanitize_text_field($data['category']);
            $format[] = '%s';
        }

        if (isset($data['harvest_date'])) {
            $update_data['harvest_date'] = sanitize_text_field($data['harvest_date']);
            $format[] = '%s';
        }

        if (isset($data['wus_number'])) {
            $update_data['wus_number'] = sanitize_text_field($data['wus_number']);
            $format[] = '%s';
        }

        if (isset($data['notes'])) {
            $update_data['notes'] = sanitize_textarea_field($data['notes']);
            $format[] = '%s';
        }

        if (isset($data['internal_note'])) {
            $update_data['internal_note'] = sanitize_textarea_field($data['internal_note']);
            $format[] = '%s';
        }

        if (isset($data['submitted_by_user_id'])) {
            $update_data['submitted_by_user_id'] = (int) $data['submitted_by_user_id'];
            $format[] = '%d';
        }

        // Return false if no data to update
        if (empty($update_data)) {
            return false;
        }

        // Update data with proper data types
        $result = $this->wpdb->update(
            $this->submissions_table,
            $update_data,
            array('id' => (int) $id),
            $format,
            array('%d')
        );

        // Log error for debugging if WP_DEBUG is enabled
        if ($result === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository update error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $result !== false;
    }

    /**
     * Delete a submission record
     *
     * Removes a submission from the database by ID.
     * Also behind the deprecated AHGMH_Database_Handler::delete_submission() (merged in Phase D:
     * same results on the fixtures; that method only lacked the WP_DEBUG error_log on failure).
     *
     * @param int $id Submission ID to delete
     * @return bool True on success, false on failure
     */
    public function delete($id) {
        // Delete record using prepared statement
        $result = $this->wpdb->delete(
            $this->submissions_table,
            array('id' => (int) $id),
            array('%d')
        );

        // Log error for debugging if WP_DEBUG is enabled
        if ($result === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository delete error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $result !== false;
    }

    /**
     * Get submissions for Obmann (district supervisor)
     *
     * Retrieves submissions filtered by the obmann's assigned meldegruppen.
     * Returns enriched data with joined reference tables.
     *
     * @param int $user_id WordPress user ID of the obmann
     * @param int|null $wildart_id Optional wildart ID to filter by
     * @param string|null $status Optional status to filter by
     * @return array Array of submission objects with enriched data
     */
    public function get_for_obmann($user_id, $wildart_id = null, $status = null) {
        if (!$user_id) {
            return array();
        }

        $junction_table_alias = $this->wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';

        // Start building the query
        $sql = "SELECT
                s.*,
                w.name as wildart_name,
                e.name as eigenjagdbezirk_name,
                m.name as meldegruppe_name
            FROM {$this->submissions_table} s
            LEFT JOIN {$this->wildart_table} w ON s.wildart_id = w.id
            LEFT JOIN {$this->eigenjagdbezirk_table} e ON s.eigenjagdbezirk_id = e.id
            LEFT JOIN {$junction_table_alias} jm2 ON e.id = jm2.jagdbezirk_id
            LEFT JOIN {$this->meldegruppe_table} m ON jm2.meldegruppe_id = m.id
            WHERE 1=1";

        $prepare_args = array();

        // Filter by obmann's assigned meldegruppen via junction table.
        // Also include submissions stored with eigenjagdbezirk_id=0 (wildarts without configured Jagdbezirke)
        // by matching on the wildart name against the user's meta keys.
        $usermeta_table = $this->wpdb->usermeta;
        $junction_table = $this->wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $meta_like = 'ahgmh_assigned_meldegruppe_%';

        $sql .= " AND (
            s.eigenjagdbezirk_id IN (
                SELECT ej.id
                FROM {$this->eigenjagdbezirk_table} ej
                INNER JOIN {$junction_table} jm ON ej.id = jm.jagdbezirk_id
                INNER JOIN {$this->meldegruppe_table} mg ON jm.meldegruppe_id = mg.id
                INNER JOIN {$usermeta_table} um ON mg.name = um.meta_value
                WHERE um.user_id = %d
                AND um.meta_key LIKE %s
            )
            OR (
                s.eigenjagdbezirk_id = 0
                AND s.wildart_id IN (
                    SELECT w.id
                    FROM {$this->wildart_table} w
                    INNER JOIN {$usermeta_table} um
                        ON um.meta_key = CONCAT('ahgmh_assigned_meldegruppe_', LOWER(w.name))
                    WHERE um.user_id = %d
                )
            )
        )";
        $prepare_args[] = (int) $user_id;
        $prepare_args[] = $meta_like;
        $prepare_args[] = (int) $user_id;

        // Apply optional wildart_id filter
        if ($wildart_id !== null) {
            $sql .= " AND s.wildart_id = %d";
            $prepare_args[] = (int) $wildart_id;
        }

        // Apply optional status filter
        if ($status !== null) {
            $sql .= " AND s.status = %s";
            $prepare_args[] = sanitize_text_field($status);
        }

        // Order by most recent first
        $sql .= " ORDER BY s.submitted_at DESC";

        // Prepare and execute query
        if (!empty($prepare_args)) {
            $sql = $this->wpdb->prepare($sql, $prepare_args);
        }

        $results = $this->wpdb->get_results($sql);

        // Log error for debugging if WP_DEBUG is enabled
        if ($results === null && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository get_for_obmann error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $results ? $results : array();
    }

    /**
     * Count submissions by status
     *
     * Returns the number of submissions with a specific status.
     * Optionally filters by obmann's assigned meldegruppen.
     *
     * @param string $status Status to count (e.g., 'pending', 'approved', 'rejected')
     * @param int|null $obmann_user_id Optional obmann user ID to filter by their meldegruppen
     * @return int Count of submissions matching the criteria
     */
    public function count_by_status($status, $obmann_user_id = null) {
        // Start building the query
        $sql = "SELECT COUNT(*) as count
            FROM {$this->submissions_table} s";

        $prepare_args = array();

        // Add obmann meldegruppen filter if user_id is provided
        if ($obmann_user_id !== null) {
            $usermeta_table = $this->wpdb->usermeta;
            $meta_like = 'ahgmh_assigned_meldegruppe_%';

            // Subquery to filter by obmann's assigned meldegruppen via junction table.
            // Also include eigenjagdbezirk_id=0 submissions for wildarts the user is assigned to.
            $junction_table = $this->wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
            $sql .= " WHERE (
                s.eigenjagdbezirk_id IN (
                    SELECT ej.id
                    FROM {$this->eigenjagdbezirk_table} ej
                    INNER JOIN {$junction_table} jm ON ej.id = jm.jagdbezirk_id
                    INNER JOIN {$this->meldegruppe_table} mg ON jm.meldegruppe_id = mg.id
                    INNER JOIN {$usermeta_table} um ON mg.name = um.meta_value
                    WHERE um.user_id = %d
                    AND um.meta_key LIKE %s
                )
                OR (
                    s.eigenjagdbezirk_id = 0
                    AND s.wildart_id IN (
                        SELECT w.id
                        FROM {$this->wildart_table} w
                        INNER JOIN {$usermeta_table} um
                            ON um.meta_key = CONCAT('ahgmh_assigned_meldegruppe_', LOWER(w.name))
                        WHERE um.user_id = %d
                    )
                )
            )";
            $prepare_args[] = (int) $obmann_user_id;
            $prepare_args[] = $meta_like;
            $prepare_args[] = (int) $obmann_user_id;

            // Add status filter with AND
            $sql .= " AND s.status = %s";
            $prepare_args[] = sanitize_text_field($status);
        } else {
            // No obmann filter, just count by status
            $sql .= " WHERE s.status = %s";
            $prepare_args[] = sanitize_text_field($status);
        }

        // Prepare and execute query
        if (!empty($prepare_args)) {
            $sql = $this->wpdb->prepare($sql, $prepare_args);
        }

        $result = $this->wpdb->get_var($sql);

        // Log error for debugging if WP_DEBUG is enabled
        if ($result === null && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository count_by_status error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $result !== null ? (int) $result : 0;
    }

    /**
     * Update submission status and related data
     *
     * Updates the status of a submission and optionally updates additional fields.
     * Automatically calculates and updates metrics based on business rules.
     *
     * @param int $id Submission ID to update
     * @param string $new_status New status value (e.g., 'pending', 'approved', 'rejected')
     * @param array $additional_data Optional additional fields to update (e.g., approved_at, approved_by_user_id, rejection_reason)
     * @return bool True on success, false on failure
     */
    public function update_status($id, $new_status, $additional_data = array()) {
        // Prepare data for update
        $update_data = array(
            'status' => sanitize_text_field($new_status)
        );
        $format = array('%s');

        // Add timestamp fields based on status change.
        // hgmh_submissions_v2 uses approved_at/approved_by_user_id/approval_comment
        // for both approvals and rejections (status column distinguishes them).
        if (in_array($new_status, array('approved', 'rejected'), true) && !isset($additional_data['approved_at'])) {
            $update_data['approved_at'] = current_time('mysql');
            $format[] = '%s';
        }

        // Process additional data fields
        if (!empty($additional_data)) {
            foreach ($additional_data as $key => $value) {
                // Sanitize and add each field
                if (is_int($value)) {
                    $update_data[$key] = (int) $value;
                    $format[] = '%d';
                } elseif (is_float($value)) {
                    $update_data[$key] = (float) $value;
                    $format[] = '%f';
                } else {
                    $update_data[$key] = sanitize_text_field($value);
                    $format[] = '%s';
                }
            }
        }

        // Update data with proper data types
        $result = $this->wpdb->update(
            $this->submissions_table,
            $update_data,
            array('id' => (int) $id),
            $format,
            array('%d')
        );

        // Log error for debugging if WP_DEBUG is enabled
        if ($result === false && defined('WP_DEBUG') && WP_DEBUG) {
            error_log('HGMH Submission Repository update_status error: ' . $this->wpdb->last_error);
            error_log('HGMH Submission Repository last query: ' . $this->wpdb->last_query);
        }

        return $result !== false;
    }

    // ------------------------------------------------------------------------------------------------
    // Moved from AHGMH_Database_Handler (Phase D). Bodies unchanged except $wpdb = $this->wpdb and
    // $this->submissions_table; the handler keeps @deprecated forwards.
    // ------------------------------------------------------------------------------------------------

    /**
     * Insert form submission into database.
     *
     * Unlike create(): takes the wildart and Jagdbezirk by name (game_species, eigenjagdbezirk) and
     * resolves their IDs, reads user_id/submitter_email, stores '' instead of NULL for empty optional
     * fields and defaults to status 'pending_email' and the current user.
     *
     * Accepts legacy field names (game_species, field1-field6) and maps them
     * to the normalized hgmh_submissions_v2 schema.
     *
     * Field mapping:
     *   game_species → wildart_id (looked up by name in hgmh_wildarten)
     * Expected keys: game_species, harvest_date, category, wus_number, notes,
     *   eigenjagdbezirk (name string, resolved to ID), internal_note, user_id,
     *   submitter_email, status.
     *
     * @param array $data Submission data
     * @return int|false Insert ID on success, false on error
     */
    public function create_from_names($data) {
        $wpdb = $this->wpdb;

        $wildarten_table        = $wpdb->prefix . 'hgmh_wildarten';
        $eigenjagdbezirke_table = $wpdb->prefix . 'hgmh_eigenjagdbezirke';

        // Resolve wildart_id by name
        $wildart_name = isset($data['game_species']) ? sanitize_text_field($data['game_species']) : '';
        $wildart_id   = 0;
        if ( $wildart_name ) {
            $wildart_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $wildarten_table WHERE name = %s AND is_active = 1",
                $wildart_name
            ) );
        }

        // Resolve eigenjagdbezirk_id by name (empty → 0 for wildarts without Jagdbezirke)
        $ejb_name = isset($data['eigenjagdbezirk']) ? sanitize_text_field($data['eigenjagdbezirk']) : '';
        $ejb_id   = 0;
        if ( $ejb_name ) {
            $ejb_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $eigenjagdbezirke_table WHERE name = %s AND is_active = 1",
                $ejb_name
            ) );
        }

        $insert_data = array(
            'wildart_id'           => $wildart_id,
            'eigenjagdbezirk_id'   => $ejb_id,
            'harvest_date'         => isset($data['harvest_date'])   ? sanitize_text_field($data['harvest_date'])      : '',
            'category'             => isset($data['category'])       ? sanitize_text_field($data['category'])          : '',
            'wus_number'           => isset($data['wus_number'])     ? sanitize_text_field($data['wus_number'])        : '',
            'notes'                => isset($data['notes'])          ? sanitize_textarea_field($data['notes'])         : '',
            'internal_note'        => isset($data['internal_note'])  ? sanitize_textarea_field($data['internal_note']) : '',
            'submitted_by_user_id' => isset($data['user_id'])        ? absint($data['user_id'])                        : get_current_user_id(),
            'submitted_by_email'   => isset($data['submitter_email']) ? sanitize_email($data['submitter_email'])       : '',
            'status'               => isset($data['status'])         ? sanitize_text_field($data['status'])            : 'pending_email',
        );

        $result = $wpdb->insert(
            $this->submissions_table,
            $insert_data,
            array('%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
        );

        if ( $result === false && defined('WP_DEBUG') && WP_DEBUG ) {
            error_log('AHGMH insert error: ' . $wpdb->last_error);
        }

        return $result ? $wpdb->insert_id : false;
    }

    /**
     * WHERE fragment restricting a query to statuses that count towards IST values.
     *
     * @param string $alias Table alias of the submissions table
     * @return string SQL snippet
     */
    public function counted_status_sql(string $alias = 's'): string {
        $statuses = "'" . implode("','", self::COUNTED_STATUSES) . "'";
        return "$alias.status IN ($statuses)";
    }

    /**
     * Shared JOIN fragment for enriched submission queries.
     *
     * @return string SQL snippet
     */
    private function submission_joins() {
        $wpdb = $this->wpdb;
        $w  = $wpdb->prefix . 'hgmh_wildarten';
        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';
        return "LEFT JOIN $w w ON s.wildart_id = w.id
                LEFT JOIN $e e ON s.eigenjagdbezirk_id = e.id
                LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
                LEFT JOIN $m m ON jm.meldegruppe_id = m.id";
    }

    /**
     * Get all form submissions
     *
     * @param int  $limit        Number of results (0 = unlimited)
     * @param int  $offset       Offset for pagination
     * @param bool $approved_only Only return approved submissions
     * @return array
     */
    public function get_submissions($limit = 10, $offset = 0, $approved_only = false) {
        $wpdb = $this->wpdb;

        $query = "SELECT s.*, w.name AS wildart_name, e.name AS eigenjagdbezirk_name, m.name AS meldegruppe_name
                  FROM $this->submissions_table s
                  " . $this->submission_joins();

        if ($approved_only) {
            $query .= " WHERE s.status = 'approved'";
        }

        $query .= " ORDER BY s.submitted_at DESC";

        if ($limit > 0) {
            $query .= $wpdb->prepare(" LIMIT %d OFFSET %d", $limit, $offset);
        }

        return $wpdb->get_results($query, ARRAY_A) ?: array();
    }

    /**
     * Get a single submission by ID
     *
     * Unlike find(): returns an associative array (ARRAY_A) instead of an object; same columns.
     *
     * @param int $id Submission ID
     * @return array|null
     */
    public function find_as_array($id) {
        $wpdb = $this->wpdb;

        $query = $wpdb->prepare(
            "SELECT s.*, w.name AS wildart_name, e.name AS eigenjagdbezirk_name, m.name AS meldegruppe_name
             FROM $this->submissions_table s
             " . $this->submission_joins() . "
             WHERE s.id = %d",
            $id
        );

        return $wpdb->get_row($query, ARRAY_A);
    }

    /**
     * Count total submissions
     *
     * Unlike count_by_status(): without $approved_only it counts every status; no obmann filter.
     *
     * @param bool $approved_only Only count approved submissions
     * @return int
     */
    public function count_submissions($approved_only = false) {
        $wpdb = $this->wpdb;

        $query = "SELECT COUNT(*) FROM $this->submissions_table";

        if ($approved_only) {
            $query .= " WHERE status = 'approved'";
        }

        return (int) $wpdb->get_var($query);
    }

    /**
     * Count submissions this month
     *
     * @return int Count of submissions this month
     */
    public function count_submissions_this_month() {
        $wpdb = $this->wpdb;

        $current_month = gmdate('m');
        $current_year  = gmdate('Y');

        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $this->submissions_table
             WHERE MONTH(submitted_at) = %s
             AND YEAR(submitted_at) = %s",
            $current_month, $current_year
        );

        return (int) $wpdb->get_var($query);
    }

    /**
     * Count active users (users who have submitted)
     *
     * @return int Count of active users
     */
    public function count_active_users() {
        $wpdb = $this->wpdb;

        $query = "SELECT COUNT(DISTINCT submitted_by_user_id) FROM $this->submissions_table WHERE submitted_by_user_id > 0";
        return (int) $wpdb->get_var($query);
    }

    /**
     * Count submissions by species and category
     *
     * @param string $species  Wildart name
     * @param string $category Category name
     * @return int Count of submissions
     */
    public function count_submissions_by_species_category($species, $category) {
        $wpdb = $this->wpdb;

        $w = $wpdb->prefix . 'hgmh_wildarten';

        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $this->submissions_table s
             INNER JOIN $w w ON s.wildart_id = w.id
             WHERE w.name = %s AND s.category = %s AND " . $this->counted_status_sql(),
            $species, $category
        );

        return (int) $wpdb->get_var($query);
    }

    /**
     * Update a submission
     *
     * Unlike update(): accepts any column (no whitelist), does not sanitize, skips null and ''
     * values (update() writes '') and returns false when nothing is left to write.
     *
     * @param int   $id   Submission ID
     * @param array $data Updated data (new schema field names)
     * @return bool
     */
    public function update_nonempty_fields($id, $data) {
        $wpdb = $this->wpdb;

        $integer_fields = array(
            'wildart_id', 'eigenjagdbezirk_id',
            'submitted_by_user_id', 'approved_by_user_id', 'time_to_approval',
        );

        $filtered_data = array();
        foreach ($data as $key => $value) {
            if ($value !== null && $value !== '') {
                $filtered_data[$key] = $value;
            }
        }

        if (empty($filtered_data)) {
            return false;
        }

        $formats = array();
        foreach ($filtered_data as $key => $value) {
            $formats[] = in_array($key, $integer_fields, true) ? '%d' : '%s';
        }

        $result = $wpdb->update(
            $this->submissions_table,
            $filtered_data,
            array('id' => $id),
            $formats,
            array('%d')
        );

        return $result !== false;
    }

    /**
     * Delete all submissions for a specific species
     *
     * @param string $species Wildart name
     * @return bool
     */
    public function delete_submissions_by_species($species) {
        $wpdb = $this->wpdb;

        $w = $wpdb->prefix . 'hgmh_wildarten';

        $wildart_id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $w WHERE name = %s",
            sanitize_text_field($species)
        ) );

        if ( ! $wildart_id ) {
            return false;
        }

        $result = $wpdb->delete(
            $this->submissions_table,
            array('wildart_id' => $wildart_id),
            array('%d')
        );

        return $result !== false;
    }

    /**
     * Get submission counts per category.
     * Only statuses in COUNTED_STATUSES are counted.
     *
     * @param string $species      Wildart name (optional)
     * @param string $meldegruppe  Meldegruppe name (optional)
     * @param string $jagdbezirk   Eigenjagdbezirk name (optional)
     * @return array category => count
     */
    public function get_category_counts($species = '', $meldegruppe = '', $jagdbezirk = '') {
        $wpdb = $this->wpdb;

        $w  = $wpdb->prefix . 'hgmh_wildarten';
        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        $query = "SELECT s.category, COUNT(*) as count
                  FROM $this->submissions_table s
                  LEFT JOIN $w w  ON s.wildart_id = w.id
                  LEFT JOIN $e e  ON s.eigenjagdbezirk_id = e.id
                  LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
                  LEFT JOIN $m m  ON jm.meldegruppe_id = m.id
                  WHERE s.category != '' AND " . $this->counted_status_sql();

        if (!empty($species)) {
            $query .= $wpdb->prepare(" AND w.name = %s", $species);
        }

        if (!empty($meldegruppe)) {
            $query .= $wpdb->prepare(" AND m.name = %s", $meldegruppe);
        }

        if (!empty($jagdbezirk)) {
            $query .= $wpdb->prepare(" AND e.name = %s", $jagdbezirk);
        }

        $query .= " GROUP BY s.category";
        $results = $wpdb->get_results($query, ARRAY_A);

        $counts = array();
        foreach ($results as $result) {
            $counts[$result['category']] = (int) $result['count'];
        }

        return $counts;
    }

    /**
     * Get submissions filtered by species
     *
     * @param int    $limit        Number of results (0 = unlimited)
     * @param int    $offset       Offset for pagination
     * @param string $species      Wildart name (optional)
     * @param bool   $approved_only Only return approved submissions
     * @return array
     */
    public function get_submissions_by_species($limit = 10, $offset = 0, $species = '', $approved_only = false) {
        $wpdb = $this->wpdb;

        $query = "SELECT s.*, w.name AS wildart_name, e.name AS eigenjagdbezirk_name, m.name AS meldegruppe_name
                  FROM $this->submissions_table s
                  " . $this->submission_joins();

        $where = array();

        if (!empty($species)) {
            $where[] = $wpdb->prepare("w.name = %s", $species);
        }

        if ($approved_only) {
            $where[] = "s.status = 'approved'";
        }

        if ($where) {
            $query .= " WHERE " . implode(" AND ", $where);
        }

        $query .= " ORDER BY s.submitted_at DESC";

        if ($limit > 0) {
            $query .= $wpdb->prepare(" LIMIT %d OFFSET %d", $limit, $offset);
        }

        return $wpdb->get_results($query, ARRAY_A) ?: array();
    }

    /**
     * Count submissions filtered by species
     *
     * @param string $species      Wildart name (optional)
     * @param bool   $approved_only Only count approved submissions
     * @return int
     */
    public function count_submissions_by_species($species = '', $approved_only = false) {
        $wpdb = $this->wpdb;

        $w = $wpdb->prefix . 'hgmh_wildarten';

        $query = "SELECT COUNT(*) FROM $this->submissions_table s
                  LEFT JOIN $w w ON s.wildart_id = w.id";

        $where = array();

        if (!empty($species)) {
            $where[] = $wpdb->prepare("w.name = %s", $species);
        }

        if ($approved_only) {
            $where[] = "s.status = 'approved'";
        }

        if ($where) {
            $query .= " WHERE " . implode(" AND ", $where);
        }

        return (int) $wpdb->get_var($query);
    }

    /**
     * Get submissions filtered by species and meldegruppe
     *
     * @param string $species      Wildart name
     * @param string $meldegruppe  Meldegruppe name
     * @param int    $limit        Number of results (0 = unlimited)
     * @param int    $offset       Offset for pagination
     * @param bool   $approved_only Only return approved submissions
     * @return array
     */
    public function get_submissions_by_species_and_meldegruppe($species, $meldegruppe, $limit = 10, $offset = 0, $approved_only = false) {
        $wpdb = $this->wpdb;

        if (empty($species) || empty($meldegruppe)) {
            return array();
        }

        $query = "SELECT s.*, w.name AS wildart_name, e.name AS eigenjagdbezirk_name, m.name AS meldegruppe_name
                  FROM $this->submissions_table s
                  " . $this->submission_joins() . "
                  WHERE w.name = %s AND m.name = %s";

        if ($approved_only) {
            $query .= " AND s.status = 'approved'";
        }

        $query .= " ORDER BY s.submitted_at DESC";

        if ($limit > 0) {
            $query .= $wpdb->prepare(" LIMIT %d OFFSET %d", $limit, $offset);
        }

        return $wpdb->get_results($wpdb->prepare($query, $species, $meldegruppe), ARRAY_A) ?: array();
    }

    /**
     * Count submissions filtered by species and meldegruppe
     *
     * @param string $species      Wildart name
     * @param string $meldegruppe  Meldegruppe name
     * @param bool   $approved_only Only count approved submissions
     * @return int
     */
    public function count_submissions_by_species_and_meldegruppe($species, $meldegruppe, $approved_only = false) {
        $wpdb = $this->wpdb;

        if (empty($species) || empty($meldegruppe)) {
            return 0;
        }

        $w  = $wpdb->prefix . 'hgmh_wildarten';
        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        $query = "SELECT COUNT(*)
                  FROM $this->submissions_table s
                  LEFT JOIN $w w  ON s.wildart_id = w.id
                  LEFT JOIN $e e  ON s.eigenjagdbezirk_id = e.id
                  LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
                  LEFT JOIN $m m  ON jm.meldegruppe_id = m.id
                  WHERE w.name = %s AND m.name = %s";

        if ($approved_only) {
            $query .= " AND s.status = 'approved'";
        }

        return (int) $wpdb->get_var($wpdb->prepare($query, $species, $meldegruppe));
    }

    /**
     * Get submissions filtered by meldegruppe only
     *
     * @param string $meldegruppe  Meldegruppe name
     * @param int    $limit        Number of results (0 = unlimited)
     * @param int    $offset       Offset for pagination
     * @param bool   $approved_only Only return approved submissions
     * @return array
     */
    public function get_submissions_by_meldegruppe($meldegruppe, $limit = 10, $offset = 0, $approved_only = false) {
        $wpdb = $this->wpdb;

        if (empty($meldegruppe)) {
            return array();
        }

        $query = "SELECT s.*, w.name AS wildart_name, e.name AS eigenjagdbezirk_name, m.name AS meldegruppe_name
                  FROM $this->submissions_table s
                  " . $this->submission_joins() . "
                  WHERE m.name = %s";

        if ($approved_only) {
            $query .= " AND s.status = 'approved'";
        }

        $query .= " ORDER BY s.submitted_at DESC";

        if ($limit > 0) {
            $query .= $wpdb->prepare(" LIMIT %d OFFSET %d", $limit, $offset);
        }

        return $wpdb->get_results($wpdb->prepare($query, $meldegruppe), ARRAY_A) ?: array();
    }

    /**
     * Count submissions filtered by meldegruppe only
     *
     * @param string $meldegruppe  Meldegruppe name
     * @param bool   $approved_only Only count approved submissions
     * @return int
     */
    public function count_submissions_by_meldegruppe($meldegruppe, $approved_only = false) {
        $wpdb = $this->wpdb;

        if (empty($meldegruppe)) {
            return 0;
        }

        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        $query = "SELECT COUNT(*)
                  FROM $this->submissions_table s
                  LEFT JOIN $e e  ON s.eigenjagdbezirk_id = e.id
                  LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
                  LEFT JOIN $m m  ON jm.meldegruppe_id = m.id
                  WHERE m.name = %s";

        if ($approved_only) {
            $query .= " AND s.status = 'approved'";
        }

        return (int) $wpdb->get_var($wpdb->prepare($query, $meldegruppe));
    }

    /**
     * Check if WUS number already exists in database
     *
     * @param string $wus_number The WUS number to check
     * @return bool True if WUS exists, false otherwise
     */
    public function check_wus_exists($wus_number) {
        $wpdb = $this->wpdb;

        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $this->submissions_table WHERE wus_number = %s",
            $wus_number
        ) );

        return (int) $count > 0;
    }

    /**
     * Delete all submissions (used when changing meldegruppen configuration)
     */
    public function delete_all_submissions() {
        $wpdb = $this->wpdb;
        
        $result = $wpdb->query("DELETE FROM $this->submissions_table");
        return $result !== false;
    }

    /**
     * Count submissions by species, category and meldegruppe
     * 
     * @param string $species Species name
     * @param string $category Category name
     * @param string $meldegruppe Meldegruppe name
     * @return int
     */
    public function count_submissions_by_species_category_meldegruppe($species, $category, $meldegruppe) {
        $wpdb = $this->wpdb;

        $w  = $wpdb->prefix . 'hgmh_wildarten';
        $e  = $wpdb->prefix . 'hgmh_eigenjagdbezirke';
        $jm = $wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen';
        $m  = $wpdb->prefix . 'hgmh_meldegruppen';

        return (int) $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*)
            FROM {$this->submissions_table} s
            LEFT JOIN $w w  ON s.wildart_id = w.id
            LEFT JOIN $e e  ON s.eigenjagdbezirk_id = e.id
            LEFT JOIN $jm jm ON e.id = jm.jagdbezirk_id
            LEFT JOIN $m m  ON jm.meldegruppe_id = m.id
            WHERE w.name = %s
              AND s.category = %s
              AND m.name = %s
              AND " . $this->counted_status_sql() . "
        ", sanitize_text_field($species), sanitize_text_field($category), sanitize_text_field($meldegruppe)));
    }

    /**
     * Count submissions this month by status
     *
     * @return array Array with counts per status
     */
    public function count_submissions_this_month_by_status() {
        $wpdb = $this->wpdb;

        $current_month = date('m');
        $current_year = date('Y');

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT status, COUNT(*) as count FROM $this->submissions_table
             WHERE MONTH(created_at) = %s
             AND YEAR(created_at) = %s
             GROUP BY status",
            $current_month, $current_year
        ));

        $status_counts = array(
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
            'total' => 0
        );

        foreach ($results as $row) {
            $status = strtolower($row->status);
            if (isset($status_counts[$status])) {
                $status_counts[$status] = (int) $row->count;
            }
            $status_counts['total'] += (int) $row->count;
        }

        return $status_counts;
    }

    /**
     * Count submissions last month
     *
     * @return int Count of submissions last month
     */
    public function count_submissions_last_month() {
        $wpdb = $this->wpdb;

        $last_month = date('m', strtotime('-1 month'));
        $last_month_year = date('Y', strtotime('-1 month'));

        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $this->submissions_table
             WHERE MONTH(created_at) = %s
             AND YEAR(created_at) = %s",
            $last_month, $last_month_year
        );

        $count = $wpdb->get_var($query);

        return (int) $count;
    }

    /**
     * Get status counts by species
     *
     * @return array Array with species as keys and status counts as values
     */
    public function get_status_counts_by_species() {
        $wpdb = $this->wpdb;

        $results = $wpdb->get_results(
            "SELECT game_species, status, COUNT(*) as count
             FROM $this->submissions_table
             GROUP BY game_species, status
             ORDER BY game_species, status"
        );

        $species_status = array();

        foreach ($results as $row) {
            $species = $row->game_species;
            $status = strtolower($row->status);

            if (!isset($species_status[$species])) {
                $species_status[$species] = array(
                    'pending' => 0,
                    'approved' => 0,
                    'rejected' => 0,
                    'total' => 0
                );
            }

            if (isset($species_status[$species][$status])) {
                $species_status[$species][$status] = (int) $row->count;
            }
            $species_status[$species]['total'] += (int) $row->count;
        }

        return $species_status;
    }
}
