<?php
/**
 * Integration test: which submission statuses count towards IST values
 *
 * Rule (see AHGMH_Database_Handler::COUNTED_STATUSES):
 * - approved and verified-but-not-yet-moderated submissions count
 * - unverified public submissions (pending_email) and rejected ones do not
 *
 * Covers get_category_counts() (form lock, summary, REST, dashboard),
 * count_submissions_by_species_category() and
 * count_submissions_by_species_category_meldegruppe() (admin limits view).
 *
 * Usage: wp eval-file wp-content/plugins/abschussplan-hgmh/tests/test-ist-counts.php
 *
 * WARNING: This script creates test data in the database and removes it again.
 * Run only in development/staging environments!
 */

if (!defined('ABSPATH')) {
    require_once(__DIR__ . '/../../../../wp-load.php');
}

if (!class_exists('AHGMH_Database_Handler')) {
    die("ERROR: AHGMH_Database_Handler class not found. Is the plugin activated?\n");
}

// wp eval-file runs this file inside a function, so declare the tracker global explicitly
global $test_results;
$test_results = [
    'passed' => 0,
    'failed' => 0,
];

/**
 * Log test result
 */
function ist_log_test($name, $expected, $actual) {
    global $test_results;

    $passed = ($expected === $actual);
    printf("[%s] %s\n", $passed ? '✓ PASS' : '✗ FAIL', $name);
    if (!$passed) {
        printf("    → expected %s, got %s\n", var_export($expected, true), var_export($actual, true));
    }

    $test_results[$passed ? 'passed' : 'failed']++;
}

global $wpdb;
$database = new AHGMH_Database_Handler();

$suffix      = substr(md5(uniqid('', true)), 0, 8);
$wildart     = 'IST-Test-Wildart-' . $suffix;
$meldegruppe = 'IST-Test-Gruppe-' . $suffix;
$jagdbezirk  = 'IST-Test-Bezirk-' . $suffix;
$category    = 'Testkategorie';

// -----------------------------------------------------------------------------
// SETUP
// -----------------------------------------------------------------------------
$wpdb->insert($wpdb->prefix . 'hgmh_wildarten', ['name' => $wildart]);
$wildart_id = (int) $wpdb->insert_id;

$wpdb->insert($wpdb->prefix . 'hgmh_meldegruppen', ['wildart_id' => $wildart_id, 'name' => $meldegruppe]);
$meldegruppe_id = (int) $wpdb->insert_id;

$wpdb->insert($wpdb->prefix . 'hgmh_eigenjagdbezirke', ['meldegruppe_id' => $meldegruppe_id, 'name' => $jagdbezirk]);
$jagdbezirk_id = (int) $wpdb->insert_id;

$wpdb->insert($wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen', ['jagdbezirk_id' => $jagdbezirk_id, 'meldegruppe_id' => $meldegruppe_id]);

if (!$wildart_id || !$meldegruppe_id || !$jagdbezirk_id) {
    die("ERROR: Could not create test fixtures: {$wpdb->last_error}\n");
}

// One submission per status; only the first five are expected to count
$statuses_counting = ['approved', 'pending', 'pending_approval', 'email_verified', 'verified'];
$statuses = ['approved', 'pending', 'pending_approval', 'email_verified', 'verified', 'pending_email', 'rejected'];
$submission_ids = [];
foreach ($statuses as $status) {
    $wpdb->insert($database->get_table_name(), [
        'wildart_id'         => $wildart_id,
        'eigenjagdbezirk_id' => $jagdbezirk_id,
        'category'           => $category,
        'harvest_date'       => current_time('mysql'),
        'status'             => $status,
    ]);
    $submission_ids[] = (int) $wpdb->insert_id;
}

// approved, pending, pending_approval, email_verified, verified
$expected = 5;

echo "========================================\n";
echo "IST COUNT TESTS\n";
echo "========================================\n\n";

// -----------------------------------------------------------------------------
// TESTS
// -----------------------------------------------------------------------------
$counted_statuses = defined('AHGMH_Database_Handler::COUNTED_STATUSES') ? AHGMH_Database_Handler::COUNTED_STATUSES : [];
ist_log_test('COUNTED_STATUSES contains exactly the counting statuses', $statuses_counting, $counted_statuses);

$counts = $database->get_category_counts($wildart);
ist_log_test('get_category_counts() by species', $expected, $counts[$category] ?? 0);

$counts = $database->get_category_counts($wildart, $meldegruppe);
ist_log_test('get_category_counts() by species + meldegruppe', $expected, $counts[$category] ?? 0);

$counts = $database->get_category_counts($wildart, '', $jagdbezirk);
ist_log_test('get_category_counts() by species + jagdbezirk', $expected, $counts[$category] ?? 0);

ist_log_test(
    'count_submissions_by_species_category()',
    $expected,
    $database->count_submissions_by_species_category($wildart, $category)
);

ist_log_test(
    'count_submissions_by_species_category_meldegruppe()',
    $expected,
    $database->count_submissions_by_species_category_meldegruppe($wildart, $category, $meldegruppe)
);

// Approving a pending submission must not change the IST value
$wpdb->update($database->get_table_name(), ['status' => 'approved'], ['id' => $submission_ids[1]]);
$counts = $database->get_category_counts($wildart);
ist_log_test('approving a pending submission keeps IST unchanged', $expected, $counts[$category] ?? 0);

// Rejecting a submission must lower the IST value
$wpdb->update($database->get_table_name(), ['status' => 'rejected'], ['id' => $submission_ids[0]]);
$counts = $database->get_category_counts($wildart);
ist_log_test('rejecting a submission lowers IST by one', $expected - 1, $counts[$category] ?? 0);

// Verifying an email submission must raise the IST value
$wpdb->update($database->get_table_name(), ['status' => 'pending'], ['id' => $submission_ids[5]]);
$counts = $database->get_category_counts($wildart);
ist_log_test('verifying a pending_email submission raises IST by one', $expected, $counts[$category] ?? 0);

// -----------------------------------------------------------------------------
// CLEANUP
// -----------------------------------------------------------------------------
foreach ($submission_ids as $id) {
    $wpdb->delete($database->get_table_name(), ['id' => $id], ['%d']);
}
$wpdb->delete($wpdb->prefix . 'hgmh_jagdbezirk_meldegruppen', ['jagdbezirk_id' => $jagdbezirk_id], ['%d']);
$wpdb->delete($wpdb->prefix . 'hgmh_eigenjagdbezirke', ['id' => $jagdbezirk_id], ['%d']);
$wpdb->delete($wpdb->prefix . 'hgmh_meldegruppen', ['id' => $meldegruppe_id], ['%d']);
$wpdb->delete($wpdb->prefix . 'hgmh_wildarten', ['id' => $wildart_id], ['%d']);
echo "\n✓ Cleaned up test data\n\n";

// -----------------------------------------------------------------------------
// TEST SUMMARY
// -----------------------------------------------------------------------------
$total_tests = $test_results['passed'] + $test_results['failed'];
echo "Total Tests: {$total_tests}\n";
echo "Passed: {$test_results['passed']}\n";
echo "Failed: {$test_results['failed']}\n";

exit($test_results['failed'] === 0 ? 0 : 1);
