<?php
/**
 * Custom capability definitions and role management.
 *
 * Defines the two plugin capabilities and handles adding / removing them
 * from WordPress roles on activation and uninstall.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging;

defined( 'ABSPATH' ) || exit;

/**
 * Manages plugin-specific capabilities.
 *
 * Capabilities
 * ------------
 * wpm_send_message  — allowed to initiate and send private messages.
 *                     Granted by default to all roles that have `read`.
 * wpm_read_message  — allowed to read received messages.
 *                     Granted by default to all roles that have `read`.
 *
 * Admins may remove either capability from a specific role via the
 * plugin settings page or a role-editor plugin (e.g. Members, User Role Editor).
 *
 * @since 0.1.0
 */
class Capabilities {

    /**
     * Capability: send private messages.
     *
     * @since 0.1.0
     * @var   string
     */
    public const SEND_MESSAGE = 'wpm_send_message';

    /**
     * Capability: read received private messages.
     *
     * @since 0.1.0
     * @var   string
     */
    public const READ_MESSAGE = 'wpm_read_message';

    /**
     * Grants plugin capabilities to every role that already has `read`.
     *
     * Called on plugin activation. Safe to call multiple times — `add_cap`
     * is idempotent.
     *
     * @since 0.1.0
     */
    public static function add_caps(): void {
        foreach ( wp_roles()->roles as $slug => $_ ) {
            $role = get_role( $slug );

            if ( ! $role || ! $role->has_cap( 'read' ) ) {
                continue;
            }

            $role->add_cap( self::SEND_MESSAGE );
            $role->add_cap( self::READ_MESSAGE );
        }
    }

    /**
     * Removes plugin capabilities from all roles.
     *
     * Called from uninstall.php. Leaves role definitions otherwise intact.
     *
     * @since 0.1.0
     */
    public static function remove_caps(): void {
        foreach ( array_keys( wp_roles()->roles ) as $slug ) {
            $role = get_role( $slug );

            if ( ! $role ) {
                continue;
            }

            $role->remove_cap( self::SEND_MESSAGE );
            $role->remove_cap( self::READ_MESSAGE );
        }
    }
}
