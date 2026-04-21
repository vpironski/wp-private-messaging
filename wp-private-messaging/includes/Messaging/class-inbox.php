<?php
/**
 * Inbox — unread count cache layer.
 *
 * Wraps the unread-count query behind a transient so the badge in the UI
 * is served from cache on every request. Invalidation is called explicitly
 * by Message::send() and Message::mark_read().
 *
 * @package WPM\PrivateMessaging\Messaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Messaging;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the unread message count for a user.
 *
 * @since 0.1.0
 */
class Inbox {

    /**
     * Transient TTL in seconds. Acts as a safety net for missed invalidations.
     * With Redis object cache this is effectively a soft expiry — invalidation
     * is synchronous and the TTL rarely triggers in practice.
     *
     * @since 0.1.0
     * @var   int
     */
    private const CACHE_TTL = 60;

    /**
     * Returns the number of unread messages for the given user.
     *
     * Served from a transient on cache hit. Falls back to a COUNT(*) query
     * on cache miss and repopulates the cache.
     *
     * @since  0.1.0
     * @param  int $user_id WordPress user ID.
     * @return int           Number of unread messages (0 or more).
     */
    public function get_unread_count( int $user_id ): int {
        $key   = $this->cache_key( $user_id );
        $count = get_transient( $key );

        if ( false !== $count ) {
            return (int) $count;
        }

        global $wpdb;

        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$wpdb->prefix}wpm_messages
                 WHERE receiver_id          = %d
                   AND read_at             IS NULL
                   AND deleted_by_receiver  = 0",
                $user_id
            )
        );

        set_transient( $key, $count, self::CACHE_TTL );

        return $count;
    }

    /**
     * Invalidates the unread-count cache for the given user.
     *
     * Must be called after any operation that changes the unread state:
     * - A new message is sent to this user.
     * - This user marks messages as read.
     *
     * @since 0.1.0
     * @param int $user_id WordPress user ID.
     */
    public function invalidate( int $user_id ): void {
        delete_transient( $this->cache_key( $user_id ) );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Returns the transient key for the given user.
     *
     * @since  0.1.0
     * @param  int    $user_id WordPress user ID.
     * @return string          Transient key (≤ 172 chars, safely within WP limit).
     */
    private function cache_key( int $user_id ): string {
        return 'wpm_unread_' . $user_id;
    }
}
