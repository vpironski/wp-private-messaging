<?php
/**
 * Migration 0001: Initial schema.
 *
 * Creates the two core tables:
 *   wp_wpm_conversations  — one row per unique user pair.
 *   wp_wpm_messages       — individual messages within a conversation.
 *
 * @package WPM\PrivateMessaging\Database\Migrations
 * @since   0.1.0
 */

declare( strict_types=1 );

namespace WPM\PrivateMessaging\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Runs migration 0001.
 *
 * Uses dbDelta — safe to call multiple times. dbDelta only applies changes
 * that are not already present, so re-running is idempotent.
 *
 * dbDelta formatting rules (violations fail silently):
 *   - All SQL keywords uppercase.
 *   - Each column/key on its own line with a 2-space indent.
 *   - PRIMARY KEY followed by TWO spaces before the opening parenthesis.
 *   - No trailing comma after the last column or the last KEY.
 *   - No blank line between the last column and the first KEY.
 *
 * @since 0.1.0
 * @param \wpdb $wpdb WordPress database object.
 */
function migration_0001( \wpdb $wpdb ): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset_collate = $wpdb->get_charset_collate();

    // -----------------------------------------------------------------
    // wp_wpm_conversations
    //
    // One row per unique pair of users. The pair is stored in canonical
    // order: participant_one_id = min(A, B), participant_two_id = max(A, B).
    // The UNIQUE KEY on (participant_one_id, participant_two_id) ensures no
    // duplicate conversations can exist between the same two users.
    //
    // last_message_preview is stored pre-sanitized (sanitize_text_field,
    // truncated to 120 chars) so the inbox can render without a JOIN.
    // -----------------------------------------------------------------
    $conversations = "CREATE TABLE {$wpdb->prefix}wpm_conversations (
  id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  participant_one_id   BIGINT(20) UNSIGNED NOT NULL,
  participant_two_id   BIGINT(20) UNSIGNED NOT NULL,
  last_message_id      BIGINT(20) UNSIGNED     NULL DEFAULT NULL,
  last_message_at      DATETIME                NULL DEFAULT NULL,
  last_message_preview VARCHAR(120)            NULL DEFAULT NULL,
  created_at           DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY idx_participants (participant_one_id,participant_two_id),
  KEY idx_participant_one (participant_one_id),
  KEY idx_participant_two (participant_two_id),
  KEY idx_last_message_at (last_message_at)
) {$charset_collate};";

    // -----------------------------------------------------------------
    // wp_wpm_messages
    //
    // Individual messages. read_at is NULL until the receiver reads the
    // message — the idx_receiver_unread index covers the unread-count
    // query exactly: WHERE receiver_id = %d AND read_at IS NULL.
    //
    // deleted_by_sender / deleted_by_receiver implement soft-delete per
    // participant. When both are 1, a cleanup cron can hard-delete the row.
    //
    // All timestamps stored in UTC via current_time( 'mysql', true ).
    // -----------------------------------------------------------------
    $messages = "CREATE TABLE {$wpdb->prefix}wpm_messages (
  id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id      BIGINT(20) UNSIGNED NOT NULL,
  sender_id            BIGINT(20) UNSIGNED NOT NULL,
  receiver_id          BIGINT(20) UNSIGNED NOT NULL,
  content              TEXT                NOT NULL,
  read_at              DATETIME                NULL DEFAULT NULL,
  deleted_by_sender    TINYINT(1)   NOT NULL DEFAULT 0,
  deleted_by_receiver  TINYINT(1)   NOT NULL DEFAULT 0,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_conversation (conversation_id),
  KEY idx_receiver_unread (receiver_id,read_at),
  KEY idx_sender (sender_id),
  KEY idx_thread (conversation_id,created_at)
) {$charset_collate};";

    dbDelta( $conversations );
    dbDelta( $messages );
}
