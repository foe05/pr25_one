<?php
/**
 * Table Display Class
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class for displaying form submissions in a table
 */
class AHGMH_Table_Display {
    /**
     * Constructor
     */
    public function __construct() {
        // Register shortcode for displaying submissions table
        add_shortcode('ahgmh_submissions', array($this, 'render_table'));
    }

    /**
     * Render the submissions table using shortcode
     *
     * @param array $atts Shortcode attributes
     * @return string HTML output of the table
     */
    public function render_table($atts) {
        // Parse shortcode attributes
        $atts = shortcode_atts(
            array(
                'limit' => 10, // Default number of entries to show
                'page' => 1,   // Default page
            ),
            $atts,
            'ahgmh_submissions'
        );

        // Convert to integers and check URL parameters
        $limit = isset($_GET['ahgmh_limit']) ? max(1, intval($_GET['ahgmh_limit'])) : intval($atts['limit']);
        $page = isset($_GET['ahgmh_page']) ? max(1, intval($_GET['ahgmh_page'])) : max(1, intval($atts['page']));
        $offset = ($page - 1) * $limit;

        // Get submission repository
        $submission_repo = new HGMH_Submission_Repository();

        // Bug #13b & #14: Only show approved submissions in public views
        // This shortcode (ahgmh_submissions) is a legacy public shortcode
        // that requires filtering by approved status
        $submissions = $submission_repo->get_submissions($limit, $offset, true);

        // Get total count (only approved)
        $total_submissions = $submission_repo->count_submissions(true);
        
        // Calculate pagination
        $total_pages = ceil($total_submissions / $limit);

        // Start output buffer
        ob_start();
        
        // Include template
        include AHGMH_PLUGIN_DIR . 'templates/table-template.php';
        
        // Return the output
        return ob_get_clean();
    }
}
