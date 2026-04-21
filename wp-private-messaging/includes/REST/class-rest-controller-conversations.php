<?php
/**
 * REST controller: conversations.
 *
 * Handles the inbox list and conversation creation endpoints.
 *
 * Routes:
 *   GET  /wp-private-messaging/v1/conversations
 *   POST /wp-private-messaging/v1/conversations
 *   GET  /wp-private-messaging/v1/conversations/{id}
 *
 * @package WPM\PrivateMessaging\REST
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\REST;

use WPM\PrivateMessaging\Capabilities;
use WPM\PrivateMessaging\Messaging\Conversation;
use WPM\PrivateMessaging\Messaging\Inbox;
use WPM\PrivateMessaging\Messaging\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Conversation REST controller.
 *
 * @since 0.1.0
 */
class Controller_Conversations extends \WP_REST_Controller {

    /**
     * REST namespace.
     *
     * @since 0.1.0
     * @var   string
     */
    protected $namespace = 'wp-private-messaging/v1';

    /**
     * REST base.
     *
     * @since 0.1.0
     * @var   string
     */
    protected $rest_base = 'conversations';

    /**
     * Data layer instances.
     *
     * @since 0.1.0
     */
    private Conversation $conversations;
    private Message      $messages;
    private Inbox        $inbox;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->conversations = new Conversation();
        $this->messages      = new Message();
        $this->inbox         = new Inbox();
    }

    /**
     * Registers REST routes for this controller.
     *
     * @since 0.1.0
     */
    public function register_routes(): void {
        // Collection: GET /conversations, POST /conversations.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'get_items_permissions_check' ],
                    'args'                => [
                        'page'     => [
                            'description'       => __( 'Current page of the collection.', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'default'           => 1,
                            'minimum'           => 1,
                            'sanitize_callback' => 'absint',
                        ],
                        'per_page' => [
                            'description'       => __( 'Maximum conversations to return per page.', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'default'           => 20,
                            'minimum'           => 1,
                            'maximum'           => 50,
                            'sanitize_callback' => 'absint',
                        ],
                    ],
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ $this, 'create_item' ],
                    'permission_callback' => [ $this, 'create_item_permissions_check' ],
                    'args'                => [
                        'receiver_id' => [
                            'description'       => __( 'User ID of the message recipient.', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'required'          => true,
                            'minimum'           => 1,
                            'sanitize_callback' => 'absint',
                        ],
                        'content'     => [
                            'description'       => __( 'Message content.', 'wp-private-messaging' ),
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_textarea_field',
                        ],
                    ],
                ],
            ]
        );

        // Single item: GET /conversations/{id}.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_item' ],
                    'permission_callback' => [ $this, 'get_item_permissions_check' ],
                    'args'                => [
                        'id' => [
                            'description'       => __( 'Unique conversation ID.', 'wp-private-messaging' ),
                            'type'              => 'integer',
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ],
                    ],
                ],
            ]
        );
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    /**
     * Checks whether the current user can read conversations.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function get_items_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in() && current_user_can( Capabilities::READ_MESSAGE );
    }

    /**
     * Checks whether the current user can create (send) a conversation.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function create_item_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in() && current_user_can( Capabilities::SEND_MESSAGE );
    }

    /**
     * Checks whether the current user can read a single conversation.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function get_item_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in() && current_user_can( Capabilities::READ_MESSAGE );
    }

    // -------------------------------------------------------------------------
    // Endpoint callbacks
    // -------------------------------------------------------------------------

    /**
     * Returns the current user's conversation list (inbox).
     *
     * @since  0.1.0
     * @param  \WP_REST_Request  $request Full request data.
     * @return \WP_REST_Response          Paginated list of conversations.
     */
    public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
        $user_id  = get_current_user_id();
        $page     = absint( $request->get_param( 'page' ) );
        $per_page = absint( $request->get_param( 'per_page' ) );

        $result = $this->conversations->get_for_user( $user_id, $page, $per_page );

        $data = array_map(
            fn( $convo ) => $this->prepare_conversation( $convo, $user_id ),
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
     * Starts or continues a conversation by sending the first/next message.
     *
     * If a conversation already exists between the two users it is reused;
     * a new one is created otherwise.
     *
     * @since  0.1.0
     * @param  \WP_REST_Request        $request Full request data.
     * @return \WP_REST_Response|\WP_Error       201 with conversation + message, or error.
     */
    public function create_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $sender_id   = get_current_user_id();
        $receiver_id = absint( $request->get_param( 'receiver_id' ) );
        $content     = $request->get_param( 'content' ); // sanitize_textarea_field applied via args.

        $message = $this->messages->send( $sender_id, $receiver_id, $content );

        if ( is_wp_error( $message ) ) {
            return $message;
        }

        $conversation = $this->conversations->get_by_id(
            (int) $message->conversation_id,
            $sender_id
        );

        if ( is_wp_error( $conversation ) ) {
            return $conversation;
        }

        $response = rest_ensure_response(
            [
                'conversation' => $this->prepare_conversation( $conversation, $sender_id ),
                'message'      => $this->prepare_message( $message, $sender_id ),
            ]
        );

        $response->set_status( 201 );

        return $response;
    }

    /**
     * Returns a single conversation for the current user.
     *
     * Returns 404 if the conversation does not exist or the user is not
     * a participant (ownership check in Conversation::get_by_id).
     *
     * @since  0.1.0
     * @param  \WP_REST_Request        $request Full request data.
     * @return \WP_REST_Response|\WP_Error       Conversation data, or error.
     */
    public function get_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $user_id = get_current_user_id();
        $id      = absint( $request->get_param( 'id' ) );

        $conversation = $this->conversations->get_by_id( $id, $user_id );

        if ( is_wp_error( $conversation ) ) {
            return $conversation;
        }

        return rest_ensure_response( $this->prepare_conversation( $conversation, $user_id ) );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Shapes a raw conversation DB row into a REST response object.
     *
     * Resolves the "other" participant (the one who is not $current_user_id)
     * and attaches their display name and avatar URL. Attaches unread count.
     *
     * @since  0.1.0
     * @param  object $convo           Raw DB row from wpm_conversations.
     * @param  int    $current_user_id The requesting user.
     * @return array                   Shaped conversation data.
     */
    private function prepare_conversation( object $convo, int $current_user_id ): array {
        $other_id   = (int) $convo->participant_one_id === $current_user_id
            ? (int) $convo->participant_two_id
            : (int) $convo->participant_one_id;

        $other_user = get_userdata( $other_id );

        return [
            'id'                   => (int) $convo->id,
            'other_user'           => [
                'id'           => $other_id,
                'display_name' => $other_user ? esc_html( $other_user->display_name ) : '',
                'avatar_url'   => get_avatar_url( $other_id, [ 'size' => 48 ] ),
            ],
            'last_message_preview' => esc_html( (string) $convo->last_message_preview ),
            'last_message_at'      => $convo->last_message_at,
            'unread_count'         => $this->inbox->get_unread_count( $current_user_id ),
            'created_at'           => $convo->created_at,
        ];
    }

    /**
     * Shapes a raw message DB row into a REST response object.
     *
     * @since  0.1.0
     * @param  object $message         Raw DB row from wpm_messages.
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
}
