<?php
/**
 * Uninstall routine.
 *
 * Runs only when the plugin is deleted from the WordPress admin.
 * Drops custom tables, removes all plugin options, and cleans up transients.
 *
 * @package WPM\PrivateMessaging
 */

// Guard: WP only sets this constant during a genuine uninstall request.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Remove custom capabilities from all roles before dropping tables.
$roles = wp_roles()->roles;
foreach ( array_keys( $roles ) as $role_slug ) {
    $role = get_role( $role_slug );
    if ( $role ) {
        $role->remove_cap( 'wpm_send_message' );
        $role->remove_cap( 'wpm_read_message' );
    }
}

// Drop custom tables — messages first (references conversations).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpm_messages" );      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpm_conversations" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
// phpcs:enable

// Remove plugin options.
delete_option( 'wpm_db_version' );
delete_option( 'wpm_settings' );

// Remove all plugin transients (unread counts, etc.).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE %s
            OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_wpm_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_wpm_' ) . '%'
    )
);
