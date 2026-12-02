<?php
/**
 * Dashboard Service Class
 * Data gathering for the dashboard page and the WordPress dashboard widget
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AHGMH_Dashboard_Service {

    /**
     * Get dashboard statistics
     */
    public function get_dashboard_stats() {
        $submission_repo = new HGMH_Submission_Repository();

        $total_submissions = $submission_repo->count_submissions();
        $submissions_this_month = $submission_repo->count_submissions_this_month();
        $submissions_last_month = $submission_repo->count_submissions_last_month();
        $this_month_by_status = $submission_repo->count_submissions_this_month_by_status();
        $active_users = $submission_repo->count_active_users();
        $species = get_option('ahgmh_species', array('Rotwild', 'Damwild'));
        $species_progress = $this->get_species_progress();
        $recent_submissions = $submission_repo->get_submissions(5, 0);
        $category_counts = $submission_repo->get_category_counts();
        $species_status_counts = $submission_repo->get_status_counts_by_species();

        // Get species statistics
        $species_stats = array();
        foreach ($species as $species_name) {
            $species_stats[$species_name] = $submission_repo->count_submissions_by_species($species_name);
        }

        // Calculate month comparison
        $month_change = 0;
        $month_change_percent = 0;
        if ($submissions_last_month > 0) {
            $month_change = $submissions_this_month - $submissions_last_month;
            $month_change_percent = round(($month_change / $submissions_last_month) * 100, 1);
        }

        return array(
            'total_submissions' => $total_submissions,
            'submissions_this_month' => $submissions_this_month,
            'submissions_last_month' => $submissions_last_month,
            'this_month_by_status' => $this_month_by_status,
            'month_change' => $month_change,
            'month_change_percent' => $month_change_percent,
            'active_users' => $active_users,
            'species_count' => count($species),
            'species_progress' => $species_progress,
            'recent_submissions' => $recent_submissions,
            'category_counts' => $category_counts,
            'species_stats' => $species_stats,
            'species_status_counts' => $species_status_counts
        );
    }

    /**
     * Get species progress data
     */
    private function get_species_progress() {
        $species = get_option('ahgmh_species', array('Rotwild', 'Damwild'));
        $progress_data = array();
        $submission_repo = new HGMH_Submission_Repository();
        
        foreach ($species as $species_name) {
            $categories = get_option('ahgmh_categories', array());
            $total_limit = 0;
            $total_current = 0;
            
            foreach ($categories as $category) {
                $limit_key = 'abschuss_category_limits_' . sanitize_key($species_name);
                $limits = get_option($limit_key, array());
                $limit = isset($limits[$category]) ? intval($limits[$category]) : 0;
                
                $current = $submission_repo->count_submissions_by_species_category($species_name, $category);
                
                $total_limit += $limit;
                $total_current += $current;
            }
            
            $percentage = $total_limit > 0 ? round(($total_current / $total_limit) * 100, 1) : 0;
            
            $progress_data[] = array(
                'species' => $species_name,
                'current' => $total_current,
                'limit' => $total_limit,
                'percentage' => $percentage
            );
        }
        
        return $progress_data;
    }

    /**
     * Get plugin information from plugin header
     */
    public function get_plugin_info() {
        $plugin_file = AHGMH_PLUGIN_DIR . 'abschussplan-hgmh.php';
        $plugin_data = get_file_data($plugin_file, array(
            'name' => 'Plugin Name',
            'version' => 'Version',
            'plugin_uri' => 'Plugin URI',
            'description' => 'Description',
            'author' => 'Author',
            'author_uri' => 'Author URI',
            'requires_wp' => 'Requires at least',
            'tested_up_to' => 'Tested up to',
            'requires_php' => 'Requires PHP',
            'update_uri' => 'Update URI'
        ));

        return array(
            'name' => $plugin_data['name'],
            'version' => defined('AHGMH_PLUGIN_VERSION') ? AHGMH_PLUGIN_VERSION : $plugin_data['version'],
            'plugin_uri' => $plugin_data['plugin_uri'],
            'description' => $plugin_data['description'],
            'author' => $plugin_data['author'],
            'author_uri' => $plugin_data['author_uri'],
            'requires_wp' => $plugin_data['requires_wp'],
            'tested_up_to' => $plugin_data['tested_up_to'],
            'requires_php' => $plugin_data['requires_php'],
            'github_repo' => 'https://github.com/foe05/pr25_one',
            'github_issues' => 'https://github.com/foe05/pr25_one/issues',
            'db_version' => defined('AHGMH_DB_VERSION') ? AHGMH_DB_VERSION : get_option('ahgmh_db_version', 'N/A'),
            'wp_version' => get_bloginfo('version'),
            'php_version' => phpversion()
        );
    }

    /**
     * Get last submission information for dashboard
     */
    public function get_last_submission_info() {
        $submission_repo = new HGMH_Submission_Repository();
        
        // Get most recent submission
        $recent_submissions = $submission_repo->get_submissions(1, 0);
        
        if (!empty($recent_submissions)) {
            $last_submission = $recent_submissions[0];
            return array(
                'wus_number' => $last_submission['field3'],
                'date' => $last_submission['field1'], // Abschussdatum
                'species' => $last_submission['game_species']
            );
        }
        
        return null;
    }
}
