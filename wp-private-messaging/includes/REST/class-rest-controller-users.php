<?php
/**
 * REST controller: user search.
 *
 * Provides a lightweight user-search endpoint for the "new conversation"
 * autocomplete. Returns only safe, public-facing fields — no emails, no
 * login names, no password hashes.
 *
 * Routes:
 *   GET /wp-private-messaging/v1/users/search?q={term}
 *
 * @package WPM\PrivateMessaging\REST
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\REST;

defined( 'ABSPATH' ) || exit;

/**
 * User search REST controller.
 *
 * @since 0.1.0
 */
class Controller_Users extends \WP_REST_Controller {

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
    protected $rest_base = 'users';

    /**
     * Minimum character length for a search query.
     *
     * Prevents full-table scans on every keystroke.
     *
     * @since 0.1.0
     * @var   int
     */
    private const MIN_QUERY_LENGTH = 2;

    /**
     * Maximum results returned per search.
     *
     * @since 0.1.0
     * @var   int
     */
    private const MAX_RESULTS = 10;

    /**
     * Registers REST routes for this controller.
     *
     * @since 0.1.0
     */
    public function register_routes(): void {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/search',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'get_items' ],
                    'permission_callback' => [ $this, 'get_items_permissions_check' ],
                    'args'                => [
                        'q' => [
                            'description'       => __( 'Search term (minimum 2 characters).', 'wp-private-messaging' ),
                            'type'              => 'string',
                            'required'          => true,
                            'minLength'         => self::MIN_QUERY_LENGTH,
                            'sanitize_callback' => 'sanitize_text_field',
                            'validate_callback' => static function ( string $value ): bool|string {
                                if ( mb_strlen( trim( $value ) ) < self::MIN_QUERY_LENGTH ) {
                                    return __( 'Search term must be at least 2 characters.', 'wp-private-messaging' );
                                }
                                return true;
                            },
                        ],
                    ],
                ],
            ]
        );
    }

    // -------------------------------------------------------------------------
    // Permission callback
    // -------------------------------------------------------------------------

    /**
     * Checks whether the current user can search for other users.
     *
     * Any logged-in user may search — this is a read-only, non-sensitive
     * endpoint that returns only display names and avatars.
     *
     * @since  0.1.0
     * @return bool True if allowed.
     */
    public function get_items_permissions_check( \WP_REST_Request $request ): bool {
        return is_user_logged_in();
    }

    // -------------------------------------------------------------------------
    // Endpoint callback
    // -------------------------------------------------------------------------

    /**
     * Returns users matching the search term.
     *
     * Searches display_name and user_login. Always excludes the current user
     * from results. Returns at most MAX_RESULTS entries.
     *
     * @since  0.1.0
     * @param  \WP_REST_Request $request Full request data.
     * @return \WP_REST_Response         Array of matching users.
     */
    public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
        $current_user_id = get_current_user_id();
        $q               = sanitize_text_field( $request->get_param( 'q' ) );

        $users = get_users(
            [
                'search'         => '*' . $q . '*',
                'search_columns' => [ 'display_name', 'user_login' ],
                'exclude'        => [ $current_user_id ],
                'number'         => self::MAX_RESULTS,
                'fields'         => [ 'ID', 'display_name' ],
                'orderby'        => 'display_name',
                'order'          => 'ASC',
            ]
        );

        $data = array_map( [ $this, 'prepare_user' ], $users );

        return rest_ensure_response( [ 'data' => array_values( $data ) ] );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Shapes a user object into a safe REST response array.
     *
     * Only exposes public-facing data: ID, display name, and avatar URL.
     * Never exposes user_login, user_email, or any meta.
     *
     * @since  0.1.0
     * @param  object $user Partial user object ({ID, display_name}).
     * @return array        Shaped user data.
     */
    private function prepare_user( object $user ): array {
        return [
            'id'           => (int) $user->ID,
            'display_name' => esc_html( $user->display_name ),
            'avatar_url'   => get_avatar_url( (int) $user->ID, [ 'size' => 48 ] ),
        ];
    }
}
