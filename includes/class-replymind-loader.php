<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReplyMind_Loader {
    public function run() {
        add_action( 'admin_init',                        array( $this, 'register_privacy_policy_content' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers',  array( $this, 'register_eraser' ) );
        add_filter( 'cron_schedules',                    array( $this, 'add_weekly_schedule' ) );
    }

    /**
     * Registers a `weekly` interval so Pro features (and third-party callers)
     * can schedule 7-day recurring events without redeclaring it.
     */
    public function add_weekly_schedule( $schedules ) {
        if ( ! isset( $schedules['weekly'] ) ) {
            $schedules['weekly'] = array(
                'interval' => 7 * DAY_IN_SECONDS,
                'display'  => __( 'Once Weekly', 'replymind-ai-comment-responder' ),
            );
        }
        return $schedules;
    }

    /**
     * Adds plugin privacy notice to the WP Privacy Policy guide.
     *
     * Note: There is no `wp_privacy_policy_content` filter in WP core. The
     * canonical API is `wp_add_privacy_policy_content()`, called on admin_init.
     */
    public function register_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $content = '<p>' . esc_html__(
            'ReplyMind sends comment content and post context (post title and excerpt) to a third-party AI service (OpenAI or Anthropic) to generate reply suggestions or automatic replies. No comment data is stored by the plugin developer.',
            'replymind-ai-comment-responder'
        ) . '</p>';

        wp_add_privacy_policy_content(
            __( 'ReplyMind - AI Comment Responder', 'replymind-ai-comment-responder' ),
            $content
        );
    }

    public function register_exporter( $exporters ) {
        $exporters['replymind-ai-comment-responder'] = array(
            'exporter_friendly_name' => __( 'ReplyMind Data', 'replymind-ai-comment-responder' ),
            'callback'               => array( $this, 'exporter' ),
        );

        return $exporters;
    }

    public function exporter( $email_address, $page = 1 ) {
        $page     = max( 1, (int) $page );
        $per_page = 100;

        $comments = get_comments(
            array(
                'author_email' => $email_address,
                'status'       => 'all',
                'number'       => $per_page,
                'offset'       => ( $page - 1 ) * $per_page,
            )
        );

        $data = array();

        foreach ( $comments as $comment ) {
            $pending_reply    = get_comment_meta( $comment->comment_ID, '_replymind_pending_reply', true );
            $reply_generated  = get_comment_meta( $comment->comment_ID, '_replymind_reply_generated', true );

            if ( $pending_reply || $reply_generated ) {
                $item = array(
                    'group_id'    => 'replymind',
                    'group_label' => __( 'ReplyMind', 'replymind-ai-comment-responder' ),
                    'item_id'     => 'comment-' . $comment->comment_ID,
                    'data'        => array(),
                );

                if ( $pending_reply ) {
                    $item['data'][] = array(
                        'name'  => __( 'Pending AI reply', 'replymind-ai-comment-responder' ),
                        'value' => wp_kses_post( $pending_reply ),
                    );
                }

                if ( $reply_generated ) {
                    $item['data'][] = array(
                        'name'  => __( 'AI reply published', 'replymind-ai-comment-responder' ),
                        'value' => __( 'An AI-generated reply to this comment was published via ReplyMind.', 'replymind-ai-comment-responder' ),
                    );
                }

                $data[] = $item;
            }
        }

        // Done when this page returned fewer than per_page (no more results).
        $done = count( $comments ) < $per_page;

        return array(
            'data' => $data,
            'done' => $done,
        );
    }

    public function register_eraser( $erasers ) {
        $erasers['replymind-ai-comment-responder'] = array(
            'eraser_friendly_name' => __( 'ReplyMind Data', 'replymind-ai-comment-responder' ),
            'callback'             => array( $this, 'eraser' ),
        );

        return $erasers;
    }

    public function eraser( $email_address, $page = 1 ) {
        $page     = max( 1, (int) $page );
        $per_page = 100;

        $comments = get_comments(
            array(
                'author_email' => $email_address,
                'status'       => 'all',
                'number'       => $per_page,
                'offset'       => ( $page - 1 ) * $per_page,
            )
        );

        $items_removed  = array();
        $items_retained = array();
        $messages       = array();

        $meta_keys = array(
            '_replymind_pending_reply',
            '_replymind_error',
            '_replymind_processed',
            '_replymind_reply_generated',
            // Advanced-features meta (Rules, Sentiment) — introduced in 1.1.
            '_replymind_sentiment',
            '_replymind_flagged',
        );

        foreach ( $comments as $comment ) {
            $removed = false;

            foreach ( $meta_keys as $meta_key ) {
                if ( get_comment_meta( $comment->comment_ID, $meta_key, true ) ) {
                    delete_comment_meta( $comment->comment_ID, $meta_key );
                    $removed = true;
                }
            }

            if ( $removed ) {
                $items_removed[] = 'comment-' . $comment->comment_ID;
            }
        }

        $done = count( $comments ) < $per_page;

        return array(
            'items_removed'  => ! empty( $items_removed ),
            'items_retained' => ! empty( $items_retained ),
            'messages'       => $messages,
            'done'           => $done,
        );
    }
}
