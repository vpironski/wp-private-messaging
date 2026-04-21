<?php
/**
 * Message data layer.
 *
 * Handles sending, fetching, and marking messages as read.
 * All user-supplied content is sanitized before storage and the caller's
 * identity is always resolved from get_current_user_id(), never from
 * request parameters.
 *
 * @package WPM\PrivateMessaging\Messaging
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Messaging;

defined( 'ABSPATH' ) || exit;

/**
 * Message CRUD and query methods.
 *
 * @since 0.1.0
 */
class Message {

    /**
     * Default messages per page for thread pagination.
     *
     * @since 0.1.0
     * @var   int
     */
    private const DEFAULT_PER_PAGE = 25;

    /**
     * Maximum messages per page (caps client-supplied values).
     *
     * @since 0.1.0
     * @var   int
     */
    private const MAX_PER_PAGE = 100;

    /**
     * Conversation data layer.
     *
     * @since 0.1.0
     * @var   Conversation
     */
    private Conversation $conversation;

    /**
     * Inbox cache layer.
     *
     * @since 0.1.0
     * @var   Inbox
     */
    private Inbox $inbox;

    /**
     * Constructor.
     *
     * @since 0.1.0
     * @param Conversation|null $conversation Optional: inject for testing.
     * @param Inbox|null        $inbox        Optional: inject for testing.
     */
    public function __construct( ?Conversation $conversation = null, ?Inbox $inbox = null ) {
        $this->conversation = $conversation ?? new Conversation();
        $this->inbox        = $inbox ?? new Inbox();
    }

    /**
     * Sends a private message from one user to another.
     *
     * Validates input, resolves or creates the conversation, inserts the
     * message, updates the conversation summary, and invalidates the
     * receiver's unread-count cache.
     *
     * @since  0.1.0
     * @param  int             $sender_id   The sending user's ID (from get_current_user_id()).
     * @param  int             $receiver_id The receiving user's ID.
     * @param  string          $raw_content Unsanitized message content from the request.
     * @return object|\WP_Error             The new message row on success, WP_Error on failure.
     */
    public function send( int $sender_id, int $receiver_id, string $raw_content ): object|\WP_Error {
        // ---- Validate -------------------------------------------------------

        if ( $sender_id === $receiver_id ) {
            return new \WP_Error(
                'wpm_self_message',
                __( 'You cannot send a message to yourself.', 'wp-private-messaging' ),
                [ 'status' => 400 ]
            );
        }

        if ( ! get_userdata( $receiver_id ) ) {
            return new \WP_Error(
                'wpm_invalid_receiver',
                __( 'The recipient does not exist.', 'wp-private-messaging' ),
                [ 'status' => 400 ]
            );
        }

        $content = sanitize_textarea_field( wp_unslash( $raw_content ) );

        if ( '' === $content ) {
            return new \WP_Error(
                'wpm_empty_content',
                __( 'Message content cannot be empty.', 'wp-private-messaging' ),
                [ 'status' => 400 ]
            );
        }

        // ---- Resolve conversation -------------------------------------------

        $conversation = $this->conversation->get_or_create( $sender_id, $receiver_id );

        if ( is_wp_error( $conversation ) ) {
            return $conversation;
        }

        $conversation_id = (int) $conversation->id;

        // ---- Insert message -------------------------------------------------

        global $wpdb;

        $inserted = $wpdb->insert(
            "{$wpdb->prefix}wpm_messages",
            [
                'conversation_id' => $conversation_id,
                'sender_id'       => $sender_id,
                'receiver_id'     => $receiver_id,
                'content'         => $content,
                'created_at'      => current_time( 'mysql', true ),
            ],
            [ '%d', '%d', '%d', '%s', '%s' ]
        );

        if ( ! $inserted ) {
            return new \WP_Error(
                'wpm_send_failed',
                __( 'The message could not be saved. Please try again.', 'wp-private-messaging' ),
                [ 'status' => 500 ]
            );
        }

        $message_id = $wpdb->insert_id;

        // ---- Update conversation summary ------------------------------------

        $this->conversation->update_last_message( $conversation_id, $message_id, $content );

        // ---- Invalidate receiver's unread cache ----------------------------

        $this->inbox->invalidate( $receiver_id );

        // ---- Fire action for extensibility ---------------------------------

        /**
         * Fires after a private message is successfully saved.
         *
         * @since 0.1.0
         * @param int $message_id      The new message ID.
         * @param int $conversation_id The conversation ID.
         * @param int $sender_id       The sender's user ID.
         */
        do_action( 'wpm_message_sent', $message_id, $conversation_id, $sender_id );

        // ---- Return the new message row ------------------------------------

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpm_messages WHERE id = %d",
                $message_id
            )
        );
    }

    /**
     * Returns messages for a conversation thread, paginated by cursor.
     *
     * Uses cursor-based pagination (WHERE id > $after_id) rather than OFFSET
     * to avoid performance degradation on long threads.
     *
     * The ownership check is performed via Conversation::get_by_id() which
     * verifies the requesting user is a participant — callers must pass the
     * user ID of the person making the request.
     *
     * @since  0.1.0
     * @param  int   $conversation_id Conversation to fetch messages from.
     * @param  int   $user_id         The requesting user (ownership check).
     * @param  int   $after_id        Cursor: return messages with id > this value. 0 = from start.
     * @param  int   $per_page        Messages per page (capped at MAX_PER_PAGE).
     * @return array|\WP_Error        {
     *     @type object[] $data       Message rows with content escaped via esc_html.
     *     @type array    $pagination {
     *         @type int  $per_page    Messages per page.
     *         @type bool $has_more    Whether more messages exist after this page.
     *         @type int  $next_cursor ID of the last returned message (use as after_id).
     *     }
     * }|\WP_Error On ownership failure.
     */
    public function get_for_conversation(
        int $conversation_id,
        int $user_id,
        int $after_id = 0,
        int $per_page = self::DEFAULT_PER_PAGE
    ): array|\WP_Error {
        // Ownership check — returns WP_Error if user is not a participant.
        $ownership = $this->conversation->get_by_id( $conversation_id, $user_id );
        if ( is_wp_error( $ownership ) ) {
            return $ownership;
        }

        $per_page = min( max( 1, $per_page ), self::MAX_PER_PAGE );

        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, conversation_id, sender_id, receiver_id, content, read_at, created_at
                 FROM {$wpdb->prefix}wpm_messages
                 WHERE conversation_id     = %d
                   AND id                 > %d
                   AND deleted_by_sender   = 0
                   AND deleted_by_receiver = 0
                 ORDER BY id ASC
                 LIMIT %d",
                $conversation_id,
                $after_id,
                $per_page + 1 // Fetch one extra to determine has_more.
            )
        );

        $has_more = count( $rows ) > $per_page;
        if ( $has_more ) {
            array_pop( $rows );
        }

        // Escape content at output boundary — defense in depth even in JSON.
        foreach ( $rows as $row ) {
            $row->content = esc_html( $row->content );
        }

        $next_cursor = ! empty( $rows ) ? (int) end( $rows )->id : $after_id;

        return [
            'data'       => $rows,
            'pagination' => [
                'per_page'    => $per_page,
                'has_more'    => $has_more,
                'next_cursor' => $next_cursor,
            ],
        ];
    }

    /**
     * Marks all unread messages in a conversation as read for the given user.
     *
     * Idempotent — safe to call multiple times. Only updates rows where
     * read_at IS NULL to avoid unnecessary writes on repeat calls.
     *
     * @since 0.1.0
     * @param int $conversation_id Conversation ID.
     * @param int $user_id         The user marking messages as read (the receiver).
     */
    public function mark_read( int $conversation_id, int $user_id ): void {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}wpm_messages
                 SET    read_at = %s
                 WHERE  conversation_id = %d
                   AND  receiver_id     = %d
                   AND  read_at        IS NULL",
                current_time( 'mysql', true ),
                $conversation_id,
                $user_id
            )
        );

        $this->inbox->invalidate( $user_id );

        /**
         * Fires after messages in a conversation are marked as read.
         *
         * @since 0.1.0
         * @param int $conversation_id The conversation ID.
         * @param int $user_id         The user who read the messages.
         */
        do_action( 'wpm_messages_read', $conversation_id, $user_id );
    }
}
