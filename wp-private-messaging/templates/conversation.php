<?php
/**
 * Template: conversation thread.
 *
 * Variables provided by Frontend::render_conversation():
 *   $conversation     object   Conversation DB row.
 *   $other_user       WP_User|false
 *   $other_id         int
 *   $messages         object[] Message rows (content is raw — escape on output).
 *   $last_message_id  int      ID of the last rendered message (JS cursor seed).
 *   $user_id          int      Current user ID.
 *   $inbox_url        string   URL back to the inbox.
 *
 * @package WPM\PrivateMessaging
 * @since   0.1.0
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wpm-wrap">

    <nav class="wpm-thread-nav">
        <a href="<?php echo esc_url( $inbox_url ); ?>" class="wpm-back-link">
            &larr; <?php esc_html_e( 'Back to Messages', 'wp-private-messaging' ); ?>
        </a>
        <span class="wpm-thread-title">
            <?php echo $other_user ? esc_html( $other_user->display_name ) : esc_html__( 'Unknown user', 'wp-private-messaging' ); ?>
        </span>
    </nav>

    <div class="wpm-thread-wrap">

        <?php /* aria-live so screen readers announce new messages appended by JS */ ?>
        <div id="wpm-thread"
             class="wpm-thread"
             data-last-message-id="<?php echo absint( $last_message_id ); ?>"
             aria-live="polite"
             aria-label="<?php esc_attr_e( 'Message thread', 'wp-private-messaging' ); ?>">

            <?php if ( empty( $messages ) ) : ?>
                <p class="wpm-empty wpm-empty--thread">
                    <?php esc_html_e( 'No messages yet. Say hello!', 'wp-private-messaging' ); ?>
                </p>
            <?php else : ?>
                <?php foreach ( $messages as $msg ) : ?>
                    <?php
                    $is_mine = (int) $msg->sender_id === $user_id;
                    $class   = 'wpm-message ' . ( $is_mine ? 'wpm-message--mine' : 'wpm-message--theirs' );
                    ?>
                    <div class="<?php echo esc_attr( $class ); ?>"
                         data-message-id="<?php echo absint( $msg->id ); ?>">
                        <p class="wpm-message__content">
                            <?php
                            // content is raw from the DB; escape here at the output boundary.
                            echo esc_html( $msg->content );
                            ?>
                        </p>
                        <time class="wpm-message__time"
                              datetime="<?php echo esc_attr( $msg->created_at ); ?>">
                            <?php
                            // Display time in the blog's timezone.
                            echo esc_html(
                                wp_date( get_option( 'time_format' ), strtotime( $msg->created_at . ' UTC' ) )
                            );
                            ?>
                        </time>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>

        <form id="wpm-compose-form" class="wpm-compose" novalidate>
            <?php
            // Nonce field — used if this form ever falls back to a traditional POST.
            // The JS uses wpmData.nonce (REST nonce) for API calls instead.
            wp_nonce_field( 'wpm_compose', 'wpm_compose_nonce' );
            ?>
            <label for="wpm-message-input" class="screen-reader-text">
                <?php esc_html_e( 'Write a message', 'wp-private-messaging' ); ?>
            </label>
            <textarea
                id="wpm-message-input"
                name="content"
                class="wpm-compose__textarea"
                rows="2"
                placeholder="<?php esc_attr_e( 'Write a message…', 'wp-private-messaging' ); ?>"
                required
            ></textarea>
            <button type="submit" class="wpm-btn wpm-btn--send">
                <?php esc_html_e( 'Send', 'wp-private-messaging' ); ?>
            </button>
        </form>

    </div>

</div>
