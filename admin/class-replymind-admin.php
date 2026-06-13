<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReplyMind_Admin {
    public function run() {
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( REPLYMIND_PLUGIN_DIR . 'replymind-ai-comment-responder.php' ), array( $this, 'add_plugin_action_links' ) );
        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
        add_filter( 'comment_row_actions', array( $this, 'add_comment_row_action' ), 10, 2 );
        add_filter( 'manage_edit-comments_columns', array( $this, 'add_comment_columns' ) );
        add_action( 'manage_comments_custom_column', array( $this, 'render_comment_column' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'admin_post_replymind_publish_reply', array( $this, 'handle_publish_reply' ) );
        add_action( 'admin_post_replymind_generate_reply', array( $this, 'handle_generate_reply' ) );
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
        add_options_page(
            __( 'ReplyMind', 'replymind-ai-comment-responder' ),
            __( 'ReplyMind', 'replymind-ai-comment-responder' ),
            'manage_options',
            'replymind-responder',
            array( $this, 'settings_page' )
        );
    }

    public function add_plugin_action_links( $links ) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'options-general.php?page=replymind-responder' ) ),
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
        register_setting( 'replymind_settings_group', 'replymind_settings', array( 'ReplyMind_Utils', 'sanitize_settings' ) );

        add_settings_section(
            'replymind_main_section',
            __( 'ReplyMind Settings', 'replymind-ai-comment-responder' ),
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
    }

    public function section_description() {
        echo '<p>' . esc_html__( 'Configure AI reply generation options and the review workflow for comment replies.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_api_key() {
        $has_key     = '' !== ReplyMind_Utils::get_api_key();
        $placeholder = $has_key
            ? __( 'Saved — leave blank to keep the current key', 'replymind-ai-comment-responder' )
            : __( 'Paste your API key', 'replymind-ai-comment-responder' );

        // The live key is never rendered into the DOM. The Settings API
        // sanitizer keeps the existing value when this field is empty, so a
        // normal Save Changes won't wipe the key.
        printf(
            '<input type="password" id="replymind_api_key" name="replymind_api_key" value="" class="regular-text" autocomplete="off" placeholder="%s" />',
            esc_attr( $placeholder )
        );

        if ( $has_key ) {
            $remove_url = wp_nonce_url(
                admin_url( 'admin-post.php?action=replymind_remove_api_key' ),
                'replymind_remove_api_key'
            );
            printf(
                ' <a href="%s" class="button button-secondary" onclick="return confirm(%s);" style="margin-left:6px;">%s</a>',
                esc_url( $remove_url ),
                "'" . esc_js( __( 'Remove the saved API key? You will need to paste a new one to continue using ReplyMind.', 'replymind-ai-comment-responder' ) ) . "'",
                esc_html__( 'Remove key', 'replymind-ai-comment-responder' )
            );
            echo ' <span style="color:#1f7a1f;font-weight:600;margin-left:6px;">' . esc_html__( '(key on file)', 'replymind-ai-comment-responder' ) . '</span>';
        }

        echo '<p class="description">' . esc_html__( 'Enter your AI service API key. The key is stored as a WordPress option in the database and is readable by site administrators.', 'replymind-ai-comment-responder' ) . '</p>';
        echo '<p class="description">';
        printf(
            /* translators: 1: opening anchor for OpenAI 2: closing anchor 3: opening anchor for Anthropic 4: closing anchor */
            esc_html__( 'Get an OpenAI key from %1$sOpenAI Platform%2$s or an Anthropic key from %3$sAnthropic Console%4$s.', 'replymind-ai-comment-responder' ),
            '<a href="https://platform.openai.com/account/api-keys" target="_blank" rel="noopener noreferrer">',
            '</a>',
            '<a href="https://console.anthropic.com/account/api-keys" target="_blank" rel="noopener noreferrer">',
            '</a>'
        );
        echo '</p>';
    }

    public function handle_remove_api_key() {
        // Verify nonce first.
        check_admin_referer( 'replymind_remove_api_key' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        delete_option( 'replymind_api_key' );
        self::set_admin_notice( 'success', __( 'API key removed.', 'replymind-ai-comment-responder' ) );

        wp_safe_redirect( admin_url( 'options-general.php?page=replymind-responder' ) );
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
            '</select>',
            selected( 'openai', $settings['provider'], false ),
            esc_html__( 'OpenAI', 'replymind-ai-comment-responder' ),
            selected( 'claude', $settings['provider'], false ),
            esc_html__( 'Anthropic Claude', 'replymind-ai-comment-responder' )
        );
        echo '<p class="description">' . esc_html__( 'Choose the AI provider used to generate comment replies.', 'replymind-ai-comment-responder' ) . '</p>';
    }

    public function field_model() {
        $settings = ReplyMind_Utils::get_settings();
        $current  = $settings['model'];

        $openai_models = array(
            'gpt-4o-mini'   => __( 'GPT-4o Mini — Best value (recommended)', 'replymind-ai-comment-responder' ),
            'gpt-3.5-turbo' => __( 'GPT-3.5 Turbo', 'replymind-ai-comment-responder' ),
            'gpt-4o'        => __( 'GPT-4o', 'replymind-ai-comment-responder' ),
            'gpt-4-turbo'   => __( 'GPT-4 Turbo', 'replymind-ai-comment-responder' ),
            'gpt-4'         => __( 'GPT-4 — Most powerful', 'replymind-ai-comment-responder' ),
        );

        $claude_models = array(
            'claude-haiku-4-5-20251001' => __( 'Claude Haiku 4.5 — Fastest & cheapest', 'replymind-ai-comment-responder' ),
            'claude-sonnet-4-6'         => __( 'Claude Sonnet 4.6 — Best value (recommended)', 'replymind-ai-comment-responder' ),
            'claude-opus-4-6'           => __( 'Claude Opus 4.6 — Most powerful', 'replymind-ai-comment-responder' ),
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

    public function settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $valid_tabs = array( 'settings', 'logs', 'batch' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $active_tab = ( isset( $_GET['tab'] ) && in_array( sanitize_key( wp_unslash( $_GET['tab'] ) ), $valid_tabs, true ) ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'ReplyMind - AI Comment Responder', 'replymind-ai-comment-responder' ); ?></h1>

            <nav class="nav-tab-wrapper" style="margin-bottom:0;">
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=replymind-responder&tab=settings' ) ); ?>"
                   class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Settings', 'replymind-ai-comment-responder' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=replymind-responder&tab=logs' ) ); ?>"
                   class="nav-tab <?php echo 'logs' === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Logs', 'replymind-ai-comment-responder' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=replymind-responder&tab=batch' ) ); ?>"
                   class="nav-tab <?php echo 'batch' === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Batch Process', 'replymind-ai-comment-responder' ); ?>
                </a>
            </nav>

            <div style="background:#fff;border:1px solid #c3c4c7;border-top:none;padding:20px 24px;">
                <?php if ( 'logs' === $active_tab ) : ?>
                    <?php $this->render_logs_tab(); ?>
                <?php elseif ( 'batch' === $active_tab ) : ?>
                    <?php $this->render_batch_tab(); ?>
                <?php else : ?>
                    <form method="post" action="options.php">
                        <?php
                        settings_fields( 'replymind_settings_group' );
                        do_settings_sections( 'replymind_settings' );
                        submit_button();
                        ?>
                    </form>
                <?php endif; ?>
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
     * Enqueues the plugin's admin CSS and JS on the pages that need them.
     *
     * Called on the admin_enqueue_scripts hook so all assets are properly
     * registered with WordPress instead of printed inline.
     *
     * @param string $hook Current admin page hook suffix.
     */
    public function enqueue_admin_assets( $hook ) {
        $settings_hook = 'settings_page_replymind-responder';

        // Settings + Batch tabs (both live on our settings page).
        if ( $hook === $settings_hook ) {
            // Navigation-only read: which tab is the user viewing? No state
            // change, so no nonce is required.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';

            if ( 'batch' === $tab ) {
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
            } elseif ( 'logs' !== $tab ) {
                // Settings tab (default).
                wp_enqueue_script(
                    'replymind-settings',
                    REPLYMIND_PLUGIN_URL . 'admin/js/replymind-settings.js',
                    array( 'jquery' ),
                    REPLYMIND_VERSION,
                    true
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

        // Missing API key warning (config-derived, no $_GET).
        $settings = ReplyMind_Utils::get_settings();
        if ( '1' === $settings['enabled'] && empty( ReplyMind_Utils::get_api_key() ) ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'ReplyMind is enabled but no API key is set. Add your key in Settings.', 'replymind-ai-comment-responder' ) . '</p></div>';
        }

        // Provider/model mismatch warning (config-derived, no $_GET).
        if ( '1' === $settings['enabled'] && ! empty( ReplyMind_Utils::get_api_key() ) ) {
            $provider = $settings['provider'];
            $model    = $settings['model'];

            if ( 'openai' === $provider && 0 === strpos( $model, 'claude-' ) ) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Provider is set to OpenAI but a Claude model is selected. Please choose an OpenAI model.', 'replymind-ai-comment-responder' ) . '</p></div>';
            }

            if ( 'claude' === $provider && 0 === strpos( $model, 'gpt-' ) ) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Provider is set to Anthropic Claude but an OpenAI model is selected. Please choose a Claude model.', 'replymind-ai-comment-responder' ) . '</p></div>';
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
        if ( ! isset( $_GET['replymind_filter'] ) || 'drafts' !== sanitize_key( wp_unslash( $_GET['replymind_filter'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $query->query_vars['meta_key']     = '_replymind_pending_reply'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $query->query_vars['meta_compare'] = '!=';
        $query->query_vars['meta_value']   = ''; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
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

        if ( $generated ) {
            echo '<span class="replymind-status replymind-status-generated">' . esc_html__( 'Published', 'replymind-ai-comment-responder' ) . '</span>';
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

        echo '<span class="replymind-status replymind-status-none">' . esc_html__( '—', 'replymind-ai-comment-responder' ) . '</span>';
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

        if ( empty( $api_key ) ) {
            self::set_admin_notice( 'error', __( 'API key is not configured. Add your key in Settings.', 'replymind-ai-comment-responder' ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }

        if ( $error ) {
            delete_comment_meta( $comment_id, '_replymind_error' );
            delete_comment_meta( $comment_id, '_replymind_processed' );
        }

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
        }

        update_comment_meta( $comment_id, '_replymind_processed', '1' );

        if ( 'suggestion' === $settings['mode'] ) {
            self::set_admin_notice(
                'success',
                __( 'AI draft ready — the reply box has been pre-filled. Review and click Submit.', 'replymind-ai-comment-responder' )
            );
            // The replymind_show_draft + comment_id query args are read by
            // replymind-comments.js (client-side only) to auto-open the modal.
            // PHP never reads them, so no nonce is needed here.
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
        wp_safe_redirect( admin_url( 'options-general.php?page=replymind-responder&tab=logs' ) );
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

        <?php if ( ! ReplyMind_Utils::is_enabled() || empty( $api_key ) ) : ?>
            <div class="notice notice-error inline"><p>
                <?php esc_html_e( 'The plugin must be enabled and an API key must be configured before running batch processing.', 'replymind-ai-comment-responder' ); ?>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=replymind-responder&tab=settings' ) ); ?>">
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
        if ( empty( $api_key ) ) {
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

            $reply_text = ReplyMind_Utils::generate_reply_text( $comment, $settings, $api_key );

            if ( is_wp_error( $reply_text ) ) {
                update_comment_meta( $comment->comment_ID, '_replymind_error', $reply_text->get_error_message() );
                $errors++;
                // Hitting the cap during the call (rare race) — stop.
                if ( 'rate_limit' === $reply_text->get_error_code() ) {
                    $rate_limit_hit = true;
                    $rate_limit_msg = $reply_text->get_error_message();
                    break;
                }
                continue;
            }

            if ( 'auto' === $settings['mode'] ) {
                $result = ReplyMind_Utils::post_reply( $comment, $reply_text );
                if ( is_wp_error( $result ) ) {
                    update_comment_meta( $comment->comment_ID, '_replymind_error', $result->get_error_message() );
                    $errors++;
                    continue;
                }
            } else {
                update_comment_meta( $comment->comment_ID, '_replymind_pending_reply', wp_kses_post( $reply_text ) );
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
