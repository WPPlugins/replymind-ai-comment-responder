<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Sentiment Detection (Feature 4)
 *
 * Analyses comment text using a scored keyword list and classifies each
 * comment as positive, neutral, or negative before AI generation.
 *
 * When sentiment is negative the configured action fires:
 *   flag       — mark with _replymind_flagged + _replymind_sentiment meta.
 *   skip       — do not generate a reply (caller must honour this).
 *   empathetic — override the tone setting to "empathetic".
 *
 * The detected sentiment is always stored in _replymind_sentiment meta
 * so it can be shown in the comment list column.
 */
class ReplyMind_Sentiment {

    public function run() {
        // No hooks needed — all logic is called statically from the pipeline.
    }

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Analyse a comment, store sentiment meta, and apply the configured action
     * to the settings array.
     *
     * @param  WP_Comment $comment
     * @param  array      $settings      Current generation settings.
     * @param  array      $pro_settings  Pro settings (from ReplyMind_Utils::get_pro_settings()).
     * @return array {
     *   action    string  'none'|'skip'|'flag'|'empathetic' — what the caller should do.
     *   settings  array   Possibly modified settings (tone may be overridden).
     *   sentiment string  'positive'|'neutral'|'negative'
     * }
     */
    public static function evaluate( $comment, $settings, $pro_settings ) {
        $sentiment = self::analyze( $comment->comment_content );
        update_comment_meta( (int) $comment->comment_ID, '_replymind_sentiment', $sentiment );

        if ( 'negative' !== $sentiment ) {
            return array( 'action' => 'none', 'settings' => $settings, 'sentiment' => $sentiment );
        }

        $action = isset( $pro_settings['sentiment_negative_action'] )
            ? $pro_settings['sentiment_negative_action']
            : 'flag';

        if ( 'empathetic' === $action ) {
            $settings['tone'] = 'empathetic';
            return array( 'action' => 'none', 'settings' => $settings, 'sentiment' => $sentiment );
        }

        // 'flag' or 'skip' — tone unchanged, caller acts on action value.
        return array( 'action' => $action, 'settings' => $settings, 'sentiment' => $sentiment );
    }

    /**
     * Classify text as positive / neutral / negative using a weighted keyword score.
     *
     * @param  string $text  Raw comment text.
     * @return string 'positive'|'neutral'|'negative'
     */
    public static function analyze( $text ) {
        $clean = strtolower( wp_strip_all_tags( $text ) );
        $score = 0;

        // ── Negative signals ─────────────────────────────────────────────────
        $negative = array(
            // Strong frustration / anger (weight 2)
            'terrible'   => 2, 'horrible'   => 2, 'awful'      => 2,
            'disgusting' => 2, 'pathetic'   => 2, 'useless'    => 2,
            'worthless'  => 2, 'scam'       => 2, 'fraud'      => 2,
            'worst ever' => 2, 'never again'=> 2, 'complete waste' => 2,
            // Moderate dissatisfaction (weight 1)
            'bad'        => 1, 'poor'       => 1, 'hate'       => 1,
            'broken'     => 1, 'wrong'      => 1, 'error'      => 1,
            'problem'    => 1, 'issue'      => 1, 'not working'=> 1,
            'failed'     => 1, 'failure'    => 1, 'slow'       => 1,
            'disappointed' => 1, 'disappointing' => 1, 'frustrating' => 1,
            'annoying'   => 1, 'difficult'  => 1, 'confusing'  => 1,
            'ridiculous' => 1, 'unacceptable' => 1, 'refund'   => 1,
            'cancel'     => 1, 'waste'      => 1, 'regret'     => 1,
            'never works'=> 1, 'not working'=> 1, 'doesn\'t work' => 1,
            'doesn\'t help'=> 1, 'no help'  => 1,
        );

        // ── Positive signals ─────────────────────────────────────────────────
        $positive = array(
            // Strong praise (weight 2)
            'amazing'    => 2, 'excellent'  => 2, 'outstanding'=> 2,
            'fantastic'  => 2, 'incredible' => 2, 'perfect'    => 2,
            'best ever'  => 2, 'absolutely love' => 2,
            // Moderate positive (weight 1)
            'great'      => 1, 'good'       => 1, 'love'       => 1,
            'awesome'    => 1, 'helpful'    => 1, 'useful'     => 1,
            'brilliant'  => 1, 'wonderful'  => 1, 'nice'       => 1,
            'easy'       => 1, 'works well' => 1, 'well done'  => 1,
            'thank you'  => 1, 'thanks'     => 1, 'appreciate' => 1,
            'recommend'  => 1, 'impressed'  => 1, 'happy'      => 1,
            'satisfied'  => 1, 'pleased'    => 1, 'clear'      => 1,
            'fast'       => 1, 'quick'      => 1, 'reliable'   => 1,
        );

        foreach ( $negative as $keyword => $weight ) {
            if ( false !== strpos( $clean, $keyword ) ) {
                $score -= $weight;
            }
        }

        foreach ( $positive as $keyword => $weight ) {
            if ( false !== strpos( $clean, $keyword ) ) {
                $score += $weight;
            }
        }

        if ( $score <= -2 ) {
            return 'negative';
        }
        if ( $score >= 2 ) {
            return 'positive';
        }
        return 'neutral';
    }

    /**
     * Return a display label + CSS class for a given sentiment value.
     *
     * @param  string $sentiment 'positive'|'neutral'|'negative'
     * @return array  { label string, class string }
     */
    public static function get_badge( $sentiment ) {
        $map = array(
            'positive' => array(
                'label' => __( 'Positive', 'replymind-ai-comment-responder' ),
                'class' => 'replymind-sentiment-positive',
            ),
            'negative' => array(
                'label' => __( 'Negative', 'replymind-ai-comment-responder' ),
                'class' => 'replymind-sentiment-negative',
            ),
            'neutral'  => array(
                'label' => __( 'Neutral', 'replymind-ai-comment-responder' ),
                'class' => 'replymind-sentiment-neutral',
            ),
        );

        return isset( $map[ $sentiment ] ) ? $map[ $sentiment ] : array( 'label' => '', 'class' => '' );
    }
}
