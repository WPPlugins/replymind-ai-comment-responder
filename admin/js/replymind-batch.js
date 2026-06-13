/**
 * ReplyMind — Batch Process tab
 * Two AJAX-driven loops: generate AI replies, and bulk-publish pending drafts.
 *
 * Configuration is provided by wp_localize_script as window.replyMindBatch:
 *   - nonce          : nonce for the replymind_batch_* ajax actions
 *   - isSuggestion   : 1 if suggestion mode (publish section enabled), 0 otherwise
 *   - draftFilterUrl : URL to the comments list filtered to drafts
 *   - commentsUrl    : URL to the comments list
 *   - i18n           : translatable UI strings
 */
(function ($) {
    'use strict';

    var data           = window.replyMindBatch || {};
    var i18n           = data.i18n || {};
    var nonce          = data.nonce || '';
    var isSuggestion   = !!parseInt(data.isSuggestion, 10);
    var draftFilterUrl = data.draftFilterUrl || '';
    var commentsUrl    = data.commentsUrl || '';

    // Generate-replies state.
    var totalCount   = 0;
    var doneCount    = 0;
    var errCount     = 0;
    var batchRunning = false;

    // Publish-drafts state.
    var draftsTotal    = 0;
    var draftsDone     = 0;
    var draftsErr      = 0;
    var publishRunning = false;

    function fetchCounts() {
        $.post(window.ajaxurl, {
            action: 'replymind_batch_count',
            nonce: nonce
        }, function (resp) {
            if (resp && resp.success) {
                totalCount = parseInt(resp.data.total, 10) || 0;

                if (totalCount > 0) {
                    $('#replymind-total-count').text(totalCount);
                    $('#replymind-start-batch').prop('disabled', false);
                } else {
                    $('#replymind-total-count').text(i18n.noneToProcess || '0 — nothing to process.');
                }

                if (isSuggestion) {
                    draftsTotal = parseInt(resp.data.drafts, 10) || 0;
                    if (draftsTotal > 0) {
                        $('#replymind-drafts-count').text(draftsTotal);
                        $('#replymind-start-publish').prop('disabled', false);
                    } else {
                        $('#replymind-drafts-count').text(i18n.noDraftsPending || '0 — no drafts pending.');
                    }
                }
            } else {
                $('#replymind-total-count').text(i18n.errorLoadingCount || 'Error loading count.');
                if (isSuggestion) {
                    $('#replymind-drafts-count').text(i18n.errorLoadingCount || 'Error loading count.');
                }
            }
        });
    }

    // ----- Generate loop -------------------------------------------------

    function startBatch() {
        if (batchRunning || totalCount === 0) {
            return;
        }
        batchRunning = true;
        doneCount    = 0;
        errCount     = 0;
        $('#replymind-start-batch').prop('disabled', true);
        $('#replymind-stop-batch').show();
        $('#replymind-batch-progress').show();
        $('#replymind-batch-done').hide();
        updateBar(0);
        runBatch();
    }

    function stopBatch() {
        batchRunning = false;
        $('#replymind-stop-batch').hide();
        $('#replymind-start-batch').prop('disabled', false);
        $('#replymind-progress-text').text(i18n.stoppedGenerate || 'Stopped.');
    }

    function runBatch() {
        if (!batchRunning) {
            return;
        }
        $.post(window.ajaxurl, {
            action: 'replymind_batch_process',
            nonce: nonce
        }, function (resp) {
            if (!batchRunning) {
                return;
            }
            if (!resp || !resp.success) {
                batchRunning = false;
                $('#replymind-stop-batch').hide();
                $('#replymind-start-batch').prop('disabled', false);
                var errMsg = (resp && resp.data && resp.data.message)
                    ? resp.data.message
                    : (i18n.unknownError || 'Unknown error.');
                $('#replymind-progress-text').text((i18n.errorPrefix || 'Error: ') + errMsg);
                return;
            }
            doneCount += parseInt(resp.data.processed, 10) || 0;
            errCount  += parseInt(resp.data.errors, 10) || 0;
            updateBar(doneCount + errCount);

            if (parseInt(resp.data.remaining, 10) > 0) {
                window.setTimeout(runBatch, 400);
                return;
            }

            batchRunning = false;
            $('#replymind-stop-batch').hide();
            $('#replymind-start-batch').prop('disabled', false);
            updateBar(totalCount);

            renderBatchDone();
        }).fail(function () {
            if (!batchRunning) {
                return;
            }
            batchRunning = false;
            $('#replymind-stop-batch').hide();
            $('#replymind-start-batch').prop('disabled', false);
            $('#replymind-progress-text').text(i18n.requestFailed || 'Request failed.');
        });
    }

    function renderBatchDone() {
        var summary = doneCount + ' ' + (i18n.repliesGenerated || 'replies generated');
        if (errCount > 0) {
            summary += ', ' + errCount + ' ' + (i18n.errors || 'errors');
        }
        summary += '. ';

        var $link = $('<a/>');
        if (isSuggestion) {
            $link.attr('href', draftFilterUrl).text(i18n.viewDrafts || 'View comments with AI drafts');
            draftsTotal += doneCount;
            $('#replymind-drafts-count').text(draftsTotal);
            if (draftsTotal > 0) {
                $('#replymind-start-publish').prop('disabled', false);
            }
        } else {
            $link.attr('href', commentsUrl).text(i18n.viewComments || 'View comments');
        }

        var $notice = $('<div/>', { 'class': 'notice notice-success inline' })
            .append($('<p/>').text(summary).append($link));

        $('#replymind-batch-done').empty().append($notice).show();
    }

    function updateBar(done) {
        var pct = totalCount > 0 ? Math.min(100, Math.round((done / totalCount) * 100)) : 0;
        $('#replymind-progress-fill').css('width', pct + '%');
        $('#replymind-progress-text').text(
            (i18n.processing || 'Processing') + ' ' + done + ' / ' + totalCount + ' (' + pct + '%)'
        );
    }

    // ----- Publish loop (suggestion mode only) ---------------------------

    function startPublish() {
        if (publishRunning || draftsTotal === 0) {
            return;
        }
        publishRunning = true;
        draftsDone     = 0;
        draftsErr      = 0;
        $('#replymind-start-publish').prop('disabled', true);
        $('#replymind-stop-publish').show();
        $('#replymind-publish-progress').show();
        $('#replymind-publish-done').hide();
        updatePublishBar(0);
        runPublish();
    }

    function stopPublish() {
        publishRunning = false;
        $('#replymind-stop-publish').hide();
        $('#replymind-start-publish').prop('disabled', false);
        $('#replymind-publish-text').text(i18n.stoppedPublish || 'Stopped.');
    }

    function runPublish() {
        if (!publishRunning) {
            return;
        }
        $.post(window.ajaxurl, {
            action: 'replymind_batch_publish',
            nonce: nonce
        }, function (resp) {
            if (!publishRunning) {
                return;
            }
            if (!resp || !resp.success) {
                publishRunning = false;
                $('#replymind-stop-publish').hide();
                $('#replymind-start-publish').prop('disabled', false);
                var errMsg = (resp && resp.data && resp.data.message)
                    ? resp.data.message
                    : (i18n.unknownError || 'Unknown error.');
                $('#replymind-publish-text').text((i18n.errorPrefix || 'Error: ') + errMsg);
                return;
            }
            draftsDone += parseInt(resp.data.published, 10) || 0;
            draftsErr  += parseInt(resp.data.errors, 10) || 0;
            updatePublishBar(draftsDone + draftsErr);

            if (parseInt(resp.data.remaining, 10) > 0) {
                window.setTimeout(runPublish, 300);
                return;
            }

            publishRunning = false;
            $('#replymind-stop-publish').hide();
            $('#replymind-start-publish').prop('disabled', true);
            updatePublishBar(draftsTotal);
            $('#replymind-drafts-count').text('0 — ' + (i18n.allPublished || 'all published.'));

            renderPublishDone();
        }).fail(function () {
            if (!publishRunning) {
                return;
            }
            publishRunning = false;
            $('#replymind-stop-publish').hide();
            $('#replymind-start-publish').prop('disabled', false);
            $('#replymind-publish-text').text(i18n.requestFailed || 'Request failed.');
        });
    }

    function renderPublishDone() {
        var summary = draftsDone + ' ' + (i18n.repliesPublished || 'replies published');
        if (draftsErr > 0) {
            summary += ', ' + draftsErr + ' ' + (i18n.errors || 'errors');
        }
        summary += '. ';

        var $link   = $('<a/>').attr('href', commentsUrl).text(i18n.viewComments || 'View comments');
        var $notice = $('<div/>', { 'class': 'notice notice-success inline' })
            .append($('<p/>').text(summary).append($link));

        $('#replymind-publish-done').empty().append($notice).show();
    }

    function updatePublishBar(done) {
        var pct = draftsTotal > 0 ? Math.min(100, Math.round((done / draftsTotal) * 100)) : 0;
        $('#replymind-publish-fill').css('width', pct + '%');
        $('#replymind-publish-text').text(
            (i18n.publishing || 'Publishing') + ' ' + done + ' / ' + draftsTotal + ' (' + pct + '%)'
        );
    }

    $(function () {
        // The batch tab markup is only present on its tab. Bail otherwise.
        if (!$('#replymind-start-batch').length) {
            return;
        }

        fetchCounts();

        $('#replymind-start-batch').on('click', startBatch);
        $('#replymind-stop-batch').on('click', stopBatch);

        if (isSuggestion) {
            $('#replymind-start-publish').on('click', startPublish);
            $('#replymind-stop-publish').on('click', stopPublish);
        }
    });
})(jQuery);
