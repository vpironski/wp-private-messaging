<?php
/**
 * Frontend controller.
 *
 * Registers the [wpm_inbox] shortcode, the wpm_conversation query var,
 * and all frontend assets. Determines whether to render the inbox list
 * or a conversation thread based on the query var.
 *
 * @package WPM\PrivateMessaging\Frontend
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Frontend;

use WPM\PrivateMessaging\Messaging\Conversation;
use WPM\PrivateMessaging\Messaging\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend class.
 *
 * @since 0.1.0
 */
class Frontend {

    /**
     * Registers all frontend hooks and the shortcode.
     *
     * @since 0.1.0
     */
    public function register(): void {
        add_filter( 'query_vars', [ $this, 'add_query_vars' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );
        add_shortcode( 'wpm_inbox', [ $this, 'render_shortcode' ] );
    }

    /**
     * Adds wpm_conversation to WP's recognised query vars.
     *
     * Without this, get_query_var('wpm_conversation') always returns ''.
     *
     * @since  0.1.0
     * @param  string[] $vars Existing query vars.
     * @return string[]       Updated query vars.
     */
    public function add_query_vars( array $vars ): array {
        $vars[] = 'wpm_conversation';
        return $vars;
    }

    /**
     * Registers (but does not enqueue) all frontend CSS and JS.
     *
     * Actual enqueueing happens inside render_shortcode() so assets are only
     * loaded on pages that actually contain the shortcode.
     *
     * @since 0.1.0
     */
    public function register_assets(): void {
        wp_register_style(
            'wpm-frontend',
            WPM_PLUGIN_URL . 'assets/css/wpm-frontend.css',
            [],
            WPM_VERSION
        );

        // wpm-api must load first — inbox and conversation depend on it.
        wp_register_script(
            'wpm-api',
            WPM_PLUGIN_URL . 'assets/js/wpm-api.js',
            [],
            WPM_VERSION,
            [ 'in_footer' => true ]
        );

        wp_register_script(
            'wpm-inbox',
            WPM_PLUGIN_URL . 'assets/js/wpm-inbox.js',
            [ 'wpm-api' ],
            WPM_VERSION,
            [ 'in_footer' => true ]
        );

        wp_register_script(
            'wpm-conversation',
            WPM_PLUGIN_URL . 'assets/js/wpm-conversation.js',
            [ 'wpm-api' ],
            WPM_VERSION,
            [ 'in_footer' => true ]
        );
    }

    /**
     * Renders the [wpm_inbox] shortcode.
     *
     * Shows a login prompt for unauthenticated visitors. Otherwise renders
     * the inbox list or a conversation thread depending on the wpm_conversation
     * query var.
     *
     * @since  0.1.0
     * @return string HTML output.
     */
    public function render_shortcode(): string {
        if ( ! is_user_logged_in() ) {
            return '<p class="wpm-notice">' .
                esc_html__( 'Please log in to view your messages.', 'wp-private-messaging' ) .
                '</p>';
        }

        $user_id         = get_current_user_id();
        $conversation_id = absint( get_query_var( 'wpm_conversation', 0 ) );

        // Enqueue shared assets.
        wp_enqueue_style( 'wpm-frontend' );
        wp_enqueue_script( 'wpm-api' );
        wp_localize_script(
            'wpm-api',
            'wpmData',
            [
                'restUrl'        => rest_url( 'wp-private-messaging/v1/' ),
                'nonce'          => wp_create_nonce( 'wp_rest' ),
                'currentUserId'  => $user_id,
                'pollInterval'   => 3000,
                'conversationId' => $conversation_id,
            ]
        );

        ob_start();

        if ( $conversation_id > 0 ) {
            wp_enqueue_script( 'wpm-conversation' );
            $this->render_conversation( $user_id, $conversation_id );
        } else {
            wp_enqueue_script( 'wpm-inbox' );
            $this->render_inbox( $user_id );
        }

        return (string) ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // Private renderers
    // -------------------------------------------------------------------------

    /**
     * Renders the inbox (conversation list) view.
     *
     * @since 0.1.0
     * @param int $user_id The current user.
     */
    private function render_inbox( int $user_id ): void {
        $convo_layer   = new Conversation();
        $result        = $convo_layer->get_for_user( $user_id );
        $conversations = $result['data'];

        // Pre-resolve other-participant data so the template stays thin.
        $items = array_map(
            function ( object $convo ) use ( $user_id ): array {
                global $wpdb;

                $other_id   = (int) $convo->participant_one_id === $user_id
                    ? (int) $convo->participant_two_id
                    : (int) $convo->participant_one_id;
                $other_user = get_userdata( $other_id );

                // Per-conversation unread count.
                $unread = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*)
                         FROM {$wpdb->prefix}wpm_messages
                         WHERE conversation_id    = %d
                           AND receiver_id        = %d
                           AND read_at           IS NULL
                           AND deleted_by_receiver = 0",
                        (int) $convo->id,
                        $user_id
                    )
                );

                return [
                    'id'           => (int) $convo->id,
                    'other_id'     => $other_id,
                    'display_name' => $other_user ? $other_user->display_name : '',
                    'avatar_url'   => get_avatar_url( $other_id, [ 'size' => 48 ] ),
                    'preview'      => (string) $convo->last_message_preview,
                    'last_at'      => (string) $convo->last_message_at,
                    'unread'       => $unread,
                ];
            },
            $conversations
        );

        include WPM_PLUGIN_DIR . 'templates/inbox.php';
    }

    /**
     * Renders the conversation thread view.
     *
     * @since 0.1.0
     * @param int $user_id         The current user.
     * @param int $conversation_id The conversation to display.
     */
    private function render_conversation( int $user_id, int $conversation_id ): void {
        $convo_layer  = new Conversation();
        $conversation = $convo_layer->get_by_id( $conversation_id, $user_id );

        if ( is_wp_error( $conversation ) ) {
            echo '<p class="wpm-notice">' .
                esc_html__( 'Conversation not found.', 'wp-private-messaging' ) .
                '</p>';
            return;
        }

        // Other participant.
        $other_id   = (int) $conversation->participant_one_id === $user_id
            ? (int) $conversation->participant_two_id
            : (int) $conversation->participant_one_id;
        $other_user = get_userdata( $other_id );

        // Load the last 50 messages for the initial server-side render.
        $msg_layer      = new Message();
        $msg_result     = $msg_layer->get_for_conversation( $conversation_id, $user_id, 0, 50 );
        $messages       = is_wp_error( $msg_result ) ? [] : $msg_result['data'];
        $last_message_id = ! empty( $messages ) ? (int) end( $messages )->id : 0;

        // Back-link to the inbox (same page, no query var).
        $inbox_url = remove_query_arg( 'wpm_conversation' );

        include WPM_PLUGIN_DIR . 'templates/conversation.php';
    }
}
