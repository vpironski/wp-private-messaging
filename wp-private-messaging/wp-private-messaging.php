<?php
/**
 * Plugin Name:       WP Private Messaging
 * Plugin URI:        https://github.com/vpironski/wp-private-messaging
 * Description:       1-to-1 private messaging between registered WordPress users.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      8.2
 * Author:            Vihren Pironski
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-private-messaging
 * Domain Path:       /languages
 *
 * @package WPM\PrivateMessaging
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------

define( 'WPM_VERSION',     '0.1.0' );
define( 'WPM_DB_VERSION',  1 );
define( 'WPM_PLUGIN_FILE', __FILE__ );
define( 'WPM_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'WPM_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------

$autoloader = WPM_PLUGIN_DIR . 'vendor/autoload.php';

if ( ! file_exists( $autoloader ) ) {
    // Show a clear admin notice when the autoloader is missing.
    add_action(
        'admin_notices',
        static function (): void {
            echo '<div class="notice notice-error"><p>' .
                esc_html__(
                    'WP Private Messaging: Autoloader not found. Run "composer install" inside the plugin directory.',
                    'wp-private-messaging'
                ) .
                '</p></div>';
        }
    );
    return;
}

require_once $autoloader;

// -------------------------------------------------------------------------
// Activation / deactivation hooks
// Must be registered directly in the main plugin file, not inside a hook.
// -------------------------------------------------------------------------

register_activation_hook(
    __FILE__,
    [ \WPM\PrivateMessaging\Activator::class, 'activate' ]
);

register_deactivation_hook(
    __FILE__,
    [ \WPM\PrivateMessaging\Deactivator::class, 'deactivate' ]
);

// -------------------------------------------------------------------------
// Boot
// -------------------------------------------------------------------------

add_action(
    'plugins_loaded',
    static function (): void {
        ( new \WPM\PrivateMessaging\Plugin() )->boot();
    }
);
