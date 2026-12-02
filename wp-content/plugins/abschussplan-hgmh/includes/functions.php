<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
|--------------------------------------------------------------------------
| Utility function: status badge (used in limit tables)
|--------------------------------------------------------------------------
|
| Returns an HTML badge indicating fulfilment against a quota.
|
| Test: Call ahgmh_status_badge( 45, 50 ) -- expect a green badge.
|       Call ahgmh_status_badge( 95, 50 ) -- expect a red/exceeded badge.
*/
if ( ! function_exists( 'ahgmh_get_status_badge_fallback' ) ) {
    /**
     * Render a coloured status badge comparing current vs. limit.
     *
     * @param int $current Current count.
     * @param int $limit   Allowed limit.
     * @return string HTML badge markup.
     */
    function ahgmh_get_status_badge_fallback( $current, $limit ) {
        if ( 0 === (int) $limit ) {
            return '<span class="status-badge status-unknown">-</span>';
        }

        $percentage = ( $current / $limit ) * 100;

        if ( $percentage >= 110 ) {
            return '<span class="status-badge status-exceeded">' . esc_html( round( $percentage, 1 ) . '%' ) . '</span>';
        } elseif ( $percentage >= 95 ) {
            return '<span class="status-badge status-critical">' . esc_html( round( $percentage, 1 ) . '%' ) . '</span>';
        } elseif ( $percentage >= 80 ) {
            return '<span class="status-badge status-warning">' . esc_html( round( $percentage, 1 ) . '%' ) . '</span>';
        }

        return '<span class="status-badge status-good">' . esc_html( round( $percentage, 1 ) . '%' ) . '</span>';
    }
}

/*
|--------------------------------------------------------------------------
| Global accessor function
|--------------------------------------------------------------------------
*/

/**
 * Return the main plugin singleton.
 *
 * @return Abschussplan_HGMH
 */
function abschussplan_hgmh() {
    return Abschussplan_HGMH::get_instance();
}

/*
|--------------------------------------------------------------------------
| Cron: activity-log cleanup
|--------------------------------------------------------------------------
|
| Test: Wait for the daily cron to fire and verify that activity-log rows
|       older than 90 days have been removed.
*/
add_action( 'ahgmh_activity_log_cleanup_hook', 'ahgmh_activity_log_cleanup_cron' );
/**
 * Cron callback -- remove old activity-log entries.
 */
function ahgmh_activity_log_cleanup_cron() {
    $logger = new AHGMH_Activity_Logger();
    $logger->cleanup_old_logs( 90 );
}

add_action( 'wp', 'ahgmh_schedule_activity_log_cleanup' );
/**
 * Ensure the daily activity-log cleanup cron is scheduled.
 */
function ahgmh_schedule_activity_log_cleanup() {
    if ( ! wp_next_scheduled( 'ahgmh_activity_log_cleanup_hook' ) ) {
        wp_schedule_event( time(), 'daily', 'ahgmh_activity_log_cleanup_hook' );
    }
}

register_deactivation_hook( AHGMH_PLUGIN_FILE, 'ahgmh_clear_activity_log_cleanup' );
/**
 * Remove the activity-log cleanup cron on deactivation.
 */
function ahgmh_clear_activity_log_cleanup() {
    $timestamp = wp_next_scheduled( 'ahgmh_activity_log_cleanup_hook' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'ahgmh_activity_log_cleanup_hook' );
    }
}
