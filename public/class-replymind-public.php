<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReplyMind_Public {
    public function run() {
        add_action( 'comment_post', array( $this, 'handle_comment_post' ), 10, 2 );
        add_action( 'replymind_process_comment', array( $this, 'process_comment' ) );
    }

    /**
     * Fires immediately on comment_post. Only validates eligibility then
     * schedules a background WP-Cron event so the comment submission page
     * is never blocked by an external HTTP call to the AI API.
     *
     * @param int        $comment_id
     * @param int|string $approved  1 = approved, 0 = pending, 'spam' = spam.
     */
    public function handle_comment_post( $comment_id, $approved ) {
        // Only process approved comments — skip spam, trash, and pending.
        if ( 1 !== (int) $approved ) {
            return;
        }

        $comment = get_comment( $comment_id );

        if ( ! $comment || 'comment' !== $comment->comment_type ) {
            return;
        }

        if ( get_comment_meta( $comment_id, '_replymind_reply_generated', true ) ) {
            return;
        }

        if ( get_comment_meta( $comment_id, '_replymind_processed', true ) ) {
            return;
        }

        if ( ! ReplyMind_Utils::is_enabled() ) {
            return;
        }

        if ( ! ReplyMind_Utils::allow_send_data( $comment ) ) {
            return;
        }

        if ( empty( ReplyMind_Utils::get_api_key() ) ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        // Defer the AI API call so the visitor's page loads immediately.
        wp_schedule_single_event( time(), 'replymind_process_comment', array( $comment_id ) );
    }

    /**
     * Runs via WP-Cron. Makes the AI API call and stores or auto-publishes
     * the reply depending on the configured mode.
     *
     * @param int $comment_id
     */
    public function process_comment( $comment_id ) {
        $comment = get_comment( $comment_id );

        if ( ! $comment || 'comment' !== $comment->comment_type ) {
            return;
        }

        // Re-check approval status at processing time — comment may have been
        // spammed or trashed since it was first submitted.
        if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
            return;
        }

        if ( get_comment_meta( $comment_id, '_replymind_reply_generated', true ) ) {
            return;
        }

        if ( get_comment_meta( $comment_id, '_replymind_processed', true ) ) {
            return;
        }

        if ( ! ReplyMind_Utils::is_enabled() ) {
            return;
        }

        if ( ! ReplyMind_Utils::allow_send_data( $comment ) ) {
            return;
        }

        $api_key  = ReplyMind_Utils::get_api_key();
        $settings = ReplyMind_Utils::get_settings();

        if ( empty( $api_key ) ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        $reply_text = ReplyMind_Utils::generate_reply_text( $comment, $settings, $api_key );

        if ( is_wp_error( $reply_text ) ) {
            update_comment_meta( $comment_id, '_replymind_error', $reply_text->get_error_message() );
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
            return;
        }

        if ( 'auto' === $settings['mode'] ) {
            $result = ReplyMind_Utils::post_reply( $comment, $reply_text );

            if ( is_wp_error( $result ) ) {
                update_comment_meta( $comment_id, '_replymind_error', $result->get_error_message() );
            }
        } else {
            update_comment_meta( $comment_id, '_replymind_pending_reply', wp_kses_post( $reply_text ) );
        }

        update_comment_meta( $comment_id, '_replymind_processed', '1' );
    }
}
