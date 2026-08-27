<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Multisite Network Support (Feature 10)
 *
 * When running inside a WordPress Multisite network:
 *   - Adds a Network Admin settings page showing all sites where the
 *     plugin is active, their license status, and reply counts.
 *   - Provides a "Push settings to all sites" button that copies the
 *     API key, core settings, and pro settings from the current site
 *     to every site in the network where the plugin is active.
 *   - Stores the network-level push in a site option so it can be
 *     triggered again after future setting changes.
 */
class ReplyMind_Multisite {

    public function run() {
        if ( ! is_multisite() ) {
            return;
        }

        add_action( 'network_admin_menu',     array( $this, 'add_network_menu' ) );
        add_action( 'network_admin_notices',  array( $this, 'network_admin_notices' ) );
        add_action( 'admin_post_replymind_pro_push_settings', array( $this, 'handle_push_settings' ) );
    }

    // -------------------------------------------------------------------------
    // Network menu
    // -------------------------------------------------------------------------

    public function add_network_menu() {
        add_submenu_page(
            'settings.php',
            __( 'ReplyMind Pro Network', 'replymind-ai-comment-responder' ),
            __( 'ReplyMind Pro', 'replymind-ai-comment-responder' ),
            'manage_network_options',
            'replymind-pro-network',
            array( $this, 'render_network_page' )
        );
    }

    // -------------------------------------------------------------------------
    // Network settings page
    // -------------------------------------------------------------------------

    public function render_network_page() {
        if ( ! current_user_can( 'manage_network_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'replymind-ai-comment-responder' ) );
        }

        $sites      = get_sites( array( 'number' => 200 ) );
        $plugin_path = 'replymind-ai-comment-responder/replymind-ai-comment-responder.php';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'ReplyMind Pro — Network Overview', 'replymind-ai-comment-responder' ); ?></h1>
            <p><?php esc_html_e( 'Overview of all sites in this network where ReplyMind Pro is active.', 'replymind-ai-comment-responder' ); ?></p>

            <!-- Push settings form -->
            <div style="background:#fff;border:1px solid #c3c4c7;padding:16px 20px;margin-bottom:24px;border-radius:3px;">
                <h3 style="margin-top:0;"><?php esc_html_e( 'Push Settings to All Sites', 'replymind-ai-comment-responder' ); ?></h3>
                <p style="color:#50575e;">
                    <?php esc_html_e( 'Copies the API key, core settings, and pro settings from the current site to every network site where ReplyMind Pro is active. Individual site licenses are not affected.', 'replymind-ai-comment-responder' ); ?>
                </p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="replymind_pro_push_settings" />
                    <?php wp_nonce_field( 'replymind_pro_push_settings' ); ?>
                    <button type="submit" class="button button-primary"
                            onclick="return confirm('<?php echo esc_js( __( 'This will overwrite ReplyMind settings on all active network sites. Continue?', 'replymind-ai-comment-responder' ) ); ?>');">
                        <?php esc_html_e( 'Push Settings Now', 'replymind-ai-comment-responder' ); ?>
                    </button>
                </form>
            </div>

            <!-- Sites table -->
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Site', 'replymind-ai-comment-responder' ); ?></th>
                        <th style="width:90px;"><?php esc_html_e( 'Active', 'replymind-ai-comment-responder' ); ?></th>
                        <th style="width:120px;"><?php esc_html_e( 'License', 'replymind-ai-comment-responder' ); ?></th>
                        <th style="width:100px;"><?php esc_html_e( 'AI Replies', 'replymind-ai-comment-responder' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $sites as $site ) : ?>
                        <?php
                        switch_to_blog( $site->blog_id );
                        $is_active    = is_plugin_active( $plugin_path );
                        $license_data = get_option( 'replymind_pro_license', array() );
                        $license_status = isset( $license_data['status'] ) ? $license_data['status'] : 'not_activated';
                        $reply_count  = (int) get_comments( array(
                            'count'      => true,
                            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                                array( 'key' => '_replymind_reply_generated', 'value' => '1' ),
                            ),
                        ) );
                        restore_current_blog();

                        $status_labels = array(
                            'active'        => __( 'Active', 'replymind-ai-comment-responder' ),
                            'invalid'       => __( 'Invalid', 'replymind-ai-comment-responder' ),
                            'not_activated' => __( 'Not Activated', 'replymind-ai-comment-responder' ),
                        );
                        $status_colors = array(
                            'active'        => '#00a32a',
                            'invalid'       => '#d63638',
                            'not_activated' => '#646970',
                        );
                        $ls_label = isset( $status_labels[ $license_status ] ) ? $status_labels[ $license_status ] : $license_status;
                        $ls_color = isset( $status_colors[ $license_status ] ) ? $status_colors[ $license_status ] : '#646970';
                        ?>
                        <tr>
                            <td>
                                <strong><a href="<?php echo esc_url( get_home_url( $site->blog_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $site->domain . $site->path ); ?></a></strong>
                                <br />
                                <span style="font-size:11px;color:#646970;">
                                    <a href="<?php echo esc_url( get_admin_url( $site->blog_id, 'admin.php?page=replymind-responder' ) ); ?>">
                                        <?php esc_html_e( 'Settings', 'replymind-ai-comment-responder' ); ?>
                                    </a>
                                </span>
                            </td>
                            <td>
                                <?php if ( $is_active ) : ?>
                                    <span style="color:#00a32a;font-weight:600;">&#10003; <?php esc_html_e( 'Yes', 'replymind-ai-comment-responder' ); ?></span>
                                <?php else : ?>
                                    <span style="color:#646970;">— <?php esc_html_e( 'No', 'replymind-ai-comment-responder' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span style="color:<?php echo esc_attr( $ls_color ); ?>;font-weight:600;"><?php echo esc_html( $ls_label ); ?></span>
                            </td>
                            <td><?php echo esc_html( number_format_i18n( $reply_count ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    // -------------------------------------------------------------------------
    // Push settings handler
    // -------------------------------------------------------------------------

    public function handle_push_settings() {
        if ( ! current_user_can( 'manage_network_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'replymind-ai-comment-responder' ) );
        }

        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'replymind_pro_push_settings' ) ) {
            wp_die( esc_html__( 'Nonce verification failed.', 'replymind-ai-comment-responder' ) );
        }

        $source_blog_id  = get_current_blog_id();
        $api_key         = get_option( 'replymind_api_key', '' );
        $core_settings   = get_option( 'replymind_settings', array() );
        $pro_settings    = get_option( 'replymind_pro_settings', array() );
        $plugin_path     = 'replymind-ai-comment-responder/replymind-ai-comment-responder.php';
        $pushed          = 0;

        $sites = get_sites( array( 'number' => 500 ) );
        foreach ( $sites as $site ) {
            if ( (int) $site->blog_id === $source_blog_id ) {
                continue;
            }
            switch_to_blog( $site->blog_id );
            if ( is_plugin_active( $plugin_path ) ) {
                if ( $api_key ) {
                    update_option( 'replymind_api_key', $api_key );
                }
                if ( $core_settings ) {
                    update_option( 'replymind_settings', $core_settings );
                }
                if ( $pro_settings ) {
                    update_option( 'replymind_pro_settings', $pro_settings );
                }
                $pushed++;
            }
            restore_current_blog();
        }

        wp_safe_redirect( add_query_arg(
            array(
                'page'                    => 'replymind-pro-network',
                'replymind_push_result'   => 'success',
                'replymind_push_count'    => $pushed,
            ),
            network_admin_url( 'settings.php' )
        ) );
        exit;
    }

    // -------------------------------------------------------------------------
    // Network admin notices
    // -------------------------------------------------------------------------

    public function network_admin_notices() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['replymind_push_result'] ) && 'success' === sanitize_key( wp_unslash( $_GET['replymind_push_result'] ) ) ) {
            $count = isset( $_GET['replymind_push_count'] ) ? absint( wp_unslash( $_GET['replymind_push_count'] ) ) : 0;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                esc_html(
                    sprintf(
                        /* translators: %d: number of sites updated */
                        _n(
                            'ReplyMind Pro settings pushed to %d site.',
                            'ReplyMind Pro settings pushed to %d sites.',
                            $count,
                            'replymind-ai-comment-responder'
                        ),
                        $count
                    )
                )
            );
        }
    }
}
