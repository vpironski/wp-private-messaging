<?php
/**
 * Conversation data layer.
 *
 * Handles all database reads and writes for the wpm_conversations table.
 * A conversation is uniquely identified by the canonical ordered pair
 * (min(user_a, user_b), max(user_a, user_b)), ensuring no duplicate
 * conversations can exist between the same two users.
 *
 * @package WPM\PrivateMessaging\Messaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Messaging;

defined( 'ABSPATH' ) || exit;

/**
 * Conversation CRUD and query methods.
 *
 * @since 0.1.0
 */
class Conversation {

    /**
     * Default number of conversations per page in inbox listings.
     *
     * @since 0.1.0
     * @var   int
     */
    private const DEFAULT_PER_PAGE = 20;

    /**
     * Maximum conversations per page (caps client-supplied values).
     *
     * @since 0.1.0
     * @var   int
     */
    private const MAX_PER_PAGE = 50;

    /**
     * Retrieves an existing conversation between two users, or creates one.
     *
     * The pair is stored in canonical order (min, max) so the UNIQUE KEY
     * on (participant_one_id, participant_two_id) is always satisfied.
     * Uses SELECT-then-INSERT rather than INSERT … ON DUPLICATE KEY to stay
     * compatible with $wpdb and avoid query builder surprises.
     *
     * @since  0.1.0
     * @param  int             $user_a First participant user ID.
     * @param  int             $user_b Second participant user ID.
     * @return object|\WP_Error        Conversation row on success, WP_Error on failure.
     */
    public function get_or_create( int $user_a, int $user_b ): object|\WP_Error {
        global $wpdb;

        $one = min( $user_a, $user_b );
        $two = max( $user_a, $user_b );

        // Look for an existing conversation first.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$wpdb->prefix}wpm_conversations
                 WHERE participant_one_id = %d
                   AND participant_two_id = %d",
                $one,
                $two
            )
        );

        if ( $row ) {
            return $row;
        }

        // Create a new conversation.
        $inserted = $wpdb->insert(
            "{$wpdb->prefix}wpm_conversations",
            [
                'participant_one_id' => $one,
                'participant_two_id' => $two,
                'created_at'         => current_time( 'mysql', true ),
            ],
            [ '%d', '%d', '%s' ]
        );

        if ( ! $inserted ) {
            return new \WP_Error(
                'wpm_conversation_create_failed',
                __( 'Could not create conversation.', 'wp-private-messaging' )
            );
        }

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpm_conversations WHERE id = %d",
                $wpdb->insert_id
            )
        );
    }

    /**
     * Returns all conversations for a user, ordered by most recent message.
     *
     * A user is a participant when they are either participant_one_id or
     * participant_two_id. Conversations with no messages yet are included
     * (last_message_at IS NULL sorts last).
     *
     * @since  0.1.0
     * @param  int   $user_id  The user whose inbox to fetch.
     * @param  int   $page     1-based page number.
     * @param  int   $per_page Rows per page (capped at MAX_PER_PAGE).
     * @return array           {
     *     @type object[] $data       Conversation rows.
     *     @type array    $pagination {
     *         @type int  $page     Current page.
     *         @type int  $per_page Rows per page.
     *         @type bool $has_more Whether another page exists.
     *     }
     * }
     */
    public function get_for_user( int $user_id, int $page = 1, int $per_page = self::DEFAULT_PER_PAGE ): array {
        global $wpdb;

        $per_page = min( max( 1, $per_page ), self::MAX_PER_PAGE );
        $page     = max( 1, $page );
        $offset   = ( $page - 1 ) * $per_page;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                 FROM {$wpdb->prefix}wpm_conversations
                 WHERE participant_one_id = %d
                    OR participant_two_id = %d
                 ORDER BY last_message_at DESC, id DESC
                 LIMIT %d OFFSET %d",
                $user_id,
                $user_id,
                $per_page + 1, // Fetch one extra to determine has_more.
                $offset
            )
        );

        $has_more = count( $rows ) > $per_page;
        if ( $has_more ) {
            array_pop( $rows ); // Remove the extra row.
        }

        return [
            'data'       => $rows,
            'pagination' => [
                'page'     => $page,
                'per_page' => $per_page,
                'has_more' => $has_more,
            ],
        ];
    }

    /**
     * Returns a single conversation, verifying the user is a participant.
     *
     * This ownership check is the primary IDOR guard for all message
     * operations — callers should always go through this method before
     * reading or writing messages for a conversation.
     *
     * @since  0.1.0
     * @param  int             $id      Conversation ID.
     * @param  int             $user_id The user requesting access.
     * @return object|\WP_Error         Conversation row, or WP_Error if not found
     *                                  or the user is not a participant.
     */
    public function get_by_id( int $id, int $user_id ): object|\WP_Error {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$wpdb->prefix}wpm_conversations
                 WHERE id = %d
                   AND ( participant_one_id = %d OR participant_two_id = %d )",
                $id,
                $user_id,
                $user_id
            )
        );

        if ( ! $row ) {
            return new \WP_Error(
                'wpm_not_found',
                __( 'Conversation not found.', 'wp-private-messaging' ),
                [ 'status' => 404 ]
            );
        }

        return $row;
    }

    /**
     * Updates the conversation summary columns after a message is sent.
     *
     * Called internally by Message::send() — not intended for direct use.
     *
     * @since 0.1.0
     * @param int    $conversation_id   Conversation to update.
     * @param int    $message_id        ID of the newly inserted message.
     * @param string $content_sanitized Sanitized message content (for preview).
     */
    public function update_last_message( int $conversation_id, int $message_id, string $content_sanitized ): void {
        global $wpdb;

        $preview = mb_substr( $content_sanitized, 0, 120 );

        $wpdb->update(
            "{$wpdb->prefix}wpm_conversations",
            [
                'last_message_id'      => $message_id,
                'last_message_at'      => current_time( 'mysql', true ),
                'last_message_preview' => $preview,
            ],
            [ 'id' => $conversation_id ],
            [ '%d', '%s', '%s' ],
            [ '%d' ]
        );
    }
}
