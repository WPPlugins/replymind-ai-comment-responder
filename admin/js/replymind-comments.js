/**
 * ReplyMind — Comments list (edit-comments.php)
 * Powers the inline AI draft modal and the redirect-to-generate flow.
 *
 * Configuration is provided by wp_localize_script as window.replyMindComments:
 *   - mode         : 'suggestion' | 'auto'
 *   - submitNonce  : nonce for the replymind_submit_reply ajax action
 *   - i18n         : translatable UI strings
 */
(function ($) {
    'use strict';

    var data        = window.replyMindComments || {};
    var i18n        = data.i18n || {};
    var mode        = data.mode || 'suggestion';
    var submitNonce = data.submitNonce || '';

    function getDraftText($row) {
        var el = $row.find('.replymind-draft-data');
        return el.length ? (el.attr('data-replymind-draft') || '') : '';
    }

    function buildModal(commentId) {
        var $wrap   = $('<div/>', { id: 'replymind-modal-wrap' });
        var $modal  = $('<div/>', { id: 'replymind-modal' });
        var $h3     = $('<h3/>').text(i18n.editDraftHeader || 'Edit AI Draft Reply');
        var $ta     = $('<textarea/>', { id: 'replymind-modal-ta', rows: 6 });
        var $row    = $('<p/>', { 'class': 'replymind-modal-actions' });
        var $submit = $('<button/>', {
            id: 'replymind-modal-submit',
            'class': 'button button-primary',
            type: 'button',
            'data-id': commentId
        }).text(i18n.publishReply || 'Publish Reply');
        var $cancel = $('<button/>', {
            id: 'replymind-modal-cancel',
            'class': 'button',
            type: 'button'
        }).text(i18n.cancel || 'Cancel');
        var $msg    = $('<span/>', { id: 'replymind-modal-msg' });

        $row.append($submit).append(' ').append($cancel).append(' ').append($msg);
        $modal.append($h3).append($ta).append($row);
        $wrap.append($modal);

        return $wrap;
    }

    function openModal(commentId) {
        $('#replymind-modal-wrap').remove();

        var $wrap = buildModal(commentId);
        $('body').append($wrap);

        var ta = document.getElementById('replymind-modal-ta');
        ta.value = getDraftText($('#comment-' + commentId));
        ta.focus();

        $wrap.on('click', function (e) {
            if (e.target === this) {
                closeModal();
            }
        });

        $(document).on('keydown.replymind_modal', function (e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        $('#replymind-modal-cancel').on('click', closeModal);

        $('#replymind-modal-submit').on('click', function () {
            var text = ta.value.trim();

            if (!text) {
                $('#replymind-modal-msg').text(i18n.replyEmpty || 'Reply cannot be empty.');
                return;
            }

            var $btn = $(this);
            $btn.prop('disabled', true).text(i18n.publishing || 'Publishing…');
            $('#replymind-modal-msg').text('');

            $.post(window.ajaxurl, {
                action: 'replymind_submit_reply',
                comment_id: commentId,
                reply_text: text,
                nonce: submitNonce
            })
                .done(function (resp) {
                    if (resp && resp.success) {
                        closeModal();
                        var $statusCell = $('#comment-' + commentId).find('.column-replymind_status');
                        $statusCell.empty().append(
                            $('<span/>', { 'class': 'replymind-status replymind-status-generated' })
                                .text(i18n.published || 'Published')
                        );
                    } else {
                        var msg = (resp && resp.data && resp.data.message)
                            ? resp.data.message
                            : (i18n.failedToPublish || 'Failed to publish.');
                        $('#replymind-modal-msg').text(msg);
                        $btn.prop('disabled', false).text(i18n.publishReply || 'Publish Reply');
                    }
                })
                .fail(function () {
                    $('#replymind-modal-msg').text(i18n.requestFailed || 'Request failed. Try again.');
                    $btn.prop('disabled', false).text(i18n.publishReply || 'Publish Reply');
                });
        });
    }

    function closeModal() {
        $('#replymind-modal-wrap').remove();
        $(document).off('keydown.replymind_modal');
    }

    $(function () {
        $(document).on('click', '.replymind-edit-draft', function (e) {
            e.preventDefault();
            openModal($(this).data('comment-id'));
        });

        // Capture-phase: clicking native Reply in suggestion mode redirects
        // to the generate URL when no draft exists yet.
        var commentList = document.getElementById('the-comment-list');
        if (commentList) {
            commentList.addEventListener('click', function (e) {
                var link = e.target.closest('a.comment-reply-link');
                if (!link) {
                    return;
                }
                var $row   = $(link).closest('tr');
                var genUrl = $row.find('a[href*="replymind_generate_reply"]').attr('href');
                if (mode === 'suggestion' && genUrl) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    window.location.href = genUrl;
                }
            }, true);
        }

        // Auto-open the modal after a redirect back from a fresh generation.
        var urlParams = new URLSearchParams(window.location.search);
        var showDraft = urlParams.get('replymind_show_draft') === '1';
        var draftCid  = urlParams.get('comment_id');
        if (showDraft && draftCid) {
            openModal(draftCid);
        }
    });
})(jQuery);
