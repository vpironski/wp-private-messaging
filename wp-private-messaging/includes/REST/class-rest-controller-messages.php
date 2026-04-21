<?php
/**
 * REST controller: messages within a conversation.
 *
 * Handles fetching the message thread, sending new messages, and marking
 * messages as read for a specific conversation.
 *
 * Routes:
 *   GET  /wp-private-messaging/v1/conversations/{id}/messages
 *   POST /wp-private-messaging/v1/conversations/{id}/messages
 *   POST /wp-private-messaging/v1/conversations/{id}/messages/read
 *
 * @package WPM\PrivateMessaging\REST
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\REST;

use WPM\PrivateMessaging\Capabilities;
use WPM\PrivateMessaging\Messaging\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Messages REST controller.
 *
 * @since 0.1.0
 */
class Controller_Messages extends \WP_REST_Controller {

    /**
     * REST namespace.
     *
     * @since 0.1.0
     * @var   string
     */
    protected $namespace = 'wp-private-messaging/v1';

    /**
     * REST base — includes the parent conversation ID parameter.
     *
     * @since 0.1.0
     * @var   string
     */
    protected $rest_base = 'conversations/(?P<conversation_id>[\d]+)/messages';

    /**
     * Message data layer.
     *
     * @since 0.1.0
     * @var   Message
     */
    private Message $messages;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->messages = new Message();
    }

    /**
     * Registers REST routes for this controller.
     *
     * @since 0.1.0
     */
    public function register_routes(): void {
        // GET /conversations/{id}/messages  — fetch thread.
        // POST /conversations/{id}/messages — send a message.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'get_items_permissions_check' ],
                    'args'                => [
                        'conversation_id' => $this->conversation_id_arg(),
                        'after_id'        => [
                            'description'       => __( 'Return only messages with an ID greater than this value (cursor pagination).', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'default'           => 0,
                            'minimum'           => 0,
                            'sanitize_callback' => 'absint',
                        ],
                        'per_page'        => [
                            'description'       => __( 'Maximum messages to return.', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'default'           => 25,
                            'minimum'           => 1,
                            'maximum'           => 100,
                            'sanitize_callback' => 'absint',
                        ],
                    ],
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                    'args'                => [
                        'conversation_id' => $this->conversation_id_arg(),
                        'content'         => [
                            'description'       => __( 'Message content.', 'wp-private-messaging' ),
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_textarea_field',
                        ],
                    ],
                ],
            ]
        );

        // POST /conversations/{id}/messages/read — mark thread as read.
        register_rest_route(
            $this->namespace,
            '/conversations/(?P<conversation_id>[\d]+)/messages/read',
            [
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'mark_read' ],
                    'permission_callback' => [ $this, 'get_items_permissions_check' ],
                    'args'                => [
                        'conversation_id' => $this->conversation_id_arg(),
                    ],
                ],
            ]
        );
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    /**
     * Checks whether the current user can read messages.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function get_items_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in() && current_user_can( Capabilities::READ_MESSAGE );
    }

    /**
     * Checks whether the current user can send messages.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function create_item_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in() && current_user_can( Capabilities::SEND_MESSAGE );
    }

    // -------------------------------------------------------------------------
    // Endpoint callbacks
    // -------------------------------------------------------------------------

    /**
     * Returns paginated messages for a conversation thread.
     *
     * Uses cursor-based pagination: pass the `after_id` of the last seen
     * message to fetch the next page. The ownership check is performed inside
     * Message::get_for_conversation() via Conversation::get_by_id().
     *
     * @since  0.1.0
     * @param  \WP_REST_Request        $request Full request data.
     * @return \WP_REST_Response|\WP_Error       Paginated message list, or error.
     */
    public function get_items( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $user_id         = get_current_user_id();
        $conversation_id = absint( $request->get_param( 'conversation_id' ) );
        $after_id        = absint( $request->get_param( 'after_id' ) );
        $per_page        = absint( $request->get_param( 'per_page' ) );

        $result = $this->messages->get_for_conversation(
            $conversation_id,
            $user_id,
            $after_id,
            $per_page
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $data = array_map(
            fn( $msg ) => $this->prepare_message( $msg, $user_id ),
            $result['data']
        );

        return rest_ensure_response(
            [
                'data'       => $data,
                'pagination' => $result['pagination'],
            ]
        );
    }

    /**
     * Sends a new message in an existing conversation.
     *
     * Resolves the receiver from the conversation record — the client only
     * needs to supply content. The sender is always get_current_user_id().
     *
     * @since  0.1.0
     * @param  \WP_REST_Request        $request Full request data.
     * @return \WP_REST_Response|\WP_Error       201 with the new message, or error.
     */
    public function create_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $sender_id       = get_current_user_id();
        $conversation_id = absint( $request->get_param( 'conversation_id' ) );
        $content         = $request->get_param( 'content' );

        // Resolve receiver from the conversation — never trust a client-supplied ID.
        $receiver_id = $this->resolve_receiver( $conversation_id, $sender_id );

        if ( is_wp_error( $receiver_id ) ) {
            return $receiver_id;
        }

        $message = $this->messages->send( $sender_id, $receiver_id, $content );

        if ( is_wp_error( $message ) ) {
            return $message;
        }

        $response = rest_ensure_response( $this->prepare_message( $message, $sender_id ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Marks all unread messages in a conversation as read for the current user.
     *
     * Idempotent — safe to call repeatedly (e.g., on every focus event).
     *
     * @since  0.1.0
     * @param  \WP_REST_Request        $request Full request data.
     * @return \WP_REST_Response|\WP_Error       Empty 200 response, or error.
     */
    public function mark_read( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $user_id         = get_current_user_id();
        $conversation_id = absint( $request->get_param( 'conversation_id' ) );

        // Ownership check: user must be a participant.
        $ownership = ( new \WPM\PrivateMessaging\Messaging\Conversation() )
            ->get_by_id( $conversation_id, $user_id );

        if ( is_wp_error( $ownership ) ) {
            return $ownership;
        }

        $this->messages->mark_read( $conversation_id, $user_id );

        return rest_ensure_response( [ 'marked_read' => true ] );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Resolves the receiver ID from the conversation record.
     *
     * The receiver is the participant who is NOT the current sender. This
     * prevents the client from supplying a forged receiver_id.
     *
     * @since  0.1.0
     * @param  int             $conversation_id Conversation to inspect.
     * @param  int             $sender_id       The current user (sender).
     * @return int|\WP_Error                    Receiver user ID, or WP_Error.
     */
    private function resolve_receiver( int $conversation_id, int $sender_id ): int|\WP_Error {
        $conversation = ( new \WPM\PrivateMessaging\Messaging\Conversation() )
            ->get_by_id( $conversation_id, $sender_id );

        if ( is_wp_error( $conversation ) ) {
            return $conversation;
        }

        return (int) $conversation->participant_one_id === $sender_id
            ? (int) $conversation->participant_two_id
            : (int) $conversation->participant_one_id;
    }

    /**
     * Shapes a raw message DB row into a REST response object.
     *
     * @since  0.1.0
     * @param  object $message         Raw DB row.
     * @param  int    $current_user_id The requesting user.
     * @return array                   Shaped message data.
     */
    private function prepare_message( object $message, int $current_user_id ): array {
        return [
            'id'              => (int) $message->id,
            'conversation_id' => (int) $message->conversation_id,
            'sender_id'       => (int) $message->sender_id,
            'receiver_id'     => (int) $message->receiver_id,
            'content'         => esc_html( $message->content ),
            'is_mine'         => (int) $message->sender_id === $current_user_id,
            'read_at'         => $message->read_at,
            'created_at'      => $message->created_at,
        ];
    }

    /**
     * Returns the standard argument definition for the conversation_id URL param.
     *
     * @since  0.1.0
     * @return array Argument definition.
     */
    private function conversation_id_arg(): array {
        return [
            'description'       => __( 'Unique conversation ID.', 'wp-private-messaging' ),
            'type'              => 'integer',
            'required'          => true,
            'minimum'           => 1,
            'sanitize_callback' => 'absint',
        ];
    }
}
