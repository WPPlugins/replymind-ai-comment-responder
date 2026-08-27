<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ReplyMind Pro — Email Approval Workflow (Feature 3)
 *
 * When email_approval_enabled is true and mode is "suggestion":
 *   1. After an AI draft is generated, a tokenised approval email is sent
 *      to the post author (or fallback recipient).
 *   2. The email contains one-click Approve and Reject links that work
 *      without the recipient being logged in.
 *   3. Approving posts the reply as a comment child and redirects to the post.
 *   4. Rejecting discards the draft.
 *
 * Tokens are stored as WordPress transients with a 48-hour TTL.
 */
class ReplyMind_EmailApproval {

    const TRANSIENT_PREFIX = 'replymind_appr_';
    const TOKEN_EXPIRY     = 172800; // 48 hours in seconds

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    public function run() {
        add_action( 'init', array( $this, 'handle_token_action' ) );
    }

    // -------------------------------------------------------------------------
    // Send approval email (called after draft is saved)
    // -------------------------------------------------------------------------

    /**
     * Generate a token, save it, and email the recipient with approve/reject links.
     *
     * @param WP_Comment $comment
     * @param string     $reply_text
     * @param int        $post_author_id  WP user ID of the post author (0 = unknown).
     */
    public static function send_approval_email( $comment, $reply_text, $post_author_id ) {
        $token = wp_generate_password( 40, false );

        set_transient(
            self::TRANSIENT_PREFIX . $token,
            array(
                'comment_id' => (int) $comment->comment_ID,
                'reply_text' => $reply_text,
                'post_id'    => (int) $comment->comment_post_ID,
            ),
            self::TOKEN_EXPIRY
        );

        $recipient = self::resolve_recipient( $post_author_id );

        $approve_url = add_query_arg( 'replymind_approve', $token, home_url( '/' ) );
        $reject_url  = add_query_arg( 'replymind_reject',  $token, home_url( '/' ) );

        $post            = get_post( (int) $comment->comment_post_ID );
        $post_title      = $post ? get_the_title( $post ) : __( '(unknown post)', 'replymind-ai-comment-responder' );
        $post_url        = $post ? (string) get_permalink( $post->ID ) : '';
        $comment_excerpt = wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 25, '...' );
        $site_name       = get_bloginfo( 'name' );

        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%s] AI Reply Ready — Approve or Reject', 'replymind-ai-comment-responder' ),
            $site_name
        );

        $body    = self::build_email_html(
            $site_name,
            $post_title,
            $post_url,
            $comment->comment_author,
            $comment_excerpt,
            $reply_text,
            $approve_url,
            $reject_url
        );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );

        wp_mail( $recipient, $subject, $body, $headers );
    }

    // -------------------------------------------------------------------------
    // Handle token links (runs on every page load via init hook)
    // -------------------------------------------------------------------------

    public function handle_token_action() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $approve = isset( $_GET['replymind_approve'] ) ? sanitize_key( wp_unslash( $_GET['replymind_approve'] ) ) : '';
        $reject  = isset( $_GET['replymind_reject'] )  ? sanitize_key( wp_unslash( $_GET['replymind_reject'] ) )  : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( '' !== $approve ) {
            $this->process_approve( $approve );
        } elseif ( '' !== $reject ) {
            $this->process_reject( $reject );
        }
    }

    // -------------------------------------------------------------------------
    // Approve
    // -------------------------------------------------------------------------

    private function process_approve( $token ) {
        $data = get_transient( self::TRANSIENT_PREFIX . $token );

        if ( ! $data || empty( $data['comment_id'] ) ) {
            wp_die(
                '<p style="font-family:sans-serif;">' . esc_html__( 'This approval link has expired or is no longer valid. Please generate a new AI reply from the WordPress Comments screen.', 'replymind-ai-comment-responder' ) . '</p>',
                esc_html__( 'Link Expired', 'replymind-ai-comment-responder' ),
                array( 'response' => 410 )
            );
        }

        $comment_id = (int) $data['comment_id'];
        $reply_text = $data['reply_text'];
        $comment    = get_comment( $comment_id );

        if ( ! $comment || in_array( $comment->comment_approved, array( 'spam', 'trash' ), true ) ) {
            delete_transient( self::TRANSIENT_PREFIX . $token );
            wp_die(
                '<p style="font-family:sans-serif;">' . esc_html__( 'The original comment is no longer available (it may have been deleted or marked as spam).', 'replymind-ai-comment-responder' ) . '</p>',
                esc_html__( 'Comment Unavailable', 'replymind-ai-comment-responder' ),
                array( 'response' => 410 )
            );
        }

        $result = ReplyMind_Utils::post_reply( $comment, $reply_text );
        delete_transient( self::TRANSIENT_PREFIX . $token );
        delete_comment_meta( $comment_id, '_replymind_pending_reply' );

        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ) );
        }

        $redirect = get_permalink( (int) $comment->comment_post_ID );
        $redirect = $redirect ? $redirect . '#comment-' . $comment_id : home_url( '/' );
        wp_safe_redirect( $redirect );
        exit;
    }

    // -------------------------------------------------------------------------
    // Reject
    // -------------------------------------------------------------------------

    private function process_reject( $token ) {
        $data = get_transient( self::TRANSIENT_PREFIX . $token );

        if ( $data && ! empty( $data['comment_id'] ) ) {
            $comment_id = (int) $data['comment_id'];
            delete_comment_meta( $comment_id, '_replymind_pending_reply' );
            update_comment_meta( $comment_id, '_replymind_processed', '1' );
        }

        delete_transient( self::TRANSIENT_PREFIX . $token );

        wp_die(
            '<p style="font-family:sans-serif;">' . esc_html__( 'The AI-generated reply has been rejected and discarded. No reply was posted.', 'replymind-ai-comment-responder' ) . '</p>',
            esc_html__( 'Reply Rejected', 'replymind-ai-comment-responder' ),
            array( 'response' => 200 )
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private static function resolve_recipient( $post_author_id ) {
        $pro_settings = ReplyMind_Utils::get_pro_settings();

        if ( $post_author_id > 0 ) {
            $author = get_userdata( $post_author_id );
            if ( $author && ! empty( $author->user_email ) ) {
                return $author->user_email;
            }
        }

        if ( ! empty( $pro_settings['email_approval_recipient'] ) ) {
            return sanitize_email( $pro_settings['email_approval_recipient'] );
        }

        return (string) get_option( 'admin_email' );
    }

    // -------------------------------------------------------------------------
    // HTML email template
    // -------------------------------------------------------------------------

    private static function build_email_html(
        $site_name,
        $post_title,
        $post_url,
        $commenter,
        $comment_excerpt,
        $reply_text,
        $approve_url,
        $reject_url
    ) {
        $btn_base    = 'text-decoration:none;padding:12px 28px;border-radius:4px;font-size:14px;font-weight:600;display:inline-block;';
        $btn_approve = $btn_base . 'background:#00a32a;color:#ffffff;';
        $btn_reject  = $btn_base . 'background:#d63638;color:#ffffff;';

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
</head>
<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f0f1;padding:32px 16px;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:6px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08);">

        <!-- Header -->
        <tr>
          <td style="background:#2271b1;padding:24px 32px;">
            <p style="margin:0;font-size:20px;font-weight:700;color:#ffffff;">
              <?php echo esc_html( $site_name ); ?> &mdash; ReplyMind Pro
            </p>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:32px;">

            <p style="margin:0 0 20px;font-size:15px;color:#1d2327;line-height:1.5;">
              <?php esc_html_e( 'An AI reply has been generated for a comment on your site. Please review it and choose whether to publish or discard it.', 'replymind-ai-comment-responder' ); ?>
            </p>

            <!-- Original comment -->
            <p style="margin:0 0 8px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#646970;">
              <?php
              printf(
                  /* translators: %s: commenter name */
                  esc_html__( 'Original comment by %s', 'replymind-ai-comment-responder' ),
                  esc_html( $commenter )
              );
              ?>
              <?php if ( $post_url ) : ?>
                &nbsp;&mdash;&nbsp;<a href="<?php echo esc_url( $post_url ); ?>" style="color:#2271b1;text-decoration:none;"><?php echo esc_html( $post_title ); ?></a>
              <?php else : ?>
                &nbsp;&mdash;&nbsp;<?php echo esc_html( $post_title ); ?>
              <?php endif; ?>
            </p>
            <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
              <tr>
                <td style="background:#f6f7f7;border-left:4px solid #c3c4c7;padding:14px 16px;border-radius:0 3px 3px 0;font-size:14px;color:#3c434a;font-style:italic;line-height:1.6;">
                  <?php echo esc_html( $comment_excerpt ); ?>
                </td>
              </tr>
            </table>

            <!-- AI reply -->
            <p style="margin:0 0 8px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#1f7a1f;">
              <?php esc_html_e( 'AI-Generated Reply', 'replymind-ai-comment-responder' ); ?>
            </p>
            <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
              <tr>
                <td style="background:#eaf6e9;border-left:4px solid #00a32a;padding:14px 16px;border-radius:0 3px 3px 0;font-size:14px;color:#1d2327;line-height:1.6;">
                  <?php echo nl2br( esc_html( $reply_text ) ); ?>
                </td>
              </tr>
            </table>

            <!-- CTA buttons -->
            <table cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
              <tr>
                <td>
                  <a href="<?php echo esc_url( $approve_url ); ?>" style="<?php echo esc_attr( $btn_approve ); ?>">
                    &#10003;&nbsp;<?php esc_html_e( 'Approve &amp; Publish', 'replymind-ai-comment-responder' ); ?>
                  </a>
                </td>
                <td style="padding-left:12px;">
                  <a href="<?php echo esc_url( $reject_url ); ?>" style="<?php echo esc_attr( $btn_reject ); ?>">
                    &#10007;&nbsp;<?php esc_html_e( 'Reject', 'replymind-ai-comment-responder' ); ?>
                  </a>
                </td>
              </tr>
            </table>

            <p style="margin:0;font-size:12px;color:#646970;line-height:1.5;">
              <?php esc_html_e( 'These links expire in 48 hours. You can also review and publish drafts from the WordPress Comments screen.', 'replymind-ai-comment-responder' ); ?>
            </p>

          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background:#f6f7f7;padding:14px 32px;border-top:1px solid #f0f0f1;">
            <p style="margin:0;font-size:11px;color:#9ca3af;">
              <?php
              printf(
                  /* translators: %s: site name */
                  esc_html__( 'Automated notification from ReplyMind Pro on %s.', 'replymind-ai-comment-responder' ),
                  esc_html( $site_name )
              );
              ?>
            </p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
        <?php
        return ob_get_clean();
    }
}
