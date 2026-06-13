<?php
/**
 * Plugin Name: ReplyMind - AI Comment Responder
 * Plugin URI: https://wordpress.org/plugins/replymind-ai-comment-responder/
 * Description: Generate AI-powered comment replies using OpenAI or Anthropic Claude. Replies are posted as the actual post author with suggestion review or fully automatic mode.
 * Version: 1.0.0
 * Author: Approid Tech
 * Author URI: https://approidtech.com/
 * Text Domain: replymind-ai-comment-responder
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'REPLYMIND_VERSION' ) ) {
    define( 'REPLYMIND_VERSION', '1.0.0' );
}

if ( ! defined( 'REPLYMIND_PLUGIN_DIR' ) ) {
    define( 'REPLYMIND_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'REPLYMIND_PLUGIN_URL' ) ) {
    define( 'REPLYMIND_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'REPLYMIND_TEXTDOMAIN' ) ) {
    define( 'REPLYMIND_TEXTDOMAIN', 'replymind-ai-comment-responder' );
}

require_once REPLYMIND_PLUGIN_DIR . 'includes/class-replymind-loader.php';
require_once REPLYMIND_PLUGIN_DIR . 'includes/class-replymind-utils.php';
require_once REPLYMIND_PLUGIN_DIR . 'admin/class-replymind-admin.php';
require_once REPLYMIND_PLUGIN_DIR . 'public/class-replymind-public.php';

function replymind_run_plugin() {
    $loader = new ReplyMind_Loader();
    $admin  = new ReplyMind_Admin();
    $public = new ReplyMind_Public();

    $loader->run();
    $admin->run();
    $public->run();
}

register_activation_hook( __FILE__, 'replymind_activation_redirect' );
add_action( 'admin_init', 'replymind_maybe_redirect_after_activation' );

function replymind_activation_redirect() {
    add_option( 'replymind_do_activation_redirect', '1' );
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

    wp_safe_redirect( admin_url( 'options-general.php?page=replymind-responder' ) );
    exit;
}

replymind_run_plugin();
