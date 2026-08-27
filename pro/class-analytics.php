<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Analytics Dashboard (Feature 8)
 *
 * Reads from:
 *   - replymind_logs option  (per-reply log entries)
 *   - Comment meta           (_replymind_reply_generated, _replymind_pending_reply,
 *                             _replymind_sentiment, _replymind_flagged)
 *
 * Displays: summary cards, 30-day activity chart (CSS bars), top posts,
 * sentiment breakdown, and recent error log.
 */
class ReplyMind_Analytics {

    public function run() {
        // No hooks needed — admin tab renders on demand.
    }

    // -------------------------------------------------------------------------
    // Admin render
    // -------------------------------------------------------------------------

    public function render_admin() {
        $stats = $this->collect_stats();
        $logs  = get_option( 'replymind_logs', array() );
        // Styles for this tab live in admin/css/replymind-admin.css and are
        // enqueued by the admin class whenever the settings page loads.
        ?>
        <h2 class="rm-analytics-heading"><?php esc_html_e( 'Analytics', 'replymind-ai-comment-responder' ); ?></h2>

        <!-- Summary cards -->
        <div class="rm-analytics-cards">
            <?php
            $cards = array(
                array( 'num' => $stats['published'],  'label' => __( 'Replies Published', 'replymind-ai-comment-responder' ),  'color' => '#00a32a' ),
                array( 'num' => $stats['pending'],    'label' => __( 'Drafts Pending',    'replymind-ai-comment-responder' ),  'color' => '#dba617' ),
                array( 'num' => $stats['flagged'],    'label' => __( 'Flagged',           'replymind-ai-comment-responder' ),  'color' => '#664d03' ),
                array( 'num' => $stats['errors'],     'label' => __( 'Errors',            'replymind-ai-comment-responder' ),  'color' => '#d63638' ),
                array( 'num' => $stats['log_total'],  'label' => __( 'Log Entries',       'replymind-ai-comment-responder' ),  'color' => '#2271b1' ),
            );
            foreach ( $cards as $card ) :
                ?>
                <div class="rm-analytics-card">
                    <p class="rm-card-num" style="color:<?php echo esc_attr( $card['color'] ); ?>;"><?php echo esc_html( number_format_i18n( $card['num'] ) ); ?></p>
                    <p class="rm-card-label"><?php echo esc_html( $card['label'] ); ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- 30-day activity chart -->
        <h3><?php esc_html_e( 'AI Replies Generated — Last 30 Days', 'replymind-ai-comment-responder' ); ?></h3>
        <div class="rm-chart-wrap">
            <?php $this->render_activity_chart( $logs ); ?>
        </div>

        <div class="rm-two-col">

            <!-- Top posts -->
            <div>
                <h3><?php esc_html_e( 'Top Posts by AI Replies', 'replymind-ai-comment-responder' ); ?></h3>
                <?php $this->render_top_posts( $stats['top_posts'] ); ?>
            </div>

            <!-- Sentiment breakdown -->
            <div>
                <h3><?php esc_html_e( 'Sentiment Breakdown', 'replymind-ai-comment-responder' ); ?></h3>
                <?php $this->render_sentiment_chart( $stats['sentiment'] ); ?>
            </div>

        </div>

        <!-- Recent errors -->
        <?php if ( ! empty( $stats['recent_errors'] ) ) : ?>
        <h3 style="margin-top:28px;"><?php esc_html_e( 'Recent Errors', 'replymind-ai-comment-responder' ); ?></h3>
        <table class="wp-list-table widefat fixed striped" style="max-width:720px;">
            <thead>
                <tr>
                    <th style="width:150px;"><?php esc_html_e( 'Time', 'replymind-ai-comment-responder' ); ?></th>
                    <th style="width:90px;"><?php esc_html_e( 'Comment', 'replymind-ai-comment-responder' ); ?></th>
                    <th><?php esc_html_e( 'Error', 'replymind-ai-comment-responder' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $stats['recent_errors'] as $entry ) : ?>
                <tr>
                    <td><?php echo esc_html( $entry['time'] ); ?></td>
                    <td>
                        <a href="<?php echo esc_url( admin_url( 'comment.php?action=editcomment&c=' . absint( $entry['comment_id'] ) ) ); ?>">
                            #<?php echo esc_html( $entry['comment_id'] ); ?>
                        </a>
                    </td>
                    <td style="color:#842029;"><?php echo esc_html( $entry['message'] ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <?php
    }

    // -------------------------------------------------------------------------
    // Data collection
    // -------------------------------------------------------------------------

    private function collect_stats() {
        // Published replies.
        $published = (int) get_comments( array(
            'count'      => true,
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                array( 'key' => '_replymind_reply_generated', 'value' => '1' ),
            ),
        ) );

        // Pending drafts.
        $pending = (int) get_comments( array(
            'count'      => true,
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                array( 'key' => '_replymind_pending_reply', 'compare' => 'EXISTS' ),
                array( 'key' => '_replymind_pending_reply', 'value' => '', 'compare' => '!=' ),
            ),
        ) );

        // Flagged comments.
        $flagged = (int) get_comments( array(
            'count'      => true,
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                array( 'key' => '_replymind_flagged', 'value' => '1' ),
            ),
        ) );

        // Error count from logs.
        $logs         = get_option( 'replymind_logs', array() );
        $errors       = 0;
        $recent_errors = array();
        foreach ( $logs as $entry ) {
            if ( 'error' === ( $entry['status'] ?? '' ) ) {
                $errors++;
                if ( count( $recent_errors ) < 10 ) {
                    $recent_errors[] = $entry;
                }
            }
        }

        // Top posts: tally log entries by post.
        $post_counts = array();
        foreach ( $logs as $entry ) {
            if ( 'success' !== ( $entry['status'] ?? '' ) ) {
                continue;
            }
            $cid  = absint( $entry['comment_id'] );
            $c    = get_comment( $cid );
            $pid  = $c ? (int) $c->comment_post_ID : 0;
            if ( $pid ) {
                $post_counts[ $pid ] = ( $post_counts[ $pid ] ?? 0 ) + 1;
            }
        }
        arsort( $post_counts );
        $top_posts = array_slice( $post_counts, 0, 8, true );

        // Sentiment breakdown.
        $sentiment = array( 'positive' => 0, 'neutral' => 0, 'negative' => 0 );
        foreach ( array( 'positive', 'neutral', 'negative' ) as $s ) {
            $sentiment[ $s ] = (int) get_comments( array(
                'count'      => true,
                'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    array( 'key' => '_replymind_sentiment', 'value' => $s ),
                ),
            ) );
        }

        return array(
            'published'     => $published,
            'pending'       => $pending,
            'flagged'       => $flagged,
            'errors'        => $errors,
            'log_total'     => count( $logs ),
            'top_posts'     => $top_posts,
            'sentiment'     => $sentiment,
            'recent_errors' => $recent_errors,
        );
    }

    // -------------------------------------------------------------------------
    // Chart renderers
    // -------------------------------------------------------------------------

    private function render_activity_chart( $logs ) {
        // Build day buckets for last 30 days.
        $days    = array();
        $buckets = array();
        for ( $i = 29; $i >= 0; $i-- ) {
            $date            = gmdate( 'Y-m-d', strtotime( "-{$i} days" ) );
            $days[]          = $date;
            $buckets[ $date ] = 0;
        }

        foreach ( $logs as $entry ) {
            if ( 'success' !== ( $entry['status'] ?? '' ) ) {
                continue;
            }
            $day = substr( $entry['time'], 0, 10 );
            if ( isset( $buckets[ $day ] ) ) {
                $buckets[ $day ]++;
            }
        }

        $max = max( 1, max( array_values( $buckets ) ) );
        echo '<div class="rm-chart-bars">';
        foreach ( $days as $date ) {
            $count = $buckets[ $date ];
            $pct     = max( 2, (int) round( ( $count / $max ) * 100 ) );
            $tip_str = esc_attr( $date . ': ' . $count );
            echo '<div class="rm-chart-bar" style="height:' . absint( $pct ) . '%;" data-tip="' . $tip_str . '" title="' . $tip_str . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tip_str is esc_attr()
        }
        echo '</div>';
        echo '<div class="rm-chart-dates">';
        echo '<span>' . esc_html( gmdate( 'M j', strtotime( '-29 days' ) ) ) . '</span>';
        echo '<span>' . esc_html( gmdate( 'M j', strtotime( '-14 days' ) ) ) . '</span>';
        echo '<span>' . esc_html__( 'Today', 'replymind-ai-comment-responder' ) . '</span>';
        echo '</div>';
    }

    private function render_top_posts( $top_posts ) {
        if ( empty( $top_posts ) ) {
            echo '<p style="color:#646970;">' . esc_html__( 'No data yet.', 'replymind-ai-comment-responder' ) . '</p>';
            return;
        }
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'Post', 'replymind-ai-comment-responder' ) . '</th>';
        echo '<th style="width:80px;text-align:right;">' . esc_html__( 'Replies', 'replymind-ai-comment-responder' ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( $top_posts as $post_id => $count ) {
            $title    = get_the_title( $post_id );
            $edit_url = get_edit_post_link( $post_id );
            echo '<tr>';
            echo '<td>';
            if ( $edit_url ) {
                echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html( $title ) . '</a>';
            } else {
                echo esc_html( $title );
            }
            echo '</td>';
            echo '<td style="text-align:right;font-weight:600;">' . esc_html( $count ) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private function render_sentiment_chart( $sentiment ) {
        $total = array_sum( $sentiment );
        if ( $total === 0 ) {
            echo '<p style="color:#646970;">' . esc_html__( 'No sentiment data yet. Enable Sentiment Detection in Pro Settings.', 'replymind-ai-comment-responder' ) . '</p>';
            return;
        }

        $bars = array(
            'positive' => array( 'label' => __( 'Positive', 'replymind-ai-comment-responder' ), 'class' => 'rm-fill-pos' ),
            'neutral'  => array( 'label' => __( 'Neutral',  'replymind-ai-comment-responder' ), 'class' => 'rm-fill-neu' ),
            'negative' => array( 'label' => __( 'Negative', 'replymind-ai-comment-responder' ), 'class' => 'rm-fill-neg' ),
        );

        foreach ( $bars as $key => $bar ) {
            $count = $sentiment[ $key ];
            $pct   = $total > 0 ? round( ( $count / $total ) * 100 ) : 0;
            echo '<div class="rm-sentiment-bar">';
            echo '<span class="rm-sb-label">' . esc_html( $bar['label'] ) . '</span>';
            echo '<div class="rm-sb-track"><div class="rm-sb-fill ' . esc_attr( $bar['class'] ) . '" style="width:' . esc_attr( $pct ) . '%;"></div></div>';
            echo '<span class="rm-sb-count">' . esc_html( $count ) . '</span>';
            echo '</div>';
        }
    }
}
