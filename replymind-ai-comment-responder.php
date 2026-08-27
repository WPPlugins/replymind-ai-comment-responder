<?php
/**
 * Plugin Name: ReplyMind - AI Comment Responder
 * Plugin URI: https://wordpress.org/plugins/replymind-ai-comment-responder/
 * Description: Generate AI-powered comment replies with OpenAI, Anthropic Claude, or Google Gemini. Advanced rules, sentiment detection, email approval, scheduling, per-post overrides, WooCommerce review replies, analytics, white-label, and multisite — all included, free.
 * Version: 1.1.1
 * Author: Approid Tech
 * Author URI: https://approidtech.com/
 * Text Domain: replymind-ai-comment-responder
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 7.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'REPLYMIND_VERSION' ) ) {
    define( 'REPLYMIND_VERSION', '1.1.1' );
}

if ( ! defined( 'REPLYMIND_PLUGIN_DIR' ) ) {
    define( 'REPLYMIND_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'REPLYMIND_PLUGIN_URL' ) ) {
    define( 'REPLYMIND_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'REPLYMIND_PLUGIN_BASENAME' ) ) {
    define( 'REPLYMIND_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'REPLYMIND_TEXTDOMAIN' ) ) {
    define( 'REPLYMIND_TEXTDOMAIN', 'replymind-ai-comment-responder' );
}

// Core includes.
require_once REPLYMIND_PLUGIN_DIR . 'includes/class-replymind-loader.php';
require_once REPLYMIND_PLUGIN_DIR . 'includes/class-replymind-utils.php';
require_once REPLYMIND_PLUGIN_DIR . 'admin/class-replymind-admin.php';
require_once REPLYMIND_PLUGIN_DIR . 'public/class-replymind-public.php';

// Feature classes (previously "Pro" — now bundled free in v1.1).
require_once REPLYMIND_PLUGIN_DIR . 'admin/tabs/class-tab-rules.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-reply-rules.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-per-post-settings.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-email-approval.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-sentiment.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-woocommerce.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-scheduler.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-analytics.php';
require_once REPLYMIND_PLUGIN_DIR . 'pro/class-multisite.php';

function replymind_run_plugin() {
    $loader = new ReplyMind_Loader();
    $admin  = new ReplyMind_Admin();
    $public = new ReplyMind_Public();

    $loader->run();
    $admin->run();
    $public->run();

    // Feature classes. No license gating — all features are free in 1.1+.
    ( new ReplyMind_Reply_Rules() )->run();
    ( new ReplyMind_PerPostSettings() )->run();
    ( new ReplyMind_EmailApproval() )->run();
    ( new ReplyMind_Sentiment() )->run();
    ( new ReplyMind_Scheduler() )->run();
    ( new ReplyMind_Analytics() )->run();

    if ( ReplyMind_Utils::is_woocommerce_active() ) {
        ( new ReplyMind_Woocommerce() )->run();
    }

    if ( is_multisite() ) {
        ( new ReplyMind_Multisite() )->run();
    }
}

register_activation_hook( __FILE__,   'replymind_on_activate' );
register_deactivation_hook( __FILE__, 'replymind_on_deactivate' );
add_action( 'admin_init',              'replymind_maybe_redirect_after_activation' );

function replymind_on_activate() {
    // First activation flag → triggers welcome redirect.
    add_option( 'replymind_do_activation_redirect', '1' );

    // Seamless migration for anyone who used the previously paid Pro plugin:
    // copy their pro settings + rules into the merged free plugin's option
    // keys so no reconfiguration is required.
    if ( ! get_option( 'replymind_1_1_migrated' ) ) {
        // Reply rules were stored under the same option key by the paid Pro
        // plugin, so they carry over automatically. Nothing to do here beyond
        // marking the migration done to avoid re-running.
        update_option( 'replymind_1_1_migrated', '1' );
    }
}

function replymind_on_deactivate() {
    wp_clear_scheduled_hook( 'replymind_process_comment' );
    wp_clear_scheduled_hook( 'replymind_process_wc_review' );
}

function replymind_maybe_redirect_after_activation() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( ! get_option( 'replymind_do_activation_redirect', false ) ) {
        return;
    }

    delete_option( 'replymind_do_activation_redirect' );

    if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    wp_safe_redirect( admin_url( 'admin.php?page=replymind-responder' ) );
    exit;
}

replymind_run_plugin();
