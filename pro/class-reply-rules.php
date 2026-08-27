<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Advanced Reply Rules
 *
 * Rules are evaluated in display order; the first matching rule wins.
 * Actions:
 *   skip   — do not generate a reply for this comment
 *   flag   — generate but mark with a flag meta for manual review
 *   tone   — override the global tone setting
 *   prompt — append extra instructions to the AI prompt
 */
class ReplyMind_Reply_Rules {

    const OPTION_KEY = 'replymind_pro_reply_rules';

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    public function run() {
        add_action( 'wp_ajax_replymind_pro_save_rule',   array( $this, 'ajax_save_rule' ) );
        add_action( 'wp_ajax_replymind_pro_delete_rule', array( $this, 'ajax_delete_rule' ) );
        add_action( 'wp_ajax_replymind_pro_reorder_rules', array( $this, 'ajax_reorder_rules' ) );
        add_action( 'wp_ajax_replymind_pro_toggle_rule', array( $this, 'ajax_toggle_rule' ) );
    }

    // -------------------------------------------------------------------------
    // Evaluation (called before AI generation)
    // -------------------------------------------------------------------------

    /**
     * Evaluate all rules against a comment. Returns the first matching result.
     *
     * @param  WP_Comment $comment
     * @param  array      $settings  Current generation settings (may be modified).
     * @return array {
     *   action   string  'none'|'skip'|'flag'|'tone'|'prompt'
     *   settings array   Possibly-modified settings.
     *   label    string  Human-readable rule label (for logging).
     * }
     */
    public static function evaluate( $comment, $settings ) {
        $rules = self::get_rules();
        foreach ( $rules as $rule ) {
            if ( empty( $rule['enabled'] ) ) {
                continue;
            }
            if ( self::condition_matches( $rule, $comment ) ) {
                return self::build_result( $rule, $settings );
            }
        }
        return array( 'action' => 'none', 'settings' => $settings, 'label' => '' );
    }

    // -------------------------------------------------------------------------
    // Condition matching
    // -------------------------------------------------------------------------

    private static function condition_matches( $rule, $comment ) {
        $type  = isset( $rule['condition_type'] )  ? $rule['condition_type']  : 'always';
        $value = isset( $rule['condition_value'] ) ? $rule['condition_value'] : '';

        switch ( $type ) {
            case 'always':
                return true;

            case 'keyword':
                if ( empty( $value ) ) {
                    return false;
                }
                $text     = strtolower( $comment->comment_content );
                $keywords = array_map( 'trim', explode( ',', strtolower( $value ) ) );
                foreach ( $keywords as $kw ) {
                    if ( '' !== $kw && false !== strpos( $text, $kw ) ) {
                        return true;
                    }
                }
                return false;

            case 'category':
                if ( empty( $value ) ) {
                    return false;
                }
                $post_id    = (int) $comment->comment_post_ID;
                $cat_ids    = array_map( 'trim', explode( ',', $value ) );
                $post_cats  = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
                foreach ( $cat_ids as $cat_id ) {
                    if ( '' !== $cat_id && in_array( (int) $cat_id, $post_cats, true ) ) {
                        return true;
                    }
                }
                return false;

            case 'word_count_min':
                $count = str_word_count( wp_strip_all_tags( $comment->comment_content ) );
                return ( $count >= (int) $value );

            case 'word_count_max':
                $count = str_word_count( wp_strip_all_tags( $comment->comment_content ) );
                return ( $count <= (int) $value );

            case 'author_email':
                if ( empty( $value ) ) {
                    return false;
                }
                $patterns = array_map( 'trim', explode( ',', strtolower( $value ) ) );
                $email    = strtolower( $comment->comment_author_email );
                foreach ( $patterns as $pattern ) {
                    if ( '' === $pattern ) {
                        continue;
                    }
                    // Support wildcard suffix: *@domain.com
                    if ( '*' === $pattern[0] ) {
                        if ( false !== strpos( $email, substr( $pattern, 1 ) ) ) {
                            return true;
                        }
                    } elseif ( $email === $pattern ) {
                        return true;
                    }
                }
                return false;

            case 'post_type':
                if ( empty( $value ) ) {
                    return false;
                }
                $types = array_map( 'trim', explode( ',', $value ) );
                $post  = get_post( (int) $comment->comment_post_ID );
                return ( $post && in_array( $post->post_type, $types, true ) );

            default:
                return false;
        }
    }

    // -------------------------------------------------------------------------
    // Result builder
    // -------------------------------------------------------------------------

    private static function build_result( $rule, $settings ) {
        $action      = isset( $rule['action'] )       ? $rule['action']       : 'none';
        $action_value = isset( $rule['action_value'] ) ? $rule['action_value'] : '';
        $label        = isset( $rule['label'] )        ? $rule['label']        : '';

        switch ( $action ) {
            case 'tone':
                if ( ! empty( $action_value ) ) {
                    $settings['tone'] = sanitize_text_field( $action_value );
                }
                break;

            case 'prompt':
                if ( ! empty( $action_value ) ) {
                    $extra = sanitize_textarea_field( $action_value );
                    $settings['custom_prompt'] = trim( ( isset( $settings['custom_prompt'] ) ? $settings['custom_prompt'] : '' ) . "\n\n" . $extra );
                }
                break;

            // 'skip' and 'flag' don't modify settings.
        }

        return array(
            'action'   => $action,
            'settings' => $settings,
            'label'    => $label,
        );
    }

    // -------------------------------------------------------------------------
    // CRUD helpers
    // -------------------------------------------------------------------------

    public static function get_rules() {
        $rules = get_option( self::OPTION_KEY, array() );
        return is_array( $rules ) ? $rules : array();
    }

    public static function save_rules( $rules ) {
        update_option( self::OPTION_KEY, $rules );
    }

    /**
     * Sanitize a single rule array before storing.
     */
    public static function sanitize_rule( $raw ) {
        $allowed_conditions = array( 'always', 'keyword', 'category', 'word_count_min', 'word_count_max', 'author_email', 'post_type' );
        $allowed_actions    = array( 'skip', 'flag', 'tone', 'prompt' );

        $condition_type = isset( $raw['condition_type'] ) ? sanitize_key( $raw['condition_type'] ) : 'always';
        $action         = isset( $raw['action'] ) ? sanitize_key( $raw['action'] ) : 'skip';

        return array(
            'id'              => isset( $raw['id'] ) ? sanitize_key( $raw['id'] ) : 'rule_' . wp_generate_password( 8, false ),
            'enabled'         => ! empty( $raw['enabled'] ) ? '1' : '',
            'label'           => isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '',
            'condition_type'  => in_array( $condition_type, $allowed_conditions, true ) ? $condition_type : 'always',
            'condition_value' => isset( $raw['condition_value'] ) ? sanitize_text_field( $raw['condition_value'] ) : '',
            'action'          => in_array( $action, $allowed_actions, true ) ? $action : 'skip',
            'action_value'    => isset( $raw['action_value'] ) ? sanitize_textarea_field( $raw['action_value'] ) : '',
        );
    }

    // -------------------------------------------------------------------------
    // AJAX: save (add or update a single rule)
    // -------------------------------------------------------------------------

    public function ajax_save_rule() {
        check_ajax_referer( 'replymind_pro_rules_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw = isset( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array();
        if ( ! is_array( $raw ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid data.', 'replymind-ai-comment-responder' ) ) );
        }

        $sanitized = self::sanitize_rule( $raw );
        $rules     = self::get_rules();

        // Find existing or append.
        $found = false;
        foreach ( $rules as $i => $r ) {
            if ( $r['id'] === $sanitized['id'] ) {
                $rules[ $i ] = $sanitized;
                $found = true;
                break;
            }
        }
        if ( ! $found ) {
            $rules[] = $sanitized;
        }

        self::save_rules( $rules );
        wp_send_json_success( array( 'rule' => $sanitized, 'rules' => $rules ) );
    }

    // -------------------------------------------------------------------------
    // AJAX: delete
    // -------------------------------------------------------------------------

    public function ajax_delete_rule() {
        check_ajax_referer( 'replymind_pro_rules_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        $rule_id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
        $rules   = self::get_rules();
        $rules   = array_values( array_filter( $rules, function( $r ) use ( $rule_id ) {
            return $r['id'] !== $rule_id;
        } ) );

        self::save_rules( $rules );
        wp_send_json_success( array( 'rules' => $rules ) );
    }

    // -------------------------------------------------------------------------
    // AJAX: toggle enabled
    // -------------------------------------------------------------------------

    public function ajax_toggle_rule() {
        check_ajax_referer( 'replymind_pro_rules_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        $rule_id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
        $rules   = self::get_rules();

        foreach ( $rules as &$rule ) {
            if ( $rule['id'] === $rule_id ) {
                $rule['enabled'] = $rule['enabled'] ? '' : '1';
                break;
            }
        }
        unset( $rule );

        self::save_rules( $rules );
        wp_send_json_success( array( 'rules' => $rules ) );
    }

    // -------------------------------------------------------------------------
    // AJAX: reorder
    // -------------------------------------------------------------------------

    public function ajax_reorder_rules() {
        check_ajax_referer( 'replymind_pro_rules_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $order = isset( $_POST['order'] ) ? wp_unslash( $_POST['order'] ) : array();
        if ( ! is_array( $order ) ) {
            wp_send_json_error();
        }

        $order    = array_map( 'sanitize_key', $order );
        $rules    = self::get_rules();
        $indexed  = array();
        foreach ( $rules as $r ) {
            $indexed[ $r['id'] ] = $r;
        }

        $reordered = array();
        foreach ( $order as $id ) {
            if ( isset( $indexed[ $id ] ) ) {
                $reordered[] = $indexed[ $id ];
            }
        }

        self::save_rules( $reordered );
        wp_send_json_success();
    }

    // -------------------------------------------------------------------------
    // Admin render (called from admin panel)
    // -------------------------------------------------------------------------

    public function render_admin() {
        ( new ReplyMind_Tab_Rules() )->render();
    }
}
