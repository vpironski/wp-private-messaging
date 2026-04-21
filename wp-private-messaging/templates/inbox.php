<?php
/**
 * Template: inbox (conversation list).
 *
 * Variables provided by Frontend::render_inbox():
 *   $items  array[]  Pre-resolved conversation rows (see Frontend for shape).
 *   $user_id  int    Current user ID.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wpm-wrap">

    <div class="wpm-inbox-header">
        <h2 class="wpm-inbox-title"><?php esc_html_e( 'Messages', 'wp-private-messaging' ); ?></h2>
        <button class="wpm-btn wpm-btn--new" id="wpm-new-msg-btn" aria-expanded="false" aria-controls="wpm-new-msg-panel">
            <?php esc_html_e( '+ New Message', 'wp-private-messaging' ); ?>
        </button>
    </div>

    <?php /* User-search panel — hidden by default, toggled by JS */ ?>
    <div id="wpm-new-msg-panel" class="wpm-new-msg-panel" hidden>
        <label class="wpm-label" for="wpm-user-search">
            <?php esc_html_e( 'Search for a user…', 'wp-private-messaging' ); ?>
        </label>
        <input
            type="search"
            id="wpm-user-search"
            class="wpm-input"
            autocomplete="off"
            placeholder="<?php esc_attr_e( 'Display name…', 'wp-private-messaging' ); ?>"
            minlength="2"
        >
        <ul id="wpm-user-results" class="wpm-user-results" role="listbox" aria-label="<?php esc_attr_e( 'User search results', 'wp-private-messaging' ); ?>"></ul>
    </div>

    <?php if ( empty( $items ) ) : ?>

        <p class="wpm-empty"><?php esc_html_e( 'No conversations yet. Start one with the button above.', 'wp-private-messaging' ); ?></p>

    <?php else : ?>

        <ul id="wpm-inbox" class="wpm-convo-list" aria-label="<?php esc_attr_e( 'Conversations', 'wp-private-messaging' ); ?>">
            <?php foreach ( $items as $item ) : ?>
                <li class="wpm-convo-item<?php echo $item['unread'] > 0 ? ' wpm-convo-item--unread' : ''; ?>"
                    data-convo-id="<?php echo absint( $item['id'] ); ?>">
                    <a href="<?php echo esc_url( add_query_arg( 'wpm_conversation', $item['id'] ) ); ?>"
                       class="wpm-convo-link">

                        <img src="<?php echo esc_url( $item['avatar_url'] ); ?>"
                             alt=""
                             class="wpm-avatar"
                             width="48"
                             height="48">

                        <div class="wpm-convo-body">
                            <span class="wpm-convo-name">
                                <?php echo esc_html( $item['display_name'] ); ?>
                            </span>
                            <span class="wpm-convo-preview">
                                <?php echo esc_html( $item['preview'] ); ?>
                            </span>
                        </div>

                        <?php if ( $item['unread'] > 0 ) : ?>
                            <span class="wpm-badge" aria-label="<?php
                                echo esc_attr(
                                    sprintf(
                                        /* translators: %d: unread message count */
                                        _n( '%d unread message', '%d unread messages', $item['unread'], 'wp-private-messaging' ),
                                        $item['unread']
                                    )
                                );
                            ?>">
                                <?php echo absint( $item['unread'] ); ?>
                            </span>
                        <?php endif; ?>

                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

    <?php endif; ?>

</div>
