<?php
/**
 * Plugin activation handler.
 *
 * Runs once when the plugin is activated via the WordPress admin. Responsible
 * for creating database tables, registering capabilities, and any one-time
 * setup that must happen before the plugin can be used.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin activation.
 *
 * @since 0.1.0
 */
class Activator {

    /**
     * Runs on plugin activation.
     *
     * Executes database migrations, registers capabilities, and flushes
     * rewrite rules so any custom endpoints are registered correctly.
     *
     * @since 0.1.0
     */
    public static function activate(): void {
        // Ensure all tables are created / up to date.
        ( new Database\Migrator() )->run();

        // Grant custom capabilities to the appropriate roles.
        Capabilities::add_caps();

        // Flush rewrite rules after registering any custom post types or endpoints.
        // We do this last so that all hooks have had a chance to run.
        flush_rewrite_rules();
    }
}
