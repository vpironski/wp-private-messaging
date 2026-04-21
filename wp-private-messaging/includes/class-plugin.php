<?php
/**
 * Core plugin class.
 *
 * Boots the plugin on `plugins_loaded`: handles schema upgrades and registers
 * all hooks for REST, AJAX, frontend, admin, and cron components.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 *
 * @since 0.1.0
 */
class Plugin {

    /**
     * Boots the plugin.
     *
     * Called on the `plugins_loaded` action. Runs pending database migrations
     * (handles the upgrade case where WP replaced plugin files but the
     * activation hook did not re-fire), then registers all component hooks.
     *
     * @since 0.1.0
     */
    public function boot(): void {
        $this->maybe_migrate();
        $this->load_textdomain();

        $this->register_rest_routes();
        $this->register_frontend();
    }

    /**
     * Registers all REST API routes.
     *
     * @since 0.1.0
     */
    private function register_rest_routes(): void {
        add_action(
            'rest_api_init',
            static function (): void {
                ( new REST\Controller_Conversations() )->register_routes();
                ( new REST\Controller_Messages() )->register_routes();
                ( new REST\Controller_Users() )->register_routes();
            }
        );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Runs pending database migrations if the stored schema version is behind
     * the current code version.
     *
     * The option lookup is cached by WP's options API, so this check adds
     * negligible overhead on every request.
     *
     * @since 0.1.0
     */
    private function maybe_migrate(): void {
        if ( (int) get_option( 'wpm_db_version', 0 ) < WPM_DB_VERSION ) {
            ( new Database\Migrator() )->run();
        }
    }

    /**
     * Registers the frontend shortcode and assets.
     *
     * @since 0.1.0
     */
    private function register_frontend(): void {
        ( new Frontend\Frontend() )->register();
    }

    /**
     * Loads the plugin text domain for translations.
     *
     * @since 0.1.0
     */
    private function load_textdomain(): void {
        load_plugin_textdomain(
            'wp-private-messaging',
            false,
            dirname( plugin_basename( WPM_PLUGIN_FILE ) ) . '/languages'
        );
    }
}
