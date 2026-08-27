<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Reply Rules admin tab
 *
 * Renders a sortable rules table plus a modal form for creating/editing rules.
 */
class ReplyMind_Tab_Rules {

    public function render() {
        $rules = ReplyMind_Reply_Rules::get_rules();
        $nonce = wp_create_nonce( 'replymind_pro_rules_nonce' );

        $condition_labels = array(
            'always'         => __( 'Always (all comments)', 'replymind-ai-comment-responder' ),
            'keyword'        => __( 'Comment contains keyword(s)', 'replymind-ai-comment-responder' ),
            'category'       => __( 'Post belongs to category ID(s)', 'replymind-ai-comment-responder' ),
            'word_count_min' => __( 'Comment word count ≥', 'replymind-ai-comment-responder' ),
            'word_count_max' => __( 'Comment word count ≤', 'replymind-ai-comment-responder' ),
            'author_email'   => __( 'Commenter email matches', 'replymind-ai-comment-responder' ),
            'post_type'      => __( 'Post type is', 'replymind-ai-comment-responder' ),
        );

        $action_labels = array(
            'skip'   => __( 'Skip — do not generate a reply', 'replymind-ai-comment-responder' ),
            'flag'   => __( 'Flag for manual review', 'replymind-ai-comment-responder' ),
            'tone'   => __( 'Override tone to…', 'replymind-ai-comment-responder' ),
            'prompt' => __( 'Append prompt instructions…', 'replymind-ai-comment-responder' ),
        );

        $tone_options = array(
            'professional' => __( 'Professional', 'replymind-ai-comment-responder' ),
            'friendly'     => __( 'Friendly', 'replymind-ai-comment-responder' ),
            'empathetic'   => __( 'Empathetic', 'replymind-ai-comment-responder' ),
            'concise'      => __( 'Concise', 'replymind-ai-comment-responder' ),
            'formal'       => __( 'Formal', 'replymind-ai-comment-responder' ),
            'casual'       => __( 'Casual', 'replymind-ai-comment-responder' ),
        );

        // Localise labels and nonce for the extracted JS at
        // admin/js/replymind-rules.js. The script and its CSS are enqueued by
        // ReplyMind_Admin::enqueue_admin_assets() when the Rules tab loads.
        $rules_config = array(
            'nonce'        => wp_create_nonce( 'replymind_pro_rules_nonce' ),
            'condHints'    => array(
                'keyword'        => __( 'Comma-separated keywords, e.g. refund, cancel, problem', 'replymind-ai-comment-responder' ),
                'category'       => __( 'Comma-separated category IDs, e.g. 5, 12', 'replymind-ai-comment-responder' ),
                'word_count_min' => __( 'Minimum word count, e.g. 50', 'replymind-ai-comment-responder' ),
                'word_count_max' => __( 'Maximum word count, e.g. 20', 'replymind-ai-comment-responder' ),
                'author_email'   => __( 'Comma-separated emails or wildcard domains, e.g. user@example.com, *@competitor.com', 'replymind-ai-comment-responder' ),
                'post_type'      => __( 'Comma-separated post types, e.g. post, product', 'replymind-ai-comment-responder' ),
            ),
            'condLabels'   => array(
                'always'         => __( 'Always (all comments)', 'replymind-ai-comment-responder' ),
                'keyword'        => __( 'Contains keyword(s)', 'replymind-ai-comment-responder' ),
                'category'       => __( 'Post category ID(s)', 'replymind-ai-comment-responder' ),
                'word_count_min' => __( 'Word count ≥ ', 'replymind-ai-comment-responder' ),
                'word_count_max' => __( 'Word count ≤ ', 'replymind-ai-comment-responder' ),
                'author_email'   => __( 'Author email', 'replymind-ai-comment-responder' ),
                'post_type'      => __( 'Post type', 'replymind-ai-comment-responder' ),
            ),
            'actionLabels' => array(
                'skip'   => __( 'Skip', 'replymind-ai-comment-responder' ),
                'flag'   => __( 'Flag', 'replymind-ai-comment-responder' ),
                'tone'   => __( 'Tone', 'replymind-ai-comment-responder' ),
                'prompt' => __( 'Prompt+', 'replymind-ai-comment-responder' ),
            ),
            'i18n'         => array(
                'editRule'      => __( 'Edit Rule', 'replymind-ai-comment-responder' ),
                'addRule'       => __( 'Add Rule', 'replymind-ai-comment-responder' ),
                'valueLabel'    => __( 'Value', 'replymind-ai-comment-responder' ),
                'enterLabel'    => __( 'Please enter a label.', 'replymind-ai-comment-responder' ),
                'saveFailed'    => __( 'Save failed.', 'replymind-ai-comment-responder' ),
                'requestFailed' => __( 'Request failed.', 'replymind-ai-comment-responder' ),
                'confirmDelete' => __( 'Delete this rule? This cannot be undone.', 'replymind-ai-comment-responder' ),
                'dragToReorder' => __( 'Drag to reorder', 'replymind-ai-comment-responder' ),
                'edit'          => __( 'Edit', 'replymind-ai-comment-responder' ),
                'deleteLbl'     => __( 'Delete', 'replymind-ai-comment-responder' ),
            ),
        );
        wp_localize_script( 'replymind-rules', 'replyMindRules', $rules_config );
        ?>

        <div class="rm-rules-header">
            <h2><?php esc_html_e( 'Reply Rules', 'replymind-ai-comment-responder' ); ?></h2>
            <button id="replymind-add-rule" class="button button-primary">
                + <?php esc_html_e( 'Add Rule', 'replymind-ai-comment-responder' ); ?>
            </button>
        </div>

        <p style="color:#50575e;margin-top:0;">
            <?php esc_html_e( 'Rules are evaluated in order — the first match wins. Drag rows to reorder. Use rules to skip, flag, or customise replies based on comment content, category, or author.', 'replymind-ai-comment-responder' ); ?>
        </p>

        <?php if ( empty( $rules ) ) : ?>
            <p id="replymind-rules-empty" style="color:#646970;padding:24px 0;">
                <?php esc_html_e( 'No rules yet. Click "Add Rule" to create your first rule.', 'replymind-ai-comment-responder' ); ?>
            </p>
        <?php endif; ?>

        <table class="wp-list-table widefat fixed striped" id="replymind-rules-table" <?php echo empty( $rules ) ? 'style="display:none;"' : ''; ?>>
            <thead>
                <tr>
                    <th class="col-order">☰</th>
                    <th class="col-toggle"><?php esc_html_e( 'On', 'replymind-ai-comment-responder' ); ?></th>
                    <th><?php esc_html_e( 'Label', 'replymind-ai-comment-responder' ); ?></th>
                    <th><?php esc_html_e( 'Condition', 'replymind-ai-comment-responder' ); ?></th>
                    <th class="col-action"><?php esc_html_e( 'Action', 'replymind-ai-comment-responder' ); ?></th>
                    <th class="col-ops"></th>
                </tr>
            </thead>
            <tbody id="replymind-rules-tbody">
                <?php foreach ( $rules as $rule ) : ?>
                    <?php $this->render_rule_row( $rule, $condition_labels, $action_labels ); ?>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Modal -->
        <div id="replymind-rule-modal-wrap">
            <div id="replymind-rule-modal">
                <h3 id="replymind-rule-modal-title"><?php esc_html_e( 'Add Rule', 'replymind-ai-comment-responder' ); ?></h3>

                <input type="hidden" id="rm-rule-id" value="" />

                <label for="rm-label"><?php esc_html_e( 'Rule label (for your reference)', 'replymind-ai-comment-responder' ); ?></label>
                <input type="text" id="rm-label" placeholder="<?php esc_attr_e( 'e.g. Skip spam keywords', 'replymind-ai-comment-responder' ); ?>" />

                <label for="rm-condition-type"><?php esc_html_e( 'Condition', 'replymind-ai-comment-responder' ); ?></label>
                <select id="rm-condition-type">
                    <?php foreach ( $condition_labels as $val => $label ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>

                <div id="rm-condition-value-wrap">
                    <label for="rm-condition-value" id="rm-condition-value-label"><?php esc_html_e( 'Value', 'replymind-ai-comment-responder' ); ?></label>
                    <input type="text" id="rm-condition-value" />
                    <p id="rm-condition-hint" style="margin:-10px 0 14px;font-size:12px;color:#50575e;"></p>
                </div>

                <label for="rm-action"><?php esc_html_e( 'Action', 'replymind-ai-comment-responder' ); ?></label>
                <select id="rm-action">
                    <?php foreach ( $action_labels as $val => $label ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>

                <div id="rm-action-value-wrap">
                    <div id="rm-tone-wrap" style="display:none;">
                        <label for="rm-tone-select"><?php esc_html_e( 'Tone', 'replymind-ai-comment-responder' ); ?></label>
                        <select id="rm-tone-select">
                            <?php foreach ( $tone_options as $val => $label ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="rm-prompt-wrap" style="display:none;">
                        <label for="rm-prompt-text"><?php esc_html_e( 'Additional prompt instructions (appended to the main prompt)', 'replymind-ai-comment-responder' ); ?></label>
                        <textarea id="rm-prompt-text" placeholder="<?php esc_attr_e( 'e.g. Keep the reply under 50 words and express empathy for the customer\'s issue.', 'replymind-ai-comment-responder' ); ?>"></textarea>
                    </div>
                </div>

                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-bottom:18px;">
                    <input type="checkbox" id="rm-enabled" checked />
                    <?php esc_html_e( 'Enable this rule immediately', 'replymind-ai-comment-responder' ); ?>
                </label>

                <p style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0;">
                    <button id="rm-save-rule" class="button button-primary"><?php esc_html_e( 'Save Rule', 'replymind-ai-comment-responder' ); ?></button>
                    <button id="rm-cancel-rule" class="button"><?php esc_html_e( 'Cancel', 'replymind-ai-comment-responder' ); ?></button>
                    <span id="rm-modal-error" style="color:#d63638;font-size:12px;"></span>
                </p>
            </div>
        </div>

        <?php
    }

    // -------------------------------------------------------------------------
    // Server-side row rendering
    // -------------------------------------------------------------------------

    private function render_rule_row( $rule, $condition_labels, $action_labels ) {
        $enabled     = ! empty( $rule['enabled'] );
        $toggle_cls  = $enabled ? 'replymind-rule-toggle active' : 'replymind-rule-toggle';
        $action_cls  = 'replymind-tag-' . esc_attr( $rule['action'] );
        $action_text = isset( $action_labels[ $rule['action'] ] ) ? $action_labels[ $rule['action'] ] : $rule['action'];

        $condition_text = isset( $condition_labels[ $rule['condition_type'] ] ) ? $condition_labels[ $rule['condition_type'] ] : $rule['condition_type'];
        if ( 'always' !== $rule['condition_type'] && ! empty( $rule['condition_value'] ) ) {
            $condition_text .= ': <em>' . esc_html( $rule['condition_value'] ) . '</em>';
        }

        $action_detail = '';
        if ( 'tone' === $rule['action'] && ! empty( $rule['action_value'] ) ) {
            $action_detail = ' <em>' . esc_html( $rule['action_value'] ) . '</em>';
        }
        if ( 'prompt' === $rule['action'] && ! empty( $rule['action_value'] ) ) {
            $short = wp_trim_words( $rule['action_value'], 8, '…' );
            $action_detail = ' <em>' . esc_html( $short ) . '</em>';
        }

        // Encode the rule as a data-rule attribute so the extracted JS can
        // read it without any inline <script>. wp_json_encode + esc_attr keeps
        // it safe for embedding in the attribute value.
        $rule_attr = wp_json_encode( $rule );
        ?>
        <tr data-id="<?php echo esc_attr( $rule['id'] ); ?>" data-rule="<?php echo esc_attr( $rule_attr ); ?>">
            <td class="col-order" title="<?php esc_attr_e( 'Drag to reorder', 'replymind-ai-comment-responder' ); ?>">☰</td>
            <td class="col-toggle">
                <a href="#" class="rm-toggle-rule <?php echo esc_attr( $toggle_cls ); ?>" data-id="<?php echo esc_attr( $rule['id'] ); ?>"><span></span></a>
            </td>
            <td><strong><?php echo esc_html( $rule['label'] ); ?></strong></td>
            <td><?php echo $condition_text; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
            <td class="col-action">
                <span class="<?php echo esc_attr( $action_cls ); ?>"><?php echo esc_html( $action_text ); ?></span><?php echo $action_detail; // phpcs:ignore WordPress.Security.EscapeOutput ?>
            </td>
            <td class="col-ops">
                <a href="#" class="rm-edit-rule button button-small rm-rule-edit-btn"><?php esc_html_e( 'Edit', 'replymind-ai-comment-responder' ); ?></a>
                <a href="#" class="rm-delete-rule button button-small rm-rule-delete-btn" data-id="<?php echo esc_attr( $rule['id'] ); ?>"><?php esc_html_e( 'Delete', 'replymind-ai-comment-responder' ); ?></a>
            </td>
        </tr>
        <?php
    }
}
