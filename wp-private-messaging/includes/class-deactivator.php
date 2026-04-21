<?php
/**
 * Plugin deactivation handler.
 *
 * Runs when the plugin is deactivated via the WordPress admin. Cleans up
 * scheduled events. Does NOT remove data — that is reserved for uninstall.php.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin deactivation.
 *
 * @since 0.1.0
 */
class Deactivator {

    /**
     * Runs on plugin deactivation.
     *
     * Clears all scheduled cron events registered by this plugin and flushes
     * rewrite rules. Data and capabilities are left intact so that
     * reactivation restores the plugin to its previous state without data loss.
     *
     * @since 0.1.0
     */
    public static function deactivate(): void {
        self::clear_scheduled_events();
        flush_rewrite_rules();
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Unschedules all cron events registered by this plugin.
     *
     * Add a `wp_unschedule_event` call here for each hook registered in
     * Activator or via the add-cron-job skill.
     *
     * @since 0.1.0
     */
    private static function clear_scheduled_events(): void {
        // Example (uncomment when cron jobs are added):
        // $timestamp = wp_next_scheduled( 'wpm_cleanup_old_messages' );
        // if ( $timestamp ) {
        //     wp_unschedule_event( $timestamp, 'wpm_cleanup_old_messages' );
        // }
    }
}
