<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Reply Scheduling (Feature 6)
 *
 * Delays AI reply generation so responses don't appear instant.
 * Applies only to Auto mode — suggestion mode always drafts immediately
 * so authors can review without waiting.
 */
class ReplyMind_Scheduler {

    public function run() {
        // No hooks — delay logic is called statically from the public pipeline.
    }

    /**
     * Returns the cron delay in seconds (0 = fire immediately).
     *
     * @param  array $settings      Core settings (checks 'mode').
     * @param  array $pro_settings  Pro settings.
     * @return int
     */
    public static function get_delay_seconds( $settings, $pro_settings ) {
        if ( empty( $pro_settings['schedule_enabled'] ) ) {
            return 0;
        }

        // Only delay auto mode — suggestion drafts immediately.
        if ( 'auto' !== ( isset( $settings['mode'] ) ? $settings['mode'] : '' ) ) {
            return 0;
        }

        $hours = isset( $pro_settings['schedule_delay_hours'] )
            ? (int) $pro_settings['schedule_delay_hours']
            : 1;

        $hours = max( 1, min( 168, $hours ) ); // 1 h … 7 days
        return $hours * HOUR_IN_SECONDS;
    }
}
