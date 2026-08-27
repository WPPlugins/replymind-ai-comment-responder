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

        if ( empty( ReplyMind_Utils::get_api_key() ) && ! ReplyMind_Utils::ai_client_available() ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        // Reply Scheduling (Advanced Settings): delay Auto Mode replies so
        // they don't appear instant. Suggestion Mode still drafts immediately
        // so authors can review without waiting.
        $delay        = 0;
        $settings     = ReplyMind_Utils::get_settings();
        $pro_settings = ReplyMind_Utils::get_pro_settings();
        if ( class_exists( 'ReplyMind_Scheduler' ) ) {
            $delay = ReplyMind_Scheduler::get_delay_seconds( $settings, $pro_settings );
        }

        wp_schedule_single_event( time() + max( 0, $delay ), 'replymind_process_comment', array( $comment_id ) );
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

        if ( empty( $api_key ) && ! ReplyMind_Utils::ai_client_available() ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        // Advanced pipeline: per-post overrides → category-provider →
        // sentiment → rules → generation.
        $pro_settings = ReplyMind_Utils::get_pro_settings();
        $settings     = ReplyMind_PerPostSettings::apply( $settings, (int) $comment->comment_post_ID );
        $settings     = ReplyMind_Utils::apply_category_provider( $settings, (int) $comment->comment_post_ID, $pro_settings );

        if ( ! empty( $pro_settings['sentiment_enabled'] ) ) {
            $sentiment_result = ReplyMind_Sentiment::evaluate( $comment, $settings, $pro_settings );
            $settings         = $sentiment_result['settings'];
            if ( 'skip' === $sentiment_result['action'] ) {
                update_comment_meta( $comment_id, '_replymind_processed', '1' );
                return;
            }
            if ( 'flag' === $sentiment_result['action'] ) {
                update_comment_meta( $comment_id, '_replymind_flagged', '1' );
            }
        }

        $rule_result = ReplyMind_Reply_Rules::evaluate( $comment, $settings );
        if ( 'skip' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
            return;
        }
        if ( 'flag' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_flagged', '1' );
        }
        $settings = $rule_result['settings'];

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

            if ( ! empty( $pro_settings['email_approval_enabled'] ) ) {
                $post      = get_post( (int) $comment->comment_post_ID );
                $author_id = $post ? (int) $post->post_author : 0;
                ReplyMind_EmailApproval::send_approval_email( $comment, $reply_text, $author_id );
            }
        }

        update_comment_meta( $comment_id, '_replymind_processed', '1' );
    }
}
