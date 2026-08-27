<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Per-Post / Per-Author Settings Overrides
 *
 * Adds a meta box to the post editor that lets authors configure
 * AI reply behaviour for individual posts, overriding the global defaults.
 */
class ReplyMind_PerPostSettings {

    const META_KEY = '_replymind_post_overrides';

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    public function run() {
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        add_action( 'save_post',      array( $this, 'save_meta_box' ), 10, 2 );
    }

    // -------------------------------------------------------------------------
    // Meta box registration
    // -------------------------------------------------------------------------

    public function add_meta_box() {
        $post_types = get_post_types( array( 'public' => true ), 'names' );
        foreach ( $post_types as $post_type ) {
            add_meta_box(
                'replymind_pro_post_overrides',
                __( 'ReplyMind Pro — Reply Settings', 'replymind-ai-comment-responder' ),
                array( $this, 'render_meta_box' ),
                $post_type,
                'side',
                'default'
            );
        }
    }

    // -------------------------------------------------------------------------
    // Meta box render
    // -------------------------------------------------------------------------

    public function render_meta_box( $post ) {
        $overrides = self::get_overrides( $post->ID );
        $settings  = ReplyMind_Utils::get_settings();

        wp_nonce_field( 'replymind_pro_post_overrides_' . $post->ID, '_replymind_overrides_nonce' );

        $enabled_override = isset( $overrides['enabled'] ) ? $overrides['enabled'] : '';
        $tone_override    = isset( $overrides['tone'] )    ? $overrides['tone']    : '';
        $mode_override    = isset( $overrides['mode'] )    ? $overrides['mode']    : '';
        $prompt_override  = isset( $overrides['custom_prompt'] ) ? $overrides['custom_prompt'] : '';

        $tone_options = array(
            ''             => __( '— Use global setting —', 'replymind-ai-comment-responder' ),
            'professional' => __( 'Professional', 'replymind-ai-comment-responder' ),
            'friendly'     => __( 'Friendly', 'replymind-ai-comment-responder' ),
            'empathetic'   => __( 'Empathetic', 'replymind-ai-comment-responder' ),
            'concise'      => __( 'Concise', 'replymind-ai-comment-responder' ),
            'formal'       => __( 'Formal', 'replymind-ai-comment-responder' ),
            'casual'       => __( 'Casual', 'replymind-ai-comment-responder' ),
        );

        $mode_options = array(
            ''           => __( '— Use global setting —', 'replymind-ai-comment-responder' ),
            'auto'       => __( 'Auto Reply (post immediately)', 'replymind-ai-comment-responder' ),
            'suggestion' => __( 'Suggestion (save as draft)', 'replymind-ai-comment-responder' ),
        );
        ?>
        <p style="margin-top:8px;">
            <label style="font-weight:600;display:block;margin-bottom:4px;"><?php esc_html_e( 'AI replies', 'replymind-ai-comment-responder' ); ?></label>
            <select name="replymind_override_enabled" style="width:100%;">
                <option value="" <?php selected( $enabled_override, '' ); ?>><?php esc_html_e( '— Use global setting —', 'replymind-ai-comment-responder' ); ?></option>
                <option value="1" <?php selected( $enabled_override, '1' ); ?>><?php esc_html_e( 'Enabled for this post', 'replymind-ai-comment-responder' ); ?></option>
                <option value="0" <?php selected( $enabled_override, '0' ); ?>><?php esc_html_e( 'Disabled for this post', 'replymind-ai-comment-responder' ); ?></option>
            </select>
        </p>

        <p>
            <label style="font-weight:600;display:block;margin-bottom:4px;"><?php esc_html_e( 'Reply tone', 'replymind-ai-comment-responder' ); ?></label>
            <select name="replymind_override_tone" style="width:100%;">
                <?php foreach ( $tone_options as $val => $label ) : ?>
                    <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $tone_override, $val ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>

        <p>
            <label style="font-weight:600;display:block;margin-bottom:4px;"><?php esc_html_e( 'Reply mode', 'replymind-ai-comment-responder' ); ?></label>
            <select name="replymind_override_mode" style="width:100%;">
                <?php foreach ( $mode_options as $val => $label ) : ?>
                    <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $mode_override, $val ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>

        <p>
            <label style="font-weight:600;display:block;margin-bottom:4px;"><?php esc_html_e( 'Extra prompt instructions', 'replymind-ai-comment-responder' ); ?></label>
            <textarea name="replymind_override_custom_prompt" rows="3" style="width:100%;font-size:12px;resize:vertical;"
                placeholder="<?php esc_attr_e( 'Appended to the global prompt for comments on this post only…', 'replymind-ai-comment-responder' ); ?>"><?php echo esc_textarea( $prompt_override ); ?></textarea>
        </p>
        <?php
    }

    // -------------------------------------------------------------------------
    // Save meta box
    // -------------------------------------------------------------------------

    public function save_meta_box( $post_id, $post ) {
        // Bail on autosave, revision, or missing nonce.
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        if ( ! isset( $_POST['_replymind_overrides_nonce'] ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['_replymind_overrides_nonce'] ) );
        if ( ! wp_verify_nonce( $nonce, 'replymind_pro_post_overrides_' . $post_id ) ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $allowed_tones = array( '', 'professional', 'friendly', 'empathetic', 'concise', 'formal', 'casual' );
        $allowed_modes = array( '', 'auto', 'suggestion' );

        $overrides = array(
            'enabled'       => isset( $_POST['replymind_override_enabled'] )
                ? sanitize_key( wp_unslash( $_POST['replymind_override_enabled'] ) )
                : '',
            'tone'          => isset( $_POST['replymind_override_tone'] )
                ? sanitize_key( wp_unslash( $_POST['replymind_override_tone'] ) )
                : '',
            'mode'          => isset( $_POST['replymind_override_mode'] )
                ? sanitize_key( wp_unslash( $_POST['replymind_override_mode'] ) )
                : '',
            'custom_prompt' => isset( $_POST['replymind_override_custom_prompt'] )
                ? sanitize_textarea_field( wp_unslash( $_POST['replymind_override_custom_prompt'] ) )
                : '',
        );

        // Validate enums.
        if ( ! in_array( $overrides['tone'], $allowed_tones, true ) ) {
            $overrides['tone'] = '';
        }
        if ( ! in_array( $overrides['mode'], $allowed_modes, true ) ) {
            $overrides['mode'] = '';
        }
        if ( ! in_array( $overrides['enabled'], array( '', '0', '1' ), true ) ) {
            $overrides['enabled'] = '';
        }

        // Only store if at least one override is set.
        $has_override = array_filter( $overrides, function( $v ) { return '' !== $v; } );
        if ( $has_override ) {
            update_post_meta( $post_id, self::META_KEY, $overrides );
        } else {
            delete_post_meta( $post_id, self::META_KEY );
        }
    }

    // -------------------------------------------------------------------------
    // Static helpers called at generation time
    // -------------------------------------------------------------------------

    /**
     * Return saved overrides for a post (empty array = no overrides).
     *
     * @param  int   $post_id
     * @return array
     */
    public static function get_overrides( $post_id ) {
        $overrides = get_post_meta( $post_id, self::META_KEY, true );
        return is_array( $overrides ) ? $overrides : array();
    }

    /**
     * Apply per-post overrides to a settings array.
     *
     * @param  array $settings  Global/rule-adjusted settings.
     * @param  int   $post_id
     * @return array            Settings with overrides applied.
     */
    public static function apply( $settings, $post_id ) {
        $overrides = self::get_overrides( $post_id );
        if ( empty( $overrides ) ) {
            return $settings;
        }

        if ( isset( $overrides['enabled'] ) && '' !== $overrides['enabled'] ) {
            $settings['enabled'] = $overrides['enabled'];
        }

        if ( ! empty( $overrides['tone'] ) ) {
            $settings['tone'] = $overrides['tone'];
        }

        if ( ! empty( $overrides['mode'] ) ) {
            $settings['mode'] = $overrides['mode'];
        }

        if ( ! empty( $overrides['custom_prompt'] ) ) {
            $existing = isset( $settings['custom_prompt'] ) ? $settings['custom_prompt'] : '';
            $settings['custom_prompt'] = trim( $existing . "\n\n" . $overrides['custom_prompt'] );
        }

        return $settings;
    }
}
