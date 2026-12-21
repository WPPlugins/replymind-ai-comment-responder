<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReplyMind_Admin {
    public function run() {
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_filter( 'plugin_action_links_' . REPLYMIND_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
        add_filter( 'comment_row_actions', array( $this, 'add_comment_row_action' ), 10, 2 );
        add_filter( 'manage_edit-comments_columns', array( $this, 'add_comment_columns' ) );
        add_action( 'manage_comments_custom_column', array( $this, 'render_comment_column' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_icon_style' ) );
        add_filter( 'admin_footer_text',     array( $this, 'filter_admin_footer_text' ) );
        add_action( 'admin_post_replymind_publish_reply', array( $this, 'handle_publish_reply' ) );
        add_action( 'admin_post_replymind_generate_reply', array( $this, 'handle_generate_reply' ) );
        add_action( 'admin_post_replymind_unflag_comment', array( $this, 'handle_unflag_comment' ) );
        add_action( 'admin_post_replymind_dismiss_onboarding', array( $this, 'handle_dismiss_onboarding' ) );
        add_action( 'admin_post_replymind_clear_logs', array( $this, 'handle_clear_logs' ) );
        add_action( 'admin_post_replymind_remove_api_key', array( $this, 'handle_remove_api_key' ) );
        add_action( 'wp_ajax_replymind_submit_reply',   array( $this, 'handle_submit_reply' ) );
        add_action( 'wp_ajax_replymind_batch_count',    array( $this, 'handle_batch_count' ) );
        add_action( 'wp_ajax_replymind_batch_process',  array( $this, 'handle_batch_process' ) );
        add_action( 'wp_ajax_replymind_batch_publish',  array( $this, 'handle_batch_publish' ) );
        add_action( 'pre_get_comments', array( $this, 'filter_pending_drafts' ) );
    }

    // -------------------------------------------------------------------------
    // Settings page
    // -------------------------------------------------------------------------

    public function add_settings_page() {
        // Top-level menu at position 26 — directly under Comments. Chosen so
        // users looking for comment tools find it in one glance instead of
        // hunting through Settings. Uses the branded ReplyMind icon shipped
        // with the plugin at assets/images/replymind-menu-icon.png. WP admin
        // will scale it down to the ~20px menu-icon size.
        add_menu_page(
            __( 'ReplyMind', 'replymind-ai-comment-responder' ),
            __( 'ReplyMind', 'replymind-ai-comment-responder' ),
            'manage_options',
            'replymind-responder',
            array( $this, 'settings_page' ),
            REPLYMIND_PLUGIN_URL . 'assets/images/replymind-menu-icon.png',
            26
        );
    }

    public function add_plugin_action_links( $links ) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=replymind-responder' ) ),
            esc_html__( 'Settings', 'replymind-ai-comment-responder' )
        );
        array_unshift( $links, $settings_link );
        return $links;
    }

    public function register_settings() {
        register_setting(
            'replymind_settings_group',
            'replymind_api_key',
            array(
                'type'              => 'string',
                'sanitize_callback' => array( 'ReplyMind_Utils', 'sanitize_api_key' ),
                'default'           => '',
            )
        );
        register_setting( 'replymind_settings_group', 'replymind_settings',     array( 'ReplyMind_Utils', 'sanitize_settings' ) );
        register_setting( 'replymind_settings_group', 'replymind_pro_settings', array( 'ReplyMind_Utils', 'sanitize_pro_settings' ) );

        add_settings_section(
            'replymind_main_section',
            __( 'Core Settings', 'replymind-ai-comment-responder' ),
            array( $this, 'section_description' ),
            'replymind_settings'
        );

        add_settings_field( 'replymind_api_key',         __( 'API Key', 'replymind-ai-comment-responder' ),          array( $this, 'field_api_key' ),         'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_provider',        __( 'AI Provider', 'replymind-ai-comment-responder' ),       array( $this, 'field_provider' ),        'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_model',           __( 'Model', 'replymind-ai-comment-responder' ),             array( $this, 'field_model' ),           'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_enabled',         __( 'Enable Plugin', 'replymind-ai-comment-responder' ),     array( $this, 'field_enabled' ),         'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_mode',            __( 'Reply Mode', 'replymind-ai-comment-responder' ),        array( $this, 'field_mode' ),            'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_tone',            __( 'Reply Tone', 'replymind-ai-comment-responder' ),        array( $this, 'field_tone' ),            'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_response_length', __( 'Response Length', 'replymind-ai-comment-responder' ),   array( $this, 'field_response_length' ), 'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_language',        __( 'Reply Language', 'replymind-ai-comment-responder' ),    array( $this, 'field_language' ),        'replymind_settings', 'replymind_main_section' );
        add_settings_field( 'replymind_prompt',          __( 'System Prompt', 'replymind-ai-comment-responder' ),     array( $this, 'field_prompt' ),          'replymind_settings', 'replymind_main_section' );

        // Advanced Settings section (features previously reserved for the paid
        // Pro build — now bundled free in 1.1).
        add_settings_section(
            'replymind_advanced_section',
            __( 'Advanced Settings', 'replymind-ai-comment-responder' ),
            array( $this, 'section_advanced_description' ),
            'replymind_settings'
        );

        add_settings_field(
            'replymind_adv_email_approval',
            __( 'Email Approval', 'replymind-ai-comment-responder' ) . $this->tooltip( __( 'Sends the post author a one-click Approve or Reject link when the AI drafts a reply. Tokens expire in 48 hours. Only fires in Suggestion Mode — a good fit for multi-author blogs where each author reviews their own comments.', 'replymind-ai-comment-responder' ) ),
            array( $this, 'field_email_approval' ),
            'replymind_settings',
            'replymind_advanced_section'
        );
        add_settings_field(
            'replymind_adv_sentiment',
            __( 'Sentiment Detection', 'replymind-ai-comment-responder' ) . $this->tooltip( __( 'Classifies each comment as positive, neutral, or negative before the AI is called. Uses local keyword scoring — no external API. On a negative match you can flag the comment for manual review, skip the reply, or automatically switch the tone to Empathetic.', 'replymind-ai-comment-responder' ) ),
            array( $this, 'field_sentiment' ),
            'replymind_settings',
            'replymind_advanced_section'
        );
        add_settings_field(
            'replymind_adv_schedule',
            __( 'Reply Scheduling', 'replymind-ai-comment-responder' ) . $this->tooltip( __( 'Delays Auto Mode replies by 1–168 hours so they feel human rather than instant. Applies only to Auto Mode; Suggestion Mode drafts immediately so authors do not have to wait to review.', 'replymind-ai-comment-responder' ) ),
            array( $this, 'field_schedule' ),
            'replymind_settings',
            'replymind_advanced_section'
        );
        add_settings_field(
            'replymind_adv_multi_provider',
            __( 'Multi-Provider by Category', 'replymind-ai-comment-responder' ) . $this->tooltip( __( 'Use a different AI provider or model for specific post categories. For example, use GPT-5 for technical posts and Gemini Flash for casual ones to save cost. First matching category wins.', 'replymind-ai-comment-responder' ) ),
            array( $this, 'field_multi_provider' ),
            'replymind_settings',
            'replymind_advanced_section'
        );
        if ( ReplyMind_Utils::is_woocommerce_active() ) {
            add_settings_field(
                'replymind_adv_woocommerce',
                __( 'WooCommerce Reviews', 'replymind-ai-comment-responder' ) . $this->tooltip( __( 'Extends AI replies to WooCommerce product reviews. Product name, short description, and star rating are added to the prompt context so replies stay on-topic.', 'replymind-ai-comment-responder' ) ),
                array( $this, 'field_woocommerce' ),
                'replymind_settings',
                'replymind_advanced_section'
            );
        }
    }

    public function section_advanced_description() {
        // The marker class lets CSS style the intro + surrounding form table
        // without needing per-page hooks or extra wrappers.
        echo '<div class="replymind-advanced-intro">';
        echo '<p>' . esc_html__( 'Rules, sentiment, scheduling, category overrides, WooCommerce support, and white-label — all included in the free plugin. Hover the ⓘ icons for details on each option.', 'replymind-ai-comment-responder' ) . '</p>';
        echo '</div>';
    }

    /**
     * Returns a small info-icon markup with a hover tooltip. Rendered via
     * dashicons + a CSS ::after pseudo-element so no JS is required and the
     * tooltip stays CSP-compliant.
     *
     * @param string $text Tooltip body text.
     * @return string
     */
    private function tooltip( $text ) {
        // The leading &nbsp; keeps the icon glued to the last word of the
        // label, so long labels like "Multi-Provider by Category" don't push
        // the icon onto its own line.
        return sprintf(
            '&nbsp;<span class="replymind-tip dashicons dashicons-editor-help" data-rm-tip="%1$s" tabindex="0" role="img" aria-label="%2$s"></span>',
            esc_attr( $text ),
            esc_attr__( 'More info', 'replymind-ai-comment-responder' )
        );
    }

    public function section_description() {
        echo '<p>' . esc_html__( 'Configure AI reply generation options and the review workflow for comment replies.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_api_key() {
        // ReplyMind 1.1+ requires WordPress 7.0's AI Client. Provider keys are
        // managed centrally in WordPress core's Connectors screen. We show a
        // status hint here instead of collecting a key directly.
        $ai_settings_url = admin_url( 'options-connectors.php' );

        if ( ReplyMind_Utils::ai_client_available() ) {
            printf(
                '<p class="description replymind-ai-status-ok">%s</p>',
                esc_html__( '✓ WordPress AI Client is active. ReplyMind will use the provider you configure in Settings → AI. No key needs to be entered here.', 'replymind-ai-comment-responder' )
            );
        } else {
            printf(
                '<p class="description replymind-ai-status-warn">%s</p>',
                esc_html__( 'WordPress AI Client is disabled on this site. Enable AI features in Settings → AI (or check that WP_AI_SUPPORT is not defined as false in wp-config.php) before ReplyMind can generate replies.', 'replymind-ai-comment-responder' )
            );
        }

        printf(
            '<p class="description"><a href="%s">%s</a></p>',
            esc_url( $ai_settings_url ),
            esc_html__( 'Open WordPress AI settings', 'replymind-ai-comment-responder' )
        );
    }

    public function handle_remove_api_key() {
        // Verify nonce first.
        check_admin_referer( 'replymind_remove_api_key' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        delete_option( 'replymind_api_key' );
        self::set_admin_notice( 'success', __( 'API key removed.', 'replymind-ai-comment-responder' ) );

        wp_safe_redirect( admin_url( 'admin.php?page=replymind-responder' ) );
        exit;
    }

    public function field_enabled() {
        $settings = ReplyMind_Utils::get_settings();
        printf(
            '<label><input type="checkbox" name="replymind_settings[enabled]" value="1" %s /> %s</label>',
            checked( '1', $settings['enabled'], false ),
            esc_html__( 'Enabled', 'replymind-ai-comment-responder' )
        );
    }

    public function field_mode() {
        $settings = ReplyMind_Utils::get_settings();
        printf(
            '<select name="replymind_settings[mode]">' .
            '<option value="suggestion" %s>%s</option>' .
            '<option value="auto" %s>%s</option>' .
            '</select>',
            selected( 'suggestion', $settings['mode'], false ),
            esc_html__( 'Suggestion Mode', 'replymind-ai-comment-responder' ),
            selected( 'auto', $settings['mode'], false ),
            esc_html__( 'Auto Reply Mode', 'replymind-ai-comment-responder' )
        );
        echo '<p class="description">' . esc_html__( 'Suggestion Mode saves the AI draft so you can review it before posting. Auto Reply Mode publishes replies automatically.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_provider() {
        $settings = ReplyMind_Utils::get_settings();
        printf(
            '<select id="replymind_provider" name="replymind_settings[provider]">' .
            '<option value="openai" %s>%s</option>' .
            '<option value="claude" %s>%s</option>' .
            '<option value="gemini" %s>%s</option>' .
            '</select>',
            selected( 'openai', $settings['provider'], false ),
            esc_html__( 'OpenAI', 'replymind-ai-comment-responder' ),
            selected( 'claude', $settings['provider'], false ),
            esc_html__( 'Anthropic Claude', 'replymind-ai-comment-responder' ),
            selected( 'gemini', $settings['provider'], false ),
            esc_html__( 'Google Gemini', 'replymind-ai-comment-responder' )
        );
        echo '<p class="description">' . esc_html__( 'Choose the AI provider used to generate comment replies.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_model() {
        $settings = ReplyMind_Utils::get_settings();
        $current  = $settings['model'];

        $openai_models = array(
            'gpt-5-nano'    => __( 'GPT-5 Nano — Fastest & cheapest', 'replymind-ai-comment-responder' ),
            'gpt-5-mini'    => __( 'GPT-5 Mini — Best value (recommended)', 'replymind-ai-comment-responder' ),
            'gpt-5'         => __( 'GPT-5 — Most powerful (newest)', 'replymind-ai-comment-responder' ),
            'gpt-4o-mini'   => __( 'GPT-4o Mini', 'replymind-ai-comment-responder' ),
            'gpt-4o'        => __( 'GPT-4o', 'replymind-ai-comment-responder' ),
            'gpt-4-turbo'   => __( 'GPT-4 Turbo', 'replymind-ai-comment-responder' ),
            'gpt-4'         => __( 'GPT-4', 'replymind-ai-comment-responder' ),
            'gpt-3.5-turbo' => __( 'GPT-3.5 Turbo (legacy)', 'replymind-ai-comment-responder' ),
        );

        $claude_models = array(
            'claude-haiku-4-5-20251001' => __( 'Claude Haiku 4.5 — Fastest & cheapest', 'replymind-ai-comment-responder' ),
            'claude-sonnet-4-6'         => __( 'Claude Sonnet 4.6 — Best value (recommended)', 'replymind-ai-comment-responder' ),
            'claude-opus-4-8'           => __( 'Claude Opus 4.8 — Most powerful (newest)', 'replymind-ai-comment-responder' ),
            'claude-opus-4-7'           => __( 'Claude Opus 4.7', 'replymind-ai-comment-responder' ),
            'claude-opus-4-6'           => __( 'Claude Opus 4.6', 'replymind-ai-comment-responder' ),
        );

        $gemini_models = array(
            'gemini-2.5-flash-lite' => __( 'Gemini 2.5 Flash Lite — Fastest & cheapest', 'replymind-ai-comment-responder' ),
            'gemini-2.5-flash'      => __( 'Gemini 2.5 Flash — Best value (recommended)', 'replymind-ai-comment-responder' ),
            'gemini-2.5-pro'        => __( 'Gemini 2.5 Pro', 'replymind-ai-comment-responder' ),
            'gemini-3-pro'          => __( 'Gemini 3 Pro — Most powerful (newest)', 'replymind-ai-comment-responder' ),
        );

        echo '<select id="replymind_model" name="replymind_settings[model]">';

        foreach ( $openai_models as $value => $label ) {
            printf(
                '<option value="%s" data-provider="openai" %s>%s</option>',
                esc_attr( $value ),
                selected( $current, $value, false ),
                esc_html( $label )
            );
        }

        foreach ( $claude_models as $value => $label ) {
            printf(
                '<option value="%s" data-provider="claude" %s>%s</option>',
                esc_attr( $value ),
                selected( $current, $value, false ),
                esc_html( $label )
            );
        }

        foreach ( $gemini_models as $value => $label ) {
            printf(
                '<option value="%s" data-provider="gemini" %s>%s</option>',
                esc_attr( $value ),
                selected( $current, $value, false ),
                esc_html( $label )
            );
        }

        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Models are listed from lowest to highest cost. Only models for the selected provider are shown.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_tone() {
        $settings = ReplyMind_Utils::get_settings();
        $tones    = array(
            'professional' => __( 'Professional — formal, respectful, business-like', 'replymind-ai-comment-responder' ),
            'friendly'     => __( 'Friendly — warm, welcoming, positive', 'replymind-ai-comment-responder' ),
            'casual'       => __( 'Casual — relaxed, conversational, approachable', 'replymind-ai-comment-responder' ),
            'empathetic'   => __( 'Empathetic — understanding, supportive, acknowledges feelings', 'replymind-ai-comment-responder' ),
            'formal'       => __( 'Formal — authoritative, structured, academic/corporate', 'replymind-ai-comment-responder' ),
            'concise'      => __( 'Concise — 1-2 sentences only, no padding', 'replymind-ai-comment-responder' ),
        );
        echo '<select name="replymind_settings[tone]">';
        foreach ( $tones as $value => $label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $value ),
                selected( $settings['tone'], $value, false ),
                esc_html( $label )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Tone the AI uses when writing replies.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_response_length() {
        $settings = ReplyMind_Utils::get_settings();
        $lengths  = array(
            'short'    => __( 'Short — 2-3 sentences (recommended for most blogs)', 'replymind-ai-comment-responder' ),
            'medium'   => __( 'Medium — 4-5 sentences (one paragraph)', 'replymind-ai-comment-responder' ),
            'detailed' => __( 'Detailed — 2-3 paragraphs (comprehensive replies)', 'replymind-ai-comment-responder' ),
        );
        echo '<select name="replymind_settings[response_length]">';
        foreach ( $lengths as $value => $label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $value ),
                selected( $settings['response_length'], $value, false ),
                esc_html( $label )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Controls how long AI-generated replies are.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_language() {
        $settings  = ReplyMind_Utils::get_settings();
        $languages = array(
            'auto' => __( 'Auto-detect — reply in the same language as the comment', 'replymind-ai-comment-responder' ),
            'en'   => __( 'English', 'replymind-ai-comment-responder' ),
            'es'   => __( 'Spanish (Español)', 'replymind-ai-comment-responder' ),
            'fr'   => __( 'French (Français)', 'replymind-ai-comment-responder' ),
            'de'   => __( 'German (Deutsch)', 'replymind-ai-comment-responder' ),
            'it'   => __( 'Italian (Italiano)', 'replymind-ai-comment-responder' ),
            'pt'   => __( 'Portuguese (Português)', 'replymind-ai-comment-responder' ),
            'hi'   => __( 'Hindi (हिन्दी)', 'replymind-ai-comment-responder' ),
            'ar'   => __( 'Arabic (العربية)', 'replymind-ai-comment-responder' ),
            'ja'   => __( 'Japanese (日本語)', 'replymind-ai-comment-responder' ),
            'zh'   => __( 'Chinese (中文)', 'replymind-ai-comment-responder' ),
        );
        echo '<select name="replymind_settings[language]">';
        foreach ( $languages as $value => $label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $value ),
                selected( $settings['language'], $value, false ),
                esc_html( $label )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Set a fixed reply language, or let the AI automatically match the commenter\'s language.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_prompt() {
        $settings = ReplyMind_Utils::get_settings();
        printf(
            '<textarea name="replymind_settings[prompt]" rows="5" cols="50" class="large-text">%s</textarea>',
            esc_textarea( $settings['prompt'] )
        );
        echo '<p class="description">' . esc_html__( 'Custom system prompt sent to the AI for every reply. Keep it concise.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    // -------------------------------------------------------------------------
    // Welcome banner + guided tour
    // -------------------------------------------------------------------------

    /**
     * Returns true when the current user has neither taken nor dismissed the
     * onboarding tour. Progress is tracked per-user so multi-author blogs
     * onboard each editor independently.
     */
    private function onboarding_active() {
        return ! (bool) get_user_meta( get_current_user_id(), 'replymind_onboarding_dismissed', true );
    }

    private function render_welcome_banner() {
        if ( ! $this->onboarding_active() ) {
            return;
        }

        $dismiss_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=replymind_dismiss_onboarding' ),
            'replymind_dismiss_onboarding'
        );
        ?>
        <div class="replymind-welcome-banner">
            <div class="replymind-welcome-body">
                <h3><?php esc_html_e( 'Welcome to ReplyMind!', 'replymind-ai-comment-responder' ); ?></h3>
                <p><?php esc_html_e( 'Take a 60-second tour to see how AI replies, rules, sentiment, and analytics fit together — every feature is free.', 'replymind-ai-comment-responder' ); ?></p>
            </div>
            <div class="replymind-welcome-actions">
                <button type="button" id="replymind-start-tour" class="button button-primary">
                    <?php esc_html_e( 'Take the tour', 'replymind-ai-comment-responder' ); ?>
                </button>
                <a href="<?php echo esc_url( $dismiss_url ); ?>" class="replymind-welcome-dismiss">
                    <?php esc_html_e( 'Skip', 'replymind-ai-comment-responder' ); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Dismisses the onboarding tour for the current user. Also fires when the
     * tour completes (final step's Done button hits this URL).
     */
    public function handle_dismiss_onboarding() {
        check_admin_referer( 'replymind_dismiss_onboarding' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }
        update_user_meta( get_current_user_id(), 'replymind_onboarding_dismissed', 1 );
        wp_safe_redirect( admin_url( 'admin.php?page=replymind-responder' ) );
        exit;
    }


    // -------------------------------------------------------------------------
    // Advanced settings field renderers (Reply Rules companion settings —
    // sentiment, scheduler, email approval, WooCommerce, category-provider
    // overrides, white-label). All bundled free from 1.1 onwards.
    // -------------------------------------------------------------------------

    public function field_email_approval() {
        $pro = ReplyMind_Utils::get_pro_settings();
        printf(
            '<label><input type="checkbox" name="replymind_pro_settings[email_approval_enabled]" value="1" %s /> %s</label>',
            checked( '1', $pro['email_approval_enabled'], false ),
            esc_html__( 'Email the post author when an AI draft is ready for review', 'replymind-ai-comment-responder' )
        );
        echo '<p><label for="replymind_email_approval_recipient">' . esc_html__( 'Fallback recipient email', 'replymind-ai-comment-responder' ) . '</label><br />';
        printf(
            '<input type="email" id="replymind_email_approval_recipient" name="replymind_pro_settings[email_approval_recipient]" value="%s" class="regular-text" />',
            esc_attr( $pro['email_approval_recipient'] )
        );
        echo '</p><p class="description">' . esc_html__( 'Used when the post has no author or the author has no email. Only fires in Suggestion mode.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_sentiment() {
        $pro     = ReplyMind_Utils::get_pro_settings();
        $actions = array(
            'flag'       => __( 'Flag for manual review', 'replymind-ai-comment-responder' ),
            'skip'       => __( 'Skip — do not generate a reply', 'replymind-ai-comment-responder' ),
            'empathetic' => __( 'Override tone to Empathetic automatically', 'replymind-ai-comment-responder' ),
        );
        printf(
            '<label><input type="checkbox" name="replymind_pro_settings[sentiment_enabled]" value="1" %s /> %s</label>',
            checked( '1', $pro['sentiment_enabled'], false ),
            esc_html__( 'Detect comment sentiment before generating a reply', 'replymind-ai-comment-responder' )
        );
        echo '<p><label>' . esc_html__( 'When comment is negative/frustrated:', 'replymind-ai-comment-responder' ) . '</label><br />';
        echo '<select name="replymind_pro_settings[sentiment_negative_action]">';
        foreach ( $actions as $val => $lbl ) {
            printf( '<option value="%s" %s>%s</option>', esc_attr( $val ), selected( $pro['sentiment_negative_action'], $val, false ), esc_html( $lbl ) );
        }
        echo '</select></p>';
        echo '<p class="description">' . esc_html__( 'Sentiment is detected locally using keyword scoring. No external API is called.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_schedule() {
        $pro = ReplyMind_Utils::get_pro_settings();
        printf(
            '<label><input type="checkbox" name="replymind_pro_settings[schedule_enabled]" value="1" %s /> %s</label>',
            checked( '1', $pro['schedule_enabled'], false ),
            esc_html__( 'Delay Auto Mode replies so they do not appear instant', 'replymind-ai-comment-responder' )
        );
        echo '<p><label for="replymind_schedule_delay_hours">' . esc_html__( 'Delay (hours)', 'replymind-ai-comment-responder' ) . '</label> ';
        printf(
            '<input type="number" id="replymind_schedule_delay_hours" name="replymind_pro_settings[schedule_delay_hours]" value="%d" min="1" max="168" style="width:70px;" /></p>',
            (int) $pro['schedule_delay_hours']
        );
        echo '<p class="description">' . esc_html__( 'Reply publishes this many hours after the original comment. Max 168 hours (7 days). Applies to Auto Mode only.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_multi_provider() {
        $pro      = ReplyMind_Utils::get_pro_settings();
        $mappings = isset( $pro['category_providers'] ) ? (array) $pro['category_providers'] : array();

        // Build a grouped list of every public taxonomy the site knows about:
        // WP core (category, post_tag), WooCommerce (product_cat, product_tag),
        // and any custom taxonomy the site has registered. Each taxonomy's
        // terms are rendered inside its own <optgroup>.
        $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
        $taxonomy_groups = array();
        foreach ( $taxonomies as $tax ) {
            $terms = get_terms( array(
                'taxonomy'   => $tax->name,
                'hide_empty' => false,
                'number'     => 500,
            ) );
            if ( is_wp_error( $terms ) || empty( $terms ) ) {
                continue;
            }
            $group_terms = array();
            foreach ( $terms as $term ) {
                $group_terms[] = array(
                    'value' => $tax->name . '::' . (int) $term->term_id,
                    'label' => $term->name,
                );
            }
            $taxonomy_groups[] = array(
                'taxonomy' => $tax->name,
                'label'    => isset( $tax->labels->singular_name ) && $tax->labels->singular_name
                    ? $tax->labels->singular_name
                    : $tax->name,
                'terms'    => $group_terms,
            );
        }

        // Model catalogs — must match the sanitize allowlist in
        // ReplyMind_Utils::sanitize_pro_settings().
        $openai_models = array(
            'gpt-5-nano'    => 'GPT-5 Nano',
            'gpt-5-mini'    => 'GPT-5 Mini',
            'gpt-5'         => 'GPT-5',
            'gpt-4o-mini'   => 'GPT-4o Mini',
            'gpt-4o'        => 'GPT-4o',
            'gpt-4-turbo'   => 'GPT-4 Turbo',
            'gpt-4'         => 'GPT-4',
            'gpt-3.5-turbo' => 'GPT-3.5 Turbo',
        );
        $claude_models = array(
            'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5',
            'claude-sonnet-4-6'         => 'Claude Sonnet 4.6',
            'claude-opus-4-8'           => 'Claude Opus 4.8',
            'claude-opus-4-7'           => 'Claude Opus 4.7',
            'claude-opus-4-6'           => 'Claude Opus 4.6',
        );
        $gemini_models = array(
            'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash Lite',
            'gemini-2.5-flash'      => 'Gemini 2.5 Flash',
            'gemini-2.5-pro'        => 'Gemini 2.5 Pro',
            'gemini-3-pro'          => 'Gemini 3 Pro',
        );

        printf(
            '<label><input type="checkbox" name="replymind_pro_settings[multi_provider_enabled]" value="1" %s /> %s</label>',
            checked( '1', $pro['multi_provider_enabled'], false ),
            esc_html__( 'Use a different AI provider / model for specific taxonomy terms', 'replymind-ai-comment-responder' )
        );
        echo '<p class="description">' . esc_html__( 'Route posts by any taxonomy term — blog categories, WooCommerce product categories, custom taxonomies. First matching term wins.', 'replymind-ai-comment-responder' ) . '</p>';

        // Emit a single canonical taxonomy <select> template so the JS can
        // clone it into new rows without re-generating HTML.
        $term_select_options = '<option value="">' . esc_html__( '— Category / Taxonomy Term —', 'replymind-ai-comment-responder' ) . '</option>';
        foreach ( $taxonomy_groups as $group ) {
            $term_select_options .= '<optgroup label="' . esc_attr( $group['label'] ) . '">';
            foreach ( $group['terms'] as $term ) {
                $term_select_options .= '<option value="' . esc_attr( $term['value'] ) . '">' . esc_html( $term['label'] ) . '</option>';
            }
            $term_select_options .= '</optgroup>';
        }

        // Build the pre-populated rows from saved mappings.
        echo '<div id="rm-cat-providers">';
        foreach ( $mappings as $i => $mapping ) {
            $sel_taxonomy = isset( $mapping['taxonomy'] ) ? (string) $mapping['taxonomy'] : 'category';
            $sel_term_id  = isset( $mapping['term_id'] )
                ? (int) $mapping['term_id']
                : (int) ( $mapping['category_id'] ?? 0 );
            $sel_value    = $sel_taxonomy . '::' . $sel_term_id;
            $prov_selected  = isset( $mapping['provider'] ) ? (string) $mapping['provider'] : 'openai';
            $model_selected = isset( $mapping['model'] ) ? (string) $mapping['model'] : '';

            echo '<div class="rm-cat-row">';

            // Term selector. Two hidden inputs receive the split values on
            // change so the server-side sanitizer can read them directly.
            // The visible <select> holds the compound "taxonomy::term_id" so
            // the browser can pre-select on page load via a single value.
            printf(
                '<select class="rm-cat-term" data-index="%d">',
                (int) $i
            );
            echo '<option value="">' . esc_html__( '— Category / Taxonomy Term —', 'replymind-ai-comment-responder' ) . '</option>';
            foreach ( $taxonomy_groups as $group ) {
                echo '<optgroup label="' . esc_attr( $group['label'] ) . '">';
                foreach ( $group['terms'] as $term ) {
                    printf(
                        '<option value="%s" %s>%s</option>',
                        esc_attr( $term['value'] ),
                        selected( $sel_value, $term['value'], false ),
                        esc_html( $term['label'] )
                    );
                }
                echo '</optgroup>';
            }
            echo '</select>';

            printf(
                '<input type="hidden" name="replymind_pro_settings[category_providers][%d][taxonomy]" class="rm-cat-taxonomy-input" value="%s" />',
                (int) $i,
                esc_attr( $sel_taxonomy )
            );
            printf(
                '<input type="hidden" name="replymind_pro_settings[category_providers][%d][term_id]" class="rm-cat-term-input" value="%d" />',
                (int) $i,
                (int) $sel_term_id
            );

            // Provider select.
            printf(
                '<select name="replymind_pro_settings[category_providers][%d][provider]" class="rm-cat-provider">',
                (int) $i
            );
            foreach ( array( 'openai' => 'OpenAI', 'claude' => 'Claude', 'gemini' => 'Gemini' ) as $val => $label ) {
                printf(
                    '<option value="%s" %s>%s</option>',
                    esc_attr( $val ),
                    selected( $prov_selected, $val, false ),
                    esc_html( $label )
                );
            }
            echo '</select>';

            // Model select — all providers' models emitted; JS filters by data-provider.
            printf(
                '<select name="replymind_pro_settings[category_providers][%d][model]" class="rm-cat-model">',
                (int) $i
            );
            foreach ( $openai_models as $val => $label ) {
                printf(
                    '<option value="%s" data-provider="openai" %s>%s</option>',
                    esc_attr( $val ),
                    selected( $model_selected, $val, false ),
                    esc_html( $label )
                );
            }
            foreach ( $claude_models as $val => $label ) {
                printf(
                    '<option value="%s" data-provider="claude" %s>%s</option>',
                    esc_attr( $val ),
                    selected( $model_selected, $val, false ),
                    esc_html( $label )
                );
            }
            foreach ( $gemini_models as $val => $label ) {
                printf(
                    '<option value="%s" data-provider="gemini" %s>%s</option>',
                    esc_attr( $val ),
                    selected( $model_selected, $val, false ),
                    esc_html( $label )
                );
            }
            echo '</select>';

            printf(
                '<button type="button" class="button rm-cat-remove">%s</button>',
                esc_html__( 'Remove', 'replymind-ai-comment-responder' )
            );
            echo '</div>';
        }
        echo '</div>';

        printf(
            '<button type="button" id="rm-add-cat-provider" class="button">+ %s</button>',
            esc_html__( 'Add Taxonomy Override', 'replymind-ai-comment-responder' )
        );

        // Localise the JS with the canonical dropdown HTML + model catalogs.
        wp_localize_script(
            'replymind-multi-provider',
            'replyMindCatProvider',
            array(
                'termOptions'  => $term_select_options,
                'openaiModels' => $openai_models,
                'claudeModels' => $claude_models,
                'geminiModels' => $gemini_models,
                'removeLabel'  => __( 'Remove', 'replymind-ai-comment-responder' ),
            )
        );
    }

    public function field_woocommerce() {
        $pro = ReplyMind_Utils::get_pro_settings();
        printf(
            '<label><input type="checkbox" name="replymind_pro_settings[woocommerce_enabled]" value="1" %s /> %s</label>',
            checked( '1', $pro['woocommerce_enabled'], false ),
            esc_html__( 'Also generate AI replies for WooCommerce product reviews', 'replymind-ai-comment-responder' )
        );
        echo '<p class="description">' . esc_html__( 'Product context (name, description, star rating) is injected into the prompt.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $valid_tabs = array( 'settings', 'rules', 'analytics', 'logs', 'batch' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = ( isset( $_GET['tab'] ) && in_array( sanitize_key( wp_unslash( $_GET['tab'] ) ), $valid_tabs, true ) ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $tabs = array(
            'settings'  => __( 'Settings', 'replymind-ai-comment-responder' ),
            'rules'     => __( 'Reply Rules', 'replymind-ai-comment-responder' ),
            'analytics' => __( 'Analytics', 'replymind-ai-comment-responder' ),
            'logs'      => __( 'Logs', 'replymind-ai-comment-responder' ),
            'batch'     => __( 'Batch Process', 'replymind-ai-comment-responder' ),
        );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'ReplyMind - AI Comment Responder', 'replymind-ai-comment-responder' ); ?></h1>

            <nav class="nav-tab-wrapper wp-clearfix replymind-tab-wrapper" role="tablist" aria-label="<?php esc_attr_e( 'ReplyMind sections', 'replymind-ai-comment-responder' ); ?>">
                <?php foreach ( $tabs as $slug => $label ) :
                    $url = admin_url( 'admin.php?page=replymind-responder&tab=' . $slug );
                    ?>
                    <a href="<?php echo esc_url( $url ); ?>"
                       role="tab"
                       aria-controls="replymind-pane-<?php echo esc_attr( $slug ); ?>"
                       aria-selected="<?php echo $active_tab === $slug ? 'true' : 'false'; ?>"
                       data-replymind-tab="<?php echo esc_attr( $slug ); ?>"
                       class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html( $label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="replymind-tab-body">
                <?php /* All 5 panes are rendered up-front. Only the active one
                        is visible via CSS. Switching tabs is instant — no
                        page reload, no AJAX round-trip. Full URL still
                        updates via history.pushState so bookmarks + browser
                        back/forward keep working. */ ?>

                <div id="replymind-pane-settings" class="replymind-tab-pane <?php echo 'settings' === $active_tab ? 'is-active' : ''; ?>" role="tabpanel" aria-labelledby="replymind-tab-settings">
                    <?php $this->render_welcome_banner(); ?>
                    <form method="post" action="options.php">
                        <?php
                        settings_fields( 'replymind_settings_group' );
                        do_settings_sections( 'replymind_settings' );
                        submit_button();
                        ?>
                    </form>
                </div>

                <div id="replymind-pane-rules" class="replymind-tab-pane <?php echo 'rules' === $active_tab ? 'is-active' : ''; ?>" role="tabpanel">
                    <?php ( new ReplyMind_Reply_Rules() )->render_admin(); ?>
                </div>

                <div id="replymind-pane-analytics" class="replymind-tab-pane <?php echo 'analytics' === $active_tab ? 'is-active' : ''; ?>" role="tabpanel">
                    <?php ( new ReplyMind_Analytics() )->render_admin(); ?>
                </div>

                <div id="replymind-pane-logs" class="replymind-tab-pane <?php echo 'logs' === $active_tab ? 'is-active' : ''; ?>" role="tabpanel">
                    <?php $this->render_logs_tab(); ?>
                </div>

                <div id="replymind-pane-batch" class="replymind-tab-pane <?php echo 'batch' === $active_tab ? 'is-active' : ''; ?>" role="tabpanel">
                    <?php $this->render_batch_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Renders the Logs tab content.
     */
    private function render_logs_tab() {
        // The "Logs cleared" success message is rendered by admin_notices()
        // via a per-user transient set in handle_clear_logs().

        $logs = get_option( 'replymind_logs', array() );

        echo '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">';
        echo '<h2 style="margin:0;">' . esc_html__( 'AI Reply Log', 'replymind-ai-comment-responder' ) . '</h2>';

        if ( ! empty( $logs ) ) {
            ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="replymind_clear_logs" />
                <?php wp_nonce_field( 'replymind_clear_logs' ); ?>
                <button type="submit" class="button button-secondary"
                        onclick="return confirm('<?php echo esc_js( __( 'Clear all log entries? This cannot be undone.', 'replymind-ai-comment-responder' ) ); ?>');">
                    <?php esc_html_e( 'Clear Logs', 'replymind-ai-comment-responder' ); ?>
                </button>
            </form>
            <?php
        }

        echo '</div>';

        if ( empty( $logs ) ) {
            echo '<p>' . esc_html__( 'No log entries yet. AI reply activity will appear here.', 'replymind-ai-comment-responder' ) . '</p>';
            return;
        }

        echo '<p style="color:#646970;">' . sprintf(
            /* translators: %d: number of log entries */
            esc_html__( 'Showing the %d most recent entries.', 'replymind-ai-comment-responder' ),
            count( $logs )
        ) . '</p>';

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th style="width:150px;">' . esc_html__( 'Date / Time', 'replymind-ai-comment-responder' ) . '</th>';
        echo '<th style="width:200px;">' . esc_html__( 'Comment', 'replymind-ai-comment-responder' ) . '</th>';
        echo '<th style="width:150px;">' . esc_html__( 'Post', 'replymind-ai-comment-responder' ) . '</th>';
        echo '<th style="width:80px;">'  . esc_html__( 'Status', 'replymind-ai-comment-responder' ) . '</th>';
        echo '<th>' . esc_html__( 'AI Reply', 'replymind-ai-comment-responder' ) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ( $logs as $entry ) {
            $comment_id   = absint( $entry['comment_id'] );
            $comment      = get_comment( $comment_id );
            $post_title   = '—';
            $post_link    = '';
            $comment_link = admin_url( 'comment.php?action=editcomment&c=' . $comment_id );
            $comment_text = '#' . $comment_id;

            if ( $comment ) {
                $edit_link = get_edit_comment_link( $comment_id );
                if ( $edit_link ) {
                    $comment_link = $edit_link;
                }
                $comment_text = '#' . $comment_id . ' — ' . wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 8, '...' );

                $post = get_post( $comment->comment_post_ID );
                if ( $post ) {
                    $post_title = get_the_title( $post );
                    $post_link  = get_edit_post_link( $post->ID );
                }
            }

            $is_success   = 'success' === $entry['status'];
            $status_class = $is_success ? 'replymind-status-generated' : 'replymind-status-error';
            $status_label = $is_success ? __( 'Success', 'replymind-ai-comment-responder' ) : __( 'Error', 'replymind-ai-comment-responder' );

            // For success entries show the reply text; for errors show the error message.
            $reply_cell = '';
            if ( $is_success && ! empty( $entry['reply'] ) ) {
                $reply_cell = esc_html( $entry['reply'] );
            } elseif ( ! $is_success && ! empty( $entry['message'] ) ) {
                $reply_cell = '<span style="color:#842029;">' . esc_html( $entry['message'] ) . '</span>';
            } else {
                $reply_cell = '<span style="color:#646970;">—</span>';
            }

            echo '<tr>';
            echo '<td>' . esc_html( $entry['time'] ) . '</td>';
            echo '<td>';
            printf( '<a href="%s">%s</a>', esc_url( $comment_link ), esc_html( $comment_text ) );
            echo '</td>';
            echo '<td>';
            if ( $post_link ) {
                printf( '<a href="%s">%s</a>', esc_url( $post_link ), esc_html( $post_title ) );
            } else {
                echo esc_html( $post_title );
            }
            echo '</td>';
            echo '<td><span class="replymind-status ' . esc_attr( $status_class ) . '">' . esc_html( $status_label ) . '</span></td>';
            echo '<td style="font-size:12px;line-height:1.5;">' . $reply_cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    /**
     * Enqueues the tiny CSS that keeps the sidebar menu icon at full colour
     * and correct size. The sidebar is visible on every admin screen, so
     * this loads globally — separate from the page-specific admin.css so
     * we're not paying the 15KB tax on every admin page load.
     */
    public function enqueue_menu_icon_style() {
        wp_enqueue_style(
            'replymind-menu',
            REPLYMIND_PLUGIN_URL . 'admin/css/replymind-menu.css',
            array(),
            REPLYMIND_VERSION
        );
    }

    /**
     * Replaces WordPress's default "Thank you for creating with WordPress"
     * footer on ReplyMind's own settings page with a "Powered by ReplyMind"
     * credit that links to the plugin's product page.
     */
    public function filter_admin_footer_text( $text ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'toplevel_page_replymind-responder' !== $screen->id ) {
            return $text;
        }

        return sprintf(
            /* translators: 1: opening anchor tag, 2: closing anchor tag */
            esc_html__( 'Powered by %1$sReplyMind%2$s', 'replymind-ai-comment-responder' ),
            '<a href="https://approidtech.com/replymind/" target="_blank" rel="noopener noreferrer">',
            '</a>'
        );
    }

    /**
     * Enqueues the plugin's admin CSS and JS on the pages that need them.
     *
     * Called on the admin_enqueue_scripts hook so all assets are properly
     * registered with WordPress instead of printed inline.
     *
     * @param string $hook Current admin page hook suffix.
     */
    public function enqueue_admin_assets( $hook ) {
        $settings_hook = 'toplevel_page_replymind-responder';

        // Settings + Batch tabs (both live on our settings page).
        if ( $hook === $settings_hook ) {
            // Navigation-only read: which tab is the user viewing? No state
            // change, so no nonce is required.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';

            // The Pro preview block on the Settings tab styles itself via the
            // shared admin CSS — enqueue it once for the whole settings page.
            wp_enqueue_style(
                'replymind-admin',
                REPLYMIND_PLUGIN_URL . 'admin/css/replymind-admin.css',
                array(),
                REPLYMIND_VERSION
            );

            // Nav-tab click safety net — force-navigates on tab click so
            // no ambient WP admin JS or overlay can swallow the first click.
            // Loaded on every tab of the plugin page. Uses filemtime for the
            // cache-buster so any edit to this JS immediately invalidates
            // the browser cache — critical for iterating on click-handling
            // logic across WP admin theme + browser combinations.
            $nav_tabs_js = REPLYMIND_PLUGIN_DIR . 'admin/js/replymind-nav-tabs.js';
            $nav_tabs_ver = file_exists( $nav_tabs_js ) ? filemtime( $nav_tabs_js ) : REPLYMIND_VERSION;
            wp_enqueue_script(
                'replymind-nav-tabs',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-nav-tabs.js',
                array(),
                $nav_tabs_ver,
                true
            );

            // All 5 tabs' HTML is rendered on the same page (the switcher
            // toggles which one is visible), so every tab's JS needs to be
            // enqueued regardless of which slug is in the URL.

            // Settings tab widgets (provider/model dropdown filter).
            wp_enqueue_script(
                'replymind-settings',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-settings.js',
                array( 'jquery' ),
                REPLYMIND_VERSION,
                true
            );
            // Multi-Provider by Category — repeatable row editor. Localize
            // fires from field_multi_provider() during Settings render.
            wp_enqueue_script(
                'replymind-multi-provider',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-multi-provider.js',
                array( 'jquery' ),
                REPLYMIND_VERSION,
                true
            );
            // Rules tab — drag-sort + modal editor. Localize fires from
            // ReplyMind_Tab_Rules::render() when the pane renders.
            wp_enqueue_script(
                'replymind-rules',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-rules.js',
                array( 'jquery', 'jquery-ui-sortable' ),
                REPLYMIND_VERSION,
                true
            );
            // Batch tab — progress-bar processing.
            wp_enqueue_script(
                'replymind-batch',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-batch.js',
                array( 'jquery' ),
                REPLYMIND_VERSION,
                true
            );
            $batch_settings = ReplyMind_Utils::get_settings();
            wp_localize_script(
                'replymind-batch',
                'replyMindBatch',
                array(
                    'nonce'          => wp_create_nonce( 'replymind_batch_nonce' ),
                    'isSuggestion'   => ( 'suggestion' === $batch_settings['mode'] ) ? 1 : 0,
                    'draftFilterUrl' => admin_url( 'edit-comments.php?replymind_filter=drafts' ),
                    'commentsUrl'    => admin_url( 'edit-comments.php' ),
                    'i18n'           => array(
                        'loading'           => __( 'Loading…', 'replymind-ai-comment-responder' ),
                        'noneToProcess'     => __( '0 — nothing to process.', 'replymind-ai-comment-responder' ),
                        'noDraftsPending'   => __( '0 — no drafts pending.', 'replymind-ai-comment-responder' ),
                        'errorLoadingCount' => __( 'Error loading count.', 'replymind-ai-comment-responder' ),
                        'stoppedGenerate'   => __( 'Stopped. Click "Generate AI Replies for All" to resume.', 'replymind-ai-comment-responder' ),
                        'stoppedPublish'    => __( 'Stopped. Click "Publish All Drafts" to resume.', 'replymind-ai-comment-responder' ),
                        'errorPrefix'       => __( 'Error: ', 'replymind-ai-comment-responder' ),
                        'unknownError'      => __( 'Unknown error.', 'replymind-ai-comment-responder' ),
                        'requestFailed'     => __( 'Request failed. Check your server error log.', 'replymind-ai-comment-responder' ),
                        'processing'        => __( 'Processing', 'replymind-ai-comment-responder' ),
                        'publishing'        => __( 'Publishing', 'replymind-ai-comment-responder' ),
                        'repliesGenerated'  => __( 'replies generated', 'replymind-ai-comment-responder' ),
                        'repliesPublished'  => __( 'replies published', 'replymind-ai-comment-responder' ),
                        'errors'            => __( 'errors (check Logs tab)', 'replymind-ai-comment-responder' ),
                        'viewDrafts'        => __( 'View comments with AI drafts', 'replymind-ai-comment-responder' ),
                        'viewComments'      => __( 'View comments', 'replymind-ai-comment-responder' ),
                        'allPublished'      => __( 'all published.', 'replymind-ai-comment-responder' ),
                    ),
                )
            );

            // Info-icon tooltips need dashicons.
            wp_enqueue_style( 'dashicons' );

            // First-run guided tour — only load its assets when the user
            // hasn't already dismissed the banner.
            if ( $this->onboarding_active() ) {
                    wp_enqueue_style( 'wp-pointer' );
                    wp_enqueue_script(
                        'replymind-onboarding',
                        REPLYMIND_PLUGIN_URL . 'admin/js/replymind-onboarding.js',
                        array( 'jquery', 'wp-pointer' ),
                        REPLYMIND_VERSION,
                        true
                    );
                    wp_localize_script(
                        'replymind-onboarding',
                        'replyMindOnboarding',
                        array(
                            'dismissUrl' => wp_nonce_url(
                                admin_url( 'admin-post.php?action=replymind_dismiss_onboarding' ),
                                'replymind_dismiss_onboarding'
                            ),
                            'i18n' => array(
                                'next' => __( 'Next', 'replymind-ai-comment-responder' ),
                                'back' => __( 'Back', 'replymind-ai-comment-responder' ),
                                'done' => __( 'Done', 'replymind-ai-comment-responder' ),
                                'skip' => __( 'Skip tour', 'replymind-ai-comment-responder' ),
                            ),
                            'steps' => array(
                                array(
                                    'selector' => '#replymind_provider',
                                    'title'    => __( 'Step 1 · Pick your AI provider', 'replymind-ai-comment-responder' ),
                                    'body'     => __( 'ReplyMind supports OpenAI, Claude, and Gemini. Choose the provider you have configured under Settings → AI. Your model preference below controls which model ReplyMind asks core to route through.', 'replymind-ai-comment-responder' ),
                                    'edge'     => 'top',
                                    'align'    => 'left',
                                ),
                                array(
                                    'selector' => '.replymind-advanced-intro',
                                    'title'    => __( 'Step 2 · Advanced features — all free', 'replymind-ai-comment-responder' ),
                                    'body'     => __( 'Enable Sentiment Detection, Email Approval, Reply Scheduling, per-category providers, and more. Hover the ⓘ icons for what each one does. Every previously-paid Pro feature lives here.', 'replymind-ai-comment-responder' ),
                                    'edge'     => 'top',
                                    'align'    => 'left',
                                ),
                                array(
                                    'selector' => 'a.nav-tab[href*="tab=rules"]',
                                    'title'    => __( 'Step 3 · Reply Rules', 'replymind-ai-comment-responder' ),
                                    'body'     => __( 'Create rules that skip spammy keywords, flag support complaints for review, or automatically switch tone for praise. First matching rule wins.', 'replymind-ai-comment-responder' ),
                                    'edge'     => 'top',
                                    'align'    => 'center',
                                ),
                                array(
                                    'selector' => 'a.nav-tab[href*="tab=analytics"]',
                                    'title'    => __( 'Step 4 · Analytics', 'replymind-ai-comment-responder' ),
                                    'body'     => __( 'See a 30-day activity chart, top posts by reply volume, sentiment breakdown, and recent errors. All local — no third-party tracking.', 'replymind-ai-comment-responder' ),
                                    'edge'     => 'top',
                                    'align'    => 'center',
                                ),
                                array(
                                    'selector' => 'a.nav-tab[href*="tab=batch"]',
                                    'title'    => __( 'Step 5 · Batch process existing comments', 'replymind-ai-comment-responder' ),
                                    'body'     => __( 'Point ReplyMind at a site that already has hundreds of comments and generate replies for all of them with a live progress bar. That is it — you are ready to start!', 'replymind-ai-comment-responder' ),
                                    'edge'     => 'top',
                                    'align'    => 'center',
                                ),
                            ),
                        )
                    );
                }
        }

        // Comments list page — modal editor + status pill styling.
        if ( 'edit-comments.php' === $hook ) {
            wp_enqueue_style(
                'replymind-admin',
                REPLYMIND_PLUGIN_URL . 'admin/css/replymind-admin.css',
                array(),
                REPLYMIND_VERSION
            );

            wp_enqueue_script(
                'replymind-comments',
                REPLYMIND_PLUGIN_URL . 'admin/js/replymind-comments.js',
                array( 'jquery' ),
                REPLYMIND_VERSION,
                true
            );

            $comments_settings = ReplyMind_Utils::get_settings();

            wp_localize_script(
                'replymind-comments',
                'replyMindComments',
                array(
                    'mode'        => $comments_settings['mode'],
                    'submitNonce' => wp_create_nonce( 'replymind_submit_reply' ),
                    'i18n'        => array(
                        'editDraftHeader' => __( 'Edit AI Draft Reply', 'replymind-ai-comment-responder' ),
                        'publishReply'    => __( 'Publish Reply', 'replymind-ai-comment-responder' ),
                        'cancel'          => __( 'Cancel', 'replymind-ai-comment-responder' ),
                        'publishing'      => __( 'Publishing…', 'replymind-ai-comment-responder' ),
                        'replyEmpty'      => __( 'Reply cannot be empty.', 'replymind-ai-comment-responder' ),
                        'failedToPublish' => __( 'Failed to publish.', 'replymind-ai-comment-responder' ),
                        'requestFailed'   => __( 'Request failed. Try again.', 'replymind-ai-comment-responder' ),
                        'published'       => __( 'Published', 'replymind-ai-comment-responder' ),
                    ),
                )
            );
        }
    }

    // -------------------------------------------------------------------------
    // Admin notices
    // -------------------------------------------------------------------------

    /**
     * Returns the per-user transient key used for one-shot admin notices.
     *
     * Notices are stored in a transient instead of being passed through
     * URL query args so admin_notices() never reads unverified $_GET data.
     */
    private static function notice_key() {
        return 'replymind_notice_' . get_current_user_id();
    }

    /**
     * Stores a one-shot admin notice for the current user.
     *
     * @param string $type    'success' | 'error' | 'warning' | 'info'.
     * @param string $message Already-translated message.
     */
    public static function set_admin_notice( $type, $message ) {
        $allowed = array( 'success', 'error', 'warning', 'info' );
        if ( ! in_array( $type, $allowed, true ) ) {
            $type = 'info';
        }
        set_transient(
            self::notice_key(),
            array(
                'type'    => $type,
                'message' => (string) $message,
            ),
            MINUTE_IN_SECONDS
        );
    }

    public function admin_notices() {
        // One-shot transient notice (set by handlers before redirecting).
        $key    = self::notice_key();
        $notice = get_transient( $key );
        if ( is_array( $notice ) && ! empty( $notice['type'] ) && ! empty( $notice['message'] ) ) {
            delete_transient( $key );
            printf(
                '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
                esc_attr( $notice['type'] ),
                esc_html( $notice['message'] )
            );
        }


        // Comments-list draft filter notice. The filter URL is a navigation
        // bookmark — it's a read-only display filter, not a state change, so
        // a nonce is neither needed nor appropriate here. The value is
        // strictly compared to a literal.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter_param = isset( $_GET['replymind_filter'] ) ? sanitize_key( wp_unslash( $_GET['replymind_filter'] ) ) : '';
        if ( 'drafts' === $filter_param ) {
            $clear_url = remove_query_arg( array( 'replymind_filter' ) );
            echo '<div class="notice notice-info"><p>';
            esc_html_e( 'Showing only comments with AI drafts ready for review.', 'replymind-ai-comment-responder' );
            echo ' <a href="' . esc_url( $clear_url ) . '">' . esc_html__( 'Show all comments', 'replymind-ai-comment-responder' ) . '</a>';
            echo '</p></div>';
        }

        // Missing API key warning (config-derived, no $_GET). Suppressed when
        // WordPress 7.0+ AI Client is available — core owns provider config
        // and no plugin-side key is needed.
        $settings = ReplyMind_Utils::get_settings();
        if ( '1' === $settings['enabled'] && empty( ReplyMind_Utils::get_api_key() ) && ! ReplyMind_Utils::ai_client_available() ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'ReplyMind is enabled but no API key is set. Add your key in Settings.', 'replymind-ai-comment-responder' ) . '</p></div>';
        }

        // Provider/model mismatch warning (config-derived, no $_GET).
        if ( '1' === $settings['enabled'] && ! empty( ReplyMind_Utils::get_api_key() ) ) {
            $provider = $settings['provider'];
            $model    = $settings['model'];

            // Match each model family by its identifier prefix. A mismatch is
            // when the model belongs to a family other than the selected provider.
            $model_family = '';
            if ( 0 === strpos( $model, 'gpt-' ) ) {
                $model_family = 'openai';
            } elseif ( 0 === strpos( $model, 'claude-' ) ) {
                $model_family = 'claude';
            } elseif ( 0 === strpos( $model, 'gemini-' ) ) {
                $model_family = 'gemini';
            }

            if ( $model_family && $model_family !== $provider ) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The selected AI provider and model do not match. Please choose a model that belongs to the selected provider.', 'replymind-ai-comment-responder' ) . '</p></div>';
            }
        }
    }

    // -------------------------------------------------------------------------
    // Comment list enhancements
    // -------------------------------------------------------------------------

    /**
     * Filters the admin comment query to show only comments with pending
     * AI drafts when ?replymind_filter=drafts is in the URL.
     */
    public function filter_pending_drafts( $query ) {
        if ( ! is_admin() ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter = isset( $_GET['replymind_filter'] ) ? sanitize_key( wp_unslash( $_GET['replymind_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ( 'drafts' === $filter ) {
            $query->query_vars['meta_key']     = '_replymind_pending_reply'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            $query->query_vars['meta_compare'] = '!=';
            $query->query_vars['meta_value']   = ''; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        } elseif ( 'flagged' === $filter ) {
            $query->query_vars['meta_key']   = '_replymind_flagged'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            $query->query_vars['meta_value'] = '1'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        }
    }

    public function add_comment_row_action( $actions, $comment ) {
        if ( get_comment_meta( $comment->comment_ID, '_replymind_reply_generated', true ) ) {
            return $actions;
        }

        if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
            return $actions;
        }

        if ( ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
            return $actions;
        }

        $pending_reply = get_comment_meta( $comment->comment_ID, '_replymind_pending_reply', true );
        $processed     = get_comment_meta( $comment->comment_ID, '_replymind_processed', true );
        $error         = get_comment_meta( $comment->comment_ID, '_replymind_error', true );
        $flagged       = get_comment_meta( $comment->comment_ID, '_replymind_flagged', true );

        if ( $flagged ) {
            $unflag_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=replymind_unflag_comment&comment_id=' . absint( $comment->comment_ID ) ),
                'replymind_unflag_comment_' . absint( $comment->comment_ID )
            );
            $actions['replymind_unflag'] = sprintf(
                '<a href="%s" class="replymind-action-link">%s</a>',
                esc_url( $unflag_url ),
                esc_html__( 'Unflag', 'replymind-ai-comment-responder' )
            );
        }

        if ( $pending_reply ) {
            $actions['replymind_edit_draft'] = sprintf(
                '<a href="#" class="replymind-edit-draft replymind-action-link" data-comment-id="%d">%s</a>',
                absint( $comment->comment_ID ),
                esc_html__( 'Edit & Publish', 'replymind-ai-comment-responder' )
            );
            $publish_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=replymind_publish_reply&comment_id=' . absint( $comment->comment_ID ) ),
                'replymind_publish_reply'
            );
            $actions['replymind_publish_reply'] = sprintf(
                '<a href="%s" class="replymind-action-link">%s</a>',
                esc_url( $publish_url ),
                esc_html__( 'Publish As-Is', 'replymind-ai-comment-responder' )
            );
        } elseif ( ! $processed || $error ) {
            $generate_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=replymind_generate_reply&comment_id=' . absint( $comment->comment_ID ) ),
                'replymind_generate_reply'
            );
            $actions['replymind_generate_reply'] = sprintf(
                '<a href="%s" class="replymind-action-link">%s</a>',
                esc_url( $generate_url ),
                esc_html__( 'Generate AI Reply', 'replymind-ai-comment-responder' )
            );
        }

        return $actions;
    }

    public function add_comment_columns( $columns ) {
        $columns['replymind_status'] = __( 'AI Reply', 'replymind-ai-comment-responder' );
        return $columns;
    }

    public function render_comment_column( $column, $comment_id ) {
        if ( 'replymind_status' !== $column ) {
            return;
        }

        $generated = get_comment_meta( $comment_id, '_replymind_reply_generated', true );
        $pending   = get_comment_meta( $comment_id, '_replymind_pending_reply', true );
        $error     = get_comment_meta( $comment_id, '_replymind_error', true );
        $flagged   = get_comment_meta( $comment_id, '_replymind_flagged', true );
        $sentiment = get_comment_meta( $comment_id, '_replymind_sentiment', true );

        if ( $generated ) {
            echo '<span class="replymind-status replymind-status-generated">' . esc_html__( 'Published', 'replymind-ai-comment-responder' ) . '</span>';
            $this->render_sentiment_badge( $sentiment );
            return;
        }

        if ( $pending ) {
            printf(
                '<span class="replymind-status replymind-status-draft">%s</span>' .
                '<span class="replymind-draft-data" data-replymind-draft="%s" style="display:none;"></span>' .
                '<p class="replymind-draft-preview">%s</p>',
                esc_html__( 'Draft Ready', 'replymind-ai-comment-responder' ),
                esc_attr( wp_strip_all_tags( $pending ) ),
                esc_html( wp_strip_all_tags( $pending ) )
            );
            $this->render_sentiment_badge( $sentiment );
            return;
        }

        if ( $flagged ) {
            echo '<span class="replymind-status replymind-status-flagged">' . esc_html__( 'Flagged', 'replymind-ai-comment-responder' ) . '</span>';
            $this->render_sentiment_badge( $sentiment );
            return;
        }

        if ( $error ) {
            $short = wp_trim_words( wp_strip_all_tags( $error ), 10, '...' );
            printf(
                '<span class="replymind-status replymind-status-error" title="%s">%s</span>',
                esc_attr( $error ),
                esc_html( $short )
            );
            return;
        }

        if ( $sentiment ) {
            $this->render_sentiment_badge( $sentiment );
            return;
        }

        echo '<span class="replymind-status replymind-status-none">' . esc_html__( '—', 'replymind-ai-comment-responder' ) . '</span>';
    }

    private function render_sentiment_badge( $sentiment ) {
        if ( empty( $sentiment ) || ! class_exists( 'ReplyMind_Sentiment' ) ) {
            return;
        }
        $badge = ReplyMind_Sentiment::get_badge( $sentiment );
        if ( empty( $badge['label'] ) ) {
            return;
        }
        echo '<br /><span class="replymind-sentiment ' . esc_attr( $badge['class'] ) . '">' . esc_html( $badge['label'] ) . '</span>';
    }

    // -------------------------------------------------------------------------
    // Individual reply handlers
    // -------------------------------------------------------------------------

    public function handle_generate_reply() {
        // Verify the nonce BEFORE reading any other request data. The action
        // name is static so the verification doesn't depend on $_GET; the
        // per-comment authorisation is enforced by current_user_can() below.
        check_admin_referer( 'replymind_generate_reply' );

        $comment_id = isset( $_GET['comment_id'] ) ? absint( wp_unslash( $_GET['comment_id'] ) ) : 0;

        if ( ! $comment_id || ! current_user_can( 'edit_comment', $comment_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        $redirect_url = admin_url( 'edit-comments.php' );

        $comment = get_comment( $comment_id );

        if ( ! $comment || 'comment' !== $comment->comment_type ) {
            self::set_admin_notice( 'error', __( 'Failed to generate AI reply.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
            self::set_admin_notice( 'warning', __( 'AI reply skipped: comment is spam, trashed, or unapproved.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( get_comment_meta( $comment_id, '_replymind_reply_generated', true ) ) {
            self::set_admin_notice( 'info', __( 'This comment has already been processed.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $pending_reply = get_comment_meta( $comment_id, '_replymind_pending_reply', true );
        $error         = get_comment_meta( $comment_id, '_replymind_error', true );
        $processed     = get_comment_meta( $comment_id, '_replymind_processed', true );

        if ( $processed && ! $pending_reply && ! $error ) {
            self::set_admin_notice( 'info', __( 'This comment has already been processed.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( ! ReplyMind_Utils::is_enabled() ) {
            self::set_admin_notice( 'error', __( 'ReplyMind is not enabled. Enable it in Settings.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( ! ReplyMind_Utils::allow_send_data( $comment ) ) {
            self::set_admin_notice( 'warning', __( 'AI reply skipped: comment is spam, trashed, or unapproved.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $api_key  = ReplyMind_Utils::get_api_key();
        $settings = ReplyMind_Utils::get_settings();

        if ( empty( $api_key ) && ! ReplyMind_Utils::ai_client_available() ) {
            self::set_admin_notice( 'error', __( 'API key is not configured. Add your key in Settings.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( $error ) {
            delete_comment_meta( $comment_id, '_replymind_error' );
            delete_comment_meta( $comment_id, '_replymind_processed' );
        }

        // Advanced pipeline: per-post overrides → category-provider →
        // sentiment gate → reply rules → generation. Every step is a no-op
        // when the corresponding feature is disabled.
        $pro_settings = ReplyMind_Utils::get_pro_settings();
        $settings     = ReplyMind_PerPostSettings::apply( $settings, (int) $comment->comment_post_ID );
        $settings     = ReplyMind_Utils::apply_category_provider( $settings, (int) $comment->comment_post_ID, $pro_settings );

        if ( ! empty( $pro_settings['sentiment_enabled'] ) ) {
            $sentiment_result = ReplyMind_Sentiment::evaluate( $comment, $settings, $pro_settings );
            $settings         = $sentiment_result['settings'];
            if ( 'skip' === $sentiment_result['action'] ) {
                update_comment_meta( $comment_id, '_replymind_processed', '1' );
                self::set_admin_notice( 'info', __( 'AI reply skipped: sentiment analysis matched the "Skip" action.', 'replymind-ai-comment-responder' ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }
            if ( 'flag' === $sentiment_result['action'] ) {
                update_comment_meta( $comment_id, '_replymind_flagged', '1' );
            }
        }

        $rule_result = ReplyMind_Reply_Rules::evaluate( $comment, $settings );
        if ( 'skip' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
            self::set_admin_notice( 'info', __( 'AI reply skipped: a Reply Rule matched and set the action to "Skip".', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        if ( 'flag' === $rule_result['action'] ) {
            update_comment_meta( $comment_id, '_replymind_flagged', '1' );
        }
        $settings = $rule_result['settings'];

        $reply_text = ReplyMind_Utils::generate_reply_text( $comment, $settings, $api_key );

        if ( is_wp_error( $reply_text ) ) {
            update_comment_meta( $comment_id, '_replymind_error', $reply_text->get_error_message() );
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
            self::set_admin_notice( 'error', __( 'Failed to generate AI reply. Check the Logs tab for details.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( 'auto' === $settings['mode'] ) {
            $result = ReplyMind_Utils::post_reply( $comment, $reply_text );
            if ( is_wp_error( $result ) ) {
                update_comment_meta( $comment_id, '_replymind_error', $result->get_error_message() );
                self::set_admin_notice( 'error', __( 'AI reply generated but could not be posted automatically.', 'replymind-ai-comment-responder' ) );
                wp_safe_redirect( $redirect_url );
                exit;
            }
        } else {
            update_comment_meta( $comment_id, '_replymind_pending_reply', wp_kses_post( $reply_text ) );

            // Fire the email-approval workflow if enabled — sends a tokenised
            // approve/reject email to the post author (or fallback recipient).
            if ( ! empty( $pro_settings['email_approval_enabled'] ) ) {
                $post      = get_post( (int) $comment->comment_post_ID );
                $author_id = $post ? (int) $post->post_author : 0;
                ReplyMind_EmailApproval::send_approval_email( $comment, $reply_text, $author_id );
            }
        }

        update_comment_meta( $comment_id, '_replymind_processed', '1' );

        if ( 'suggestion' === $settings['mode'] ) {
            self::set_admin_notice(
                'success',
                __( 'AI draft ready — the reply box has been pre-filled. Review and click Submit.', 'replymind-ai-comment-responder' )
            );
            wp_safe_redirect( add_query_arg(
                array(
                    'replymind_show_draft' => '1',
                    'comment_id'           => absint( $comment_id ),
                ),
                $redirect_url
            ) );
        } else {
            self::set_admin_notice( 'success', __( 'AI reply published automatically.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
        }

        exit;
    }

    /**
     * Removes the "flagged" mark from a comment. Nonce-verified per-comment.
     */
    public function handle_unflag_comment() {
        $comment_id = isset( $_GET['comment_id'] ) ? absint( wp_unslash( $_GET['comment_id'] ) ) : 0;
        check_admin_referer( 'replymind_unflag_comment_' . $comment_id );

        if ( ! $comment_id || ! current_user_can( 'edit_comment', $comment_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }
        delete_comment_meta( $comment_id, '_replymind_flagged' );
        self::set_admin_notice( 'info', __( 'Comment flag removed.', 'replymind-ai-comment-responder' ) );
        wp_safe_redirect( admin_url( 'edit-comments.php' ) );
        exit;
    }

    public function handle_publish_reply() {
        // Verify the nonce BEFORE reading any other request data.
        check_admin_referer( 'replymind_publish_reply' );

        $comment_id = isset( $_GET['comment_id'] ) ? absint( wp_unslash( $_GET['comment_id'] ) ) : 0;

        if ( ! $comment_id || ! current_user_can( 'edit_comment', $comment_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        $redirect_url = admin_url( 'edit-comments.php' );
        $comment      = get_comment( $comment_id );

        if ( ! $comment || 'comment' !== $comment->comment_type ) {
            self::set_admin_notice( 'error', __( 'Unable to publish the AI reply.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
            self::set_admin_notice( 'warning', __( 'Cannot publish a reply to a spam, trashed, or unapproved comment.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $pending_reply = get_comment_meta( $comment_id, '_replymind_pending_reply', true );

        if ( empty( $pending_reply ) ) {
            self::set_admin_notice( 'error', __( 'Unable to publish the AI reply.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        $result = ReplyMind_Utils::post_reply( $comment, $pending_reply );

        if ( is_wp_error( $result ) ) {
            update_comment_meta( $comment_id, '_replymind_error', $result->get_error_message() );
            self::set_admin_notice( 'error', __( 'Unable to publish the AI reply.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        delete_comment_meta( $comment_id, '_replymind_pending_reply' );
        self::set_admin_notice( 'success', __( 'AI reply published successfully.', 'replymind-ai-comment-responder' ) );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    // -------------------------------------------------------------------------
    // Log management
    // -------------------------------------------------------------------------

    public function handle_clear_logs() {
        // Verify nonce first (POST). check_admin_referer handles the wp_die.
        check_admin_referer( 'replymind_clear_logs' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        delete_option( 'replymind_logs' );
        self::set_admin_notice( 'success', __( 'Logs cleared.', 'replymind-ai-comment-responder' ) );
        wp_safe_redirect( admin_url( 'admin.php?page=replymind-responder&tab=logs' ) );
        exit;
    }

    // -------------------------------------------------------------------------
    // Inline draft editor — AJAX submit
    // -------------------------------------------------------------------------

    public function handle_submit_reply() {
        check_ajax_referer( 'replymind_submit_reply', 'nonce' );

        $comment_id = absint( $_POST['comment_id'] ?? 0 );

        if ( ! $comment_id || ! current_user_can( 'edit_comment', $comment_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        $reply_text = isset( $_POST['reply_text'] )
            ? sanitize_textarea_field( wp_unslash( $_POST['reply_text'] ) )
            : '';

        if ( '' === $reply_text ) {
            wp_send_json_error( array( 'message' => __( 'Missing required data.', 'replymind-ai-comment-responder' ) ) );
        }

        $comment = get_comment( $comment_id );
        if ( ! $comment ) {
            wp_send_json_error( array( 'message' => __( 'Comment not found.', 'replymind-ai-comment-responder' ) ) );
        }

        if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Cannot reply to a spam, trashed, or unapproved comment.', 'replymind-ai-comment-responder' ) ) );
        }

        $result = ReplyMind_Utils::post_reply( $comment, $reply_text );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        delete_comment_meta( $comment_id, '_replymind_pending_reply' );

        wp_send_json_success( array( 'message' => __( 'Reply published.', 'replymind-ai-comment-responder' ) ) );
    }

    // -------------------------------------------------------------------------
    // Batch processing tab
    // -------------------------------------------------------------------------

    /**
     * Renders the Batch Process tab content with AJAX-powered progress UIs
     * for both generating drafts and bulk-publishing pending drafts.
     */
    private function render_batch_tab() {
        $settings      = ReplyMind_Utils::get_settings();
        $api_key       = ReplyMind_Utils::get_api_key();
        $mode_label    = 'auto' === $settings['mode']
            ? __( 'Auto Reply (published immediately)', 'replymind-ai-comment-responder' )
            : __( 'Suggestion (saved as draft for review)', 'replymind-ai-comment-responder' );
        $is_suggestion = ( 'suggestion' === $settings['mode'] );
        ?>

        <?php /* ── Section 1: Generate AI Replies ── */ ?>
        <h2 style="margin-top:0;"><?php esc_html_e( 'Batch Generate AI Replies', 'replymind-ai-comment-responder' ); ?></h2>
        <p><?php esc_html_e( 'Generate AI replies for all existing comments that have never been processed. Useful when you install the plugin on a blog that already has hundreds or thousands of comments.', 'replymind-ai-comment-responder' ); ?></p>

        <?php if ( ! ReplyMind_Utils::is_enabled() || ( empty( $api_key ) && ! ReplyMind_Utils::ai_client_available() ) ) : ?>
            <div class="notice notice-error inline"><p>
                <?php esc_html_e( 'The plugin must be enabled and an API key must be configured before running batch processing.', 'replymind-ai-comment-responder' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=replymind-responder&tab=settings' ) ); ?>">
                    <?php esc_html_e( 'Go to Settings', 'replymind-ai-comment-responder' ); ?>
                </a>
            </p></div>
        <?php else : ?>

        <table class="form-table" style="width:auto;margin-bottom:20px;">
            <tr>
                <th style="padding:6px 16px 6px 0;font-weight:600;"><?php esc_html_e( 'Reply mode', 'replymind-ai-comment-responder' ); ?></th>
                <td><?php echo esc_html( $mode_label ); ?></td>
            </tr>
            <tr>
                <th style="padding:6px 16px 6px 0;font-weight:600;"><?php esc_html_e( 'Unprocessed comments', 'replymind-ai-comment-responder' ); ?></th>
                <td><span id="replymind-total-count"><?php esc_html_e( 'Loading…', 'replymind-ai-comment-responder' ); ?></span></td>
            </tr>
        </table>

        <p>
            <button id="replymind-start-batch" class="button button-primary" disabled>
                <?php esc_html_e( 'Generate AI Replies for All', 'replymind-ai-comment-responder' ); ?>
            </button>
            <button id="replymind-stop-batch" class="button" style="display:none;margin-left:8px;">
                <?php esc_html_e( 'Stop', 'replymind-ai-comment-responder' ); ?>
            </button>
        </p>

        <div id="replymind-batch-progress" style="display:none;margin-top:16px;">
            <div style="background:#f0f0f1;border-radius:3px;height:22px;width:420px;max-width:100%;overflow:hidden;">
                <div id="replymind-progress-fill" style="background:#2271b1;height:100%;width:0;transition:width .3s ease;"></div>
            </div>
            <p id="replymind-progress-text" style="margin:6px 0 0;color:#3c434a;"></p>
        </div>

        <div id="replymind-batch-done" style="display:none;margin-top:16px;"></div>

        <?php /* ── Section 2: Publish All Pending Drafts (suggestion mode only) ── */ ?>
        <?php if ( $is_suggestion ) : ?>
        <hr style="margin:32px 0;" />

        <h2><?php esc_html_e( 'Bulk Publish Pending Drafts', 'replymind-ai-comment-responder' ); ?></h2>
        <p><?php esc_html_e( 'Publish all AI-generated draft replies in one click — no need to open each comment individually. All pending drafts will be posted as-is. You can review individual replies first on the Comments screen.', 'replymind-ai-comment-responder' ); ?></p>

        <table class="form-table" style="width:auto;margin-bottom:20px;">
            <tr>
                <th style="padding:6px 16px 6px 0;font-weight:600;"><?php esc_html_e( 'Pending drafts', 'replymind-ai-comment-responder' ); ?></th>
                <td><span id="replymind-drafts-count"><?php esc_html_e( 'Loading…', 'replymind-ai-comment-responder' ); ?></span></td>
            </tr>
        </table>

        <p>
            <button id="replymind-start-publish" class="button button-primary" disabled>
                <?php esc_html_e( 'Publish All Drafts', 'replymind-ai-comment-responder' ); ?>
            </button>
            <button id="replymind-stop-publish" class="button" style="display:none;margin-left:8px;">
                <?php esc_html_e( 'Stop', 'replymind-ai-comment-responder' ); ?>
            </button>
        </p>

        <div id="replymind-publish-progress" style="display:none;margin-top:16px;">
            <div style="background:#f0f0f1;border-radius:3px;height:22px;width:420px;max-width:100%;overflow:hidden;">
                <div id="replymind-publish-fill" style="background:#00a32a;height:100%;width:0;transition:width .3s ease;"></div>
            </div>
            <p id="replymind-publish-text" style="margin:6px 0 0;color:#3c434a;"></p>
        </div>

        <div id="replymind-publish-done" style="display:none;margin-top:16px;"></div>
        <?php endif; ?>

        <?php /* JS lives in admin/js/replymind-batch.js, enqueued in enqueue_admin_assets(). */ ?>

        <?php endif; ?>
        <?php
    }

    /**
     * AJAX handler: returns the count of unprocessed comments and pending drafts.
     */
    public function handle_batch_count() {
        check_ajax_referer( 'replymind_batch_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        $total = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'count'      => true,
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'relation' => 'AND',
                array( 'key' => '_replymind_processed',       'compare' => 'NOT EXISTS' ),
                array( 'key' => '_replymind_reply_generated', 'compare' => 'NOT EXISTS' ),
            ),
        ) );

        $drafts = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'count'      => true,
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                array( 'key' => '_replymind_pending_reply', 'compare' => 'EXISTS' ),
                array( 'key' => '_replymind_pending_reply', 'value'   => '', 'compare' => '!=' ),
            ),
        ) );

        wp_send_json_success( array(
            'total'  => (int) $total,
            'drafts' => (int) $drafts,
        ) );
    }

    /**
     * AJAX handler: processes one batch of unprocessed comments.
     */
    public function handle_batch_process() {
        check_ajax_referer( 'replymind_batch_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        if ( ! ReplyMind_Utils::is_enabled() ) {
            wp_send_json_error( array( 'message' => __( 'Plugin is not enabled.', 'replymind-ai-comment-responder' ) ) );
        }

        $api_key = ReplyMind_Utils::get_api_key();
        if ( empty( $api_key ) && ! ReplyMind_Utils::ai_client_available() ) {
            wp_send_json_error( array( 'message' => __( 'API key is not configured.', 'replymind-ai-comment-responder' ) ) );
        }

        $settings   = ReplyMind_Utils::get_settings();
        $batch_size = 2;

        $meta_query = array(
            'relation' => 'AND',
            array( 'key' => '_replymind_processed',       'compare' => 'NOT EXISTS' ),
            array( 'key' => '_replymind_reply_generated', 'compare' => 'NOT EXISTS' ),
        );

        $comments = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'number'     => $batch_size,
            'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ) );

        $processed       = 0;
        $errors          = 0;
        $rate_limit_hit  = false;
        $rate_limit_msg  = '';

        $pro_settings = ReplyMind_Utils::get_pro_settings();

        foreach ( $comments as $comment ) {
            // If the daily cap is exhausted, stop the batch immediately and
            // leave the remaining comments unmarked so a future run can pick
            // them up.
            $rate_check = ReplyMind_Utils::check_rate_limit();
            if ( is_wp_error( $rate_check ) ) {
                $rate_limit_hit = true;
                $rate_limit_msg = $rate_check->get_error_message();
                break;
            }

            update_comment_meta( $comment->comment_ID, '_replymind_processed', '1' );

            if ( ! ReplyMind_Utils::allow_send_data( $comment ) ) {
                continue;
            }

            // Advanced pipeline per comment (mirrors handle_generate_reply).
            $comment_settings = ReplyMind_PerPostSettings::apply( $settings, (int) $comment->comment_post_ID );
            $comment_settings = ReplyMind_Utils::apply_category_provider( $comment_settings, (int) $comment->comment_post_ID, $pro_settings );

            if ( ! empty( $pro_settings['sentiment_enabled'] ) ) {
                $sentiment_result = ReplyMind_Sentiment::evaluate( $comment, $comment_settings, $pro_settings );
                $comment_settings = $sentiment_result['settings'];
                if ( 'skip' === $sentiment_result['action'] ) {
                    continue;
                }
                if ( 'flag' === $sentiment_result['action'] ) {
                    update_comment_meta( $comment->comment_ID, '_replymind_flagged', '1' );
                }
            }

            $rule_result = ReplyMind_Reply_Rules::evaluate( $comment, $comment_settings );
            if ( 'skip' === $rule_result['action'] ) {
                continue;
            }
            if ( 'flag' === $rule_result['action'] ) {
                update_comment_meta( $comment->comment_ID, '_replymind_flagged', '1' );
            }
            $comment_settings = $rule_result['settings'];

            $reply_text = ReplyMind_Utils::generate_reply_text( $comment, $comment_settings, $api_key );

            if ( is_wp_error( $reply_text ) ) {
                update_comment_meta( $comment->comment_ID, '_replymind_error', $reply_text->get_error_message() );
                $errors++;
                if ( 'rate_limit' === $reply_text->get_error_code() ) {
                    $rate_limit_hit = true;
                    $rate_limit_msg = $reply_text->get_error_message();
                    break;
                }
                continue;
            }

            if ( 'auto' === $comment_settings['mode'] ) {
                $result = ReplyMind_Utils::post_reply( $comment, $reply_text );
                if ( is_wp_error( $result ) ) {
                    update_comment_meta( $comment->comment_ID, '_replymind_error', $result->get_error_message() );
                    $errors++;
                    continue;
                }
            } else {
                update_comment_meta( $comment->comment_ID, '_replymind_pending_reply', wp_kses_post( $reply_text ) );

                if ( ! empty( $pro_settings['email_approval_enabled'] ) ) {
                    $post      = get_post( (int) $comment->comment_post_ID );
                    $author_id = $post ? (int) $post->post_author : 0;
                    ReplyMind_EmailApproval::send_approval_email( $comment, $reply_text, $author_id );
                }
            }

            $processed++;
        }

        $remaining = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'count'      => true,
            'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ) );

        // If we stopped because the daily cap was hit, surface a friendly
        // error so the JS loop ends — and tell the UI nothing remains for
        // today even if there are still unprocessed comments.
        if ( $rate_limit_hit ) {
            wp_send_json_error( array( 'message' => $rate_limit_msg ) );
        }

        wp_send_json_success( array(
            'processed' => $processed,
            'errors'    => $errors,
            'remaining' => (int) $remaining,
        ) );
    }

    /**
     * AJAX handler: publishes one batch of pending AI draft replies.
     */
    public function handle_batch_publish() {
        check_ajax_referer( 'replymind_batch_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'replymind-ai-comment-responder' ) ) );
        }

        $batch_size = 5;

        $draft_meta_query = array(
            array( 'key' => '_replymind_pending_reply', 'compare' => 'EXISTS' ),
            array( 'key' => '_replymind_pending_reply', 'value'   => '', 'compare' => '!=' ),
        );

        $comments  = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'number'     => $batch_size,
            'meta_query' => $draft_meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ) );

        $published = 0;
        $errors    = 0;

        foreach ( $comments as $comment ) {
            if ( in_array( $comment->comment_approved, array( 'spam', 'trash', '0' ), true ) ) {
                delete_comment_meta( $comment->comment_ID, '_replymind_pending_reply' );
                continue;
            }

            $pending_reply = get_comment_meta( $comment->comment_ID, '_replymind_pending_reply', true );
            if ( empty( $pending_reply ) ) {
                continue;
            }

            $result = ReplyMind_Utils::post_reply( $comment, $pending_reply );

            if ( is_wp_error( $result ) ) {
                update_comment_meta( $comment->comment_ID, '_replymind_error', $result->get_error_message() );
                $errors++;
                continue;
            }

            delete_comment_meta( $comment->comment_ID, '_replymind_pending_reply' );
            $published++;
        }

        $remaining = get_comments( array(
            'status'     => 'approve',
            'type'       => 'comment',
            'count'      => true,
            'meta_query' => $draft_meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ) );

        wp_send_json_success( array(
            'published' => $published,
            'errors'    => $errors,
            'remaining' => (int) $remaining,
        ) );
    }
}
