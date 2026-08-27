<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — WooCommerce Product Review Replies (Feature 5)
 *
 * Extends AI reply generation to WooCommerce product reviews.
 * Reviews are processed via their own cron hook so that product-specific
 * context (name, description, star rating) is injected into the prompt.
 */
class ReplyMind_Woocommerce {

    public function run() {
        add_action( 'comment_post',                    array( $this, 'handle_review_post' ), 10, 2 );
        add_action( 'replymind_process_wc_review',     array( $this, 'process_review' ) );
    }

    // -------------------------------------------------------------------------
    // Immediately on review submission
    // -------------------------------------------------------------------------

    public function handle_review_post( $comment_id, $approved ) {
        if ( 1 !== (int) $approved ) {
            return;
        }

        $comment = get_comment( $comment_id );
        if ( ! $comment ) {
            return;
        }

        // WooCommerce stores product reviews with comment_type = 'review'.
        if ( 'review' !== $comment->comment_type ) {
            return;
        }

        $post = get_post( (int) $comment->comment_post_ID );
        if ( ! $post || 'product' !== $post->post_type ) {
            return;
        }

        if ( get_comment_meta( $comment_id, '_replymind_reply_generated', true ) ) {
            return;
        }
        if ( get_comment_meta( $comment_id, '_replymind_processed', true ) ) {
            return;
        }

        $pro_settings = ReplyMind_Utils::get_pro_settings();
        if ( empty( $pro_settings['woocommerce_enabled'] ) ) {
            return;
        }

        if ( ! ReplyMind_Utils::is_enabled() ) {
            return;
        }

        if ( empty( ReplyMind_Utils::get_api_key() ) && ! ReplyMind_Utils::ai_client_available() ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        $settings = ReplyMind_Utils::get_settings();
        $delay    = ReplyMind_Scheduler::get_delay_seconds( $settings, $pro_settings );
        wp_schedule_single_event( time() + $delay, 'replymind_process_wc_review', array( $comment_id ) );
    }

    // -------------------------------------------------------------------------
    // Cron processor
    // -------------------------------------------------------------------------

    public function process_review( $comment_id ) {
        $comment = get_comment( $comment_id );
        if ( ! $comment || 'review' !== $comment->comment_type ) {
            return;
        }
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

        $api_key      = ReplyMind_Utils::get_api_key();
        $settings     = ReplyMind_Utils::get_settings();
        $pro_settings = ReplyMind_Utils::get_pro_settings();

        if ( empty( $api_key ) && ! ReplyMind_Utils::ai_client_available() ) {
            update_comment_meta( $comment_id, '_replymind_error', __( 'Missing API key.', 'replymind-ai-comment-responder' ) );
            return;
        }

        // Apply per-post overrides.
        $settings = ReplyMind_PerPostSettings::apply( $settings, (int) $comment->comment_post_ID );
        if ( '0' === (string) $settings['enabled'] ) {
            return;
        }

        // Sentiment.
        if ( ! empty( $pro_settings['sentiment_enabled'] ) ) {
            $sr = ReplyMind_Sentiment::evaluate( $comment, $settings, $pro_settings );
            $settings = $sr['settings'];
            if ( 'skip' === $sr['action'] ) {
                update_comment_meta( $comment_id, '_replymind_processed', '1' );
                return;
            }
            if ( 'flag' === $sr['action'] ) {
                update_comment_meta( $comment_id, '_replymind_flagged', '1' );
            }
        }

        // Rules.
        $rule_result = ReplyMind_Reply_Rules::evaluate( $comment, $settings );
        if ( 'skip' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
            return;
        }
        if ( 'flag' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_flagged', '1' );
        }
        $settings = $rule_result['settings'];

        // Append WooCommerce product context to the prompt.
        $product_context = self::get_product_context( $comment );
        if ( $product_context ) {
            $existing = isset( $settings['custom_prompt'] ) ? $settings['custom_prompt'] : '';
            $settings['custom_prompt'] = trim( $existing . "\n\n" . $product_context );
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
            if ( ! empty( $pro_settings['email_approval_enabled'] ) ) {
                $post      = get_post( (int) $comment->comment_post_ID );
                $author_id = $post ? (int) $post->post_author : 0;
                ReplyMind_EmailApproval::send_approval_email( $comment, $reply_text, $author_id );
            }
        }

        update_comment_meta( $comment_id, '_replymind_processed', '1' );
    }

    // -------------------------------------------------------------------------
    // Product context builder
    // -------------------------------------------------------------------------

    /**
     * Builds a concise product context string to inject into the AI prompt.
     *
     * @param  WP_Comment $comment
     * @return string
     */
    public static function get_product_context( $comment ) {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return '';
        }

        $product = wc_get_product( (int) $comment->comment_post_ID );
        if ( ! $product ) {
            return '';
        }

        $lines = array();

        $lines[] = sprintf(
            /* translators: %s: product name */
            __( 'Product name: %s', 'replymind-ai-comment-responder' ),
            $product->get_name()
        );

        $short_desc = $product->get_short_description();
        if ( $short_desc ) {
            $lines[] = sprintf(
                /* translators: %s: product description snippet */
                __( 'Product description: %s', 'replymind-ai-comment-responder' ),
                wp_trim_words( wp_strip_all_tags( $short_desc ), 30, '...' )
            );
        }

        $rating = get_comment_meta( (int) $comment->comment_ID, 'rating', true );
        if ( $rating ) {
            $lines[] = sprintf(
                /* translators: %d: star rating out of 5 */
                __( 'Customer rating: %d/5 stars', 'replymind-ai-comment-responder' ),
                (int) $rating
            );
        }

        $price = $product->get_price_html();
        if ( $price ) {
            $lines[] = sprintf(
                /* translators: %s: formatted product price */
                __( 'Price: %s', 'replymind-ai-comment-responder' ),
                wp_strip_all_tags( $price )
            );
        }

        $lines[] = __( 'You are replying to a product review. Acknowledge the reviewer\'s experience with the product. If the rating is low, apologise and offer support. If high, thank them warmly.', 'replymind-ai-comment-responder' );

        return implode( "\n", $lines );
    }
}
