<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'replymind_api_key' );
delete_option( 'replymind_settings' );
delete_option( 'replymind_logs' );
delete_option( 'replymind_do_activation_redirect' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        "DELETE FROM {$wpdb->commentmeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like( '_replymind_' ) . '%'
    )
);
