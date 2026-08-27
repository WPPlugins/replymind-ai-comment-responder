/**
 * ReplyMind — Reply Rules admin tab
 *
 * Fetches its config via window.replyMindRules (populated by
 * wp_localize_script from admin/tabs/class-tab-rules.php).
 */
(function ($) {
    'use strict';

    if ( typeof replyMindRules === 'undefined' ) {
        return;
    }

    var nonce        = String( replyMindRules.nonce || '' );
    var condHints    = replyMindRules.condHints    || {};
    var condLabels   = replyMindRules.condLabels   || {};
    var actionLabels = replyMindRules.actionLabels || {};
    var i18n         = replyMindRules.i18n         || {};

    // Rows are marked up with data-rule='{"id":...}' in JSON form. Read it
    // once on demand rather than re-parsing on every click.
    function ruleFromRow( $row ) {
        var attr = $row.attr( 'data-rule' );
        if ( ! attr ) { return null; }
        try {
            return JSON.parse( attr );
        } catch ( e ) {
            return null;
        }
    }

    function openModal( rule ) {
        $( '#rm-rule-id'         ).val( rule ? rule.id             : '' );
        $( '#rm-label'           ).val( rule ? rule.label          : '' );
        $( '#rm-condition-type'  ).val( rule ? rule.condition_type : 'always' ).trigger( 'change' );
        $( '#rm-condition-value' ).val( rule ? rule.condition_value : '' );
        $( '#rm-action'          ).val( rule ? rule.action         : 'skip' ).trigger( 'change' );
        $( '#rm-enabled'         ).prop( 'checked', ! rule || !! rule.enabled );

        if ( rule && rule.action === 'tone'   ) { $( '#rm-tone-select' ).val( rule.action_value ); }
        if ( rule && rule.action === 'prompt' ) { $( '#rm-prompt-text' ).val( rule.action_value ); }

        $( '#rm-rule-modal-title, #replymind-rule-modal h3' ).text(
            rule ? ( i18n.editRule || 'Edit Rule' ) : ( i18n.addRule || 'Add Rule' )
        );
        $( '#rm-modal-error' ).text( '' );
        $( '#replymind-rule-modal-wrap' ).addClass( 'open' );
        $( '#rm-label' ).trigger( 'focus' );
    }

    function closeModal() {
        $( '#replymind-rule-modal-wrap' ).removeClass( 'open' );
        $( document ).off( 'keydown.rm_modal' );
    }

    $( '#replymind-rule-modal-wrap' ).on( 'click', function ( e ) {
        if ( e.target === this ) { closeModal(); }
    } );
    $( document ).on( 'keydown.rm_modal', function ( e ) {
        if ( e.key === 'Escape' ) { closeModal(); }
    } );
    $( document ).on( 'click', '#rm-cancel-rule',    closeModal );
    $( document ).on( 'click', '#replymind-add-rule', function () { openModal( null ); } );

    // Condition type → show/hide value field + help text.
    $( document ).on( 'change', '#rm-condition-type', function () {
        var t = $( this ).val();
        var show = ( t !== 'always' );
        $( '#rm-condition-value-wrap' ).toggle( show );
        $( '#rm-condition-hint' ).text( condHints[ t ] || '' );
        $( '#rm-condition-value-label' ).text( condHints[ t ] ? ( i18n.valueLabel || 'Value' ) : '' );
    } );

    // Action → show/hide the corresponding action-value field.
    $( document ).on( 'change', '#rm-action', function () {
        var a = $( this ).val();
        $( '#rm-action-value-wrap' ).toggle( a === 'tone' || a === 'prompt' );
        $( '#rm-tone-wrap'   ).toggle( a === 'tone' );
        $( '#rm-prompt-wrap' ).toggle( a === 'prompt' );
    } );

    // Save rule.
    $( document ).on( 'click', '#rm-save-rule', function () {
        var action      = $( '#rm-action' ).val();
        var actionValue = '';
        if ( action === 'tone'   ) { actionValue = $( '#rm-tone-select' ).val(); }
        if ( action === 'prompt' ) { actionValue = String( $( '#rm-prompt-text' ).val() || '' ).trim(); }

        var rule = {
            id:              $( '#rm-rule-id' ).val() || ( 'rule_' + Date.now() ),
            enabled:         $( '#rm-enabled' ).is( ':checked' ) ? '1' : '',
            label:           String( $( '#rm-label' ).val() || '' ).trim(),
            condition_type:  $( '#rm-condition-type' ).val(),
            condition_value: String( $( '#rm-condition-value' ).val() || '' ).trim(),
            action:          action,
            action_value:    actionValue,
        };

        if ( ! rule.label ) {
            $( '#rm-modal-error' ).text( i18n.enterLabel || 'Please enter a label.' );
            return;
        }

        var $btn = $( this ).prop( 'disabled', true );
        $.post( ajaxurl, { action: 'replymind_pro_save_rule', nonce: nonce, rule: rule } )
            .done( function ( resp ) {
                $btn.prop( 'disabled', false );
                if ( ! resp.success ) {
                    $( '#rm-modal-error' ).text( ( resp.data && resp.data.message ) ? resp.data.message : ( i18n.saveFailed || 'Save failed.' ) );
                    return;
                }
                closeModal();
                rebuildTable( resp.data.rules );
            } )
            .fail( function () {
                $btn.prop( 'disabled', false );
                $( '#rm-modal-error' ).text( i18n.requestFailed || 'Request failed.' );
            } );
    } );

    // Edit / delete / toggle.
    $( document ).on( 'click', '.rm-edit-rule', function ( e ) {
        e.preventDefault();
        openModal( ruleFromRow( $( this ).closest( 'tr' ) ) );
    } );

    $( document ).on( 'click', '.rm-delete-rule', function ( e ) {
        e.preventDefault();
        if ( ! window.confirm( i18n.confirmDelete || 'Delete this rule? This cannot be undone.' ) ) { return; }
        var ruleId = $( this ).data( 'id' );
        $.post( ajaxurl, { action: 'replymind_pro_delete_rule', nonce: nonce, rule_id: ruleId }, function ( resp ) {
            if ( resp.success ) { rebuildTable( resp.data.rules ); }
        } );
    } );

    $( document ).on( 'click', '.rm-toggle-rule', function ( e ) {
        e.preventDefault();
        var ruleId = $( this ).data( 'id' );
        $.post( ajaxurl, { action: 'replymind_pro_toggle_rule', nonce: nonce, rule_id: ruleId }, function ( resp ) {
            if ( resp.success ) { rebuildTable( resp.data.rules ); }
        } );
    } );

    function escHtml( str ) {
        return $( '<span>' ).text( String( str == null ? '' : str ) ).html();
    }

    function buildConditionText( rule ) {
        var label = condLabels[ rule.condition_type ] || rule.condition_type;
        if ( rule.condition_type !== 'always' && rule.condition_value ) {
            label += ': <em>' + escHtml( rule.condition_value ) + '</em>';
        }
        return label;
    }

    function rebuildTable( rules ) {
        var $tbody = $( '#replymind-rules-tbody' );
        $tbody.empty();

        if ( ! rules || ! rules.length ) {
            $( '#replymind-rules-empty' ).show();
            $( '#replymind-rules-table' ).hide();
            return;
        }

        $( '#replymind-rules-empty' ).hide();
        $( '#replymind-rules-table' ).show();

        $.each( rules, function ( i, rule ) {
            var toggleClass = rule.enabled ? 'replymind-rule-toggle active' : 'replymind-rule-toggle';
            var condText    = buildConditionText( rule );
            var actionClass = 'replymind-tag-' + rule.action;
            var actionText  = actionLabels[ rule.action ] || rule.action;
            var actionDetail = '';
            if ( rule.action === 'tone'   && rule.action_value ) {
                actionDetail = ' <em>' + escHtml( rule.action_value ) + '</em>';
            }
            if ( rule.action === 'prompt' && rule.action_value ) {
                actionDetail = ' <em>' + escHtml( rule.action_value.substring( 0, 40 ) ) + ( rule.action_value.length > 40 ? '…' : '' ) + '</em>';
            }

            var $tr = $( '<tr></tr>' )
                .attr( 'data-id', rule.id )
                .attr( 'data-rule', JSON.stringify( rule ) );

            $tr.html(
                '<td class="col-order" title="' + escHtml( i18n.dragToReorder || 'Drag to reorder' ) + '">☰</td>' +
                '<td class="col-toggle"><a href="#" class="rm-toggle-rule ' + toggleClass + '" data-id="' + escHtml( rule.id ) + '"><span></span></a></td>' +
                '<td><strong>' + escHtml( rule.label ) + '</strong></td>' +
                '<td>' + condText + '</td>' +
                '<td class="col-action"><span class="' + actionClass + '">' + escHtml( actionText ) + '</span>' + actionDetail + '</td>' +
                '<td class="col-ops">' +
                    '<a href="#" class="rm-edit-rule button button-small rm-rule-edit-btn">' + escHtml( i18n.edit || 'Edit' ) + '</a>' +
                    '<a href="#" class="rm-delete-rule button button-small rm-rule-delete-btn" data-id="' + escHtml( rule.id ) + '">' + escHtml( i18n.deleteLbl || 'Delete' ) + '</a>' +
                '</td>'
            );
            $tbody.append( $tr );
        } );

        initSortable();
    }

    function initSortable() {
        if ( $.fn.sortable ) {
            $( '#replymind-rules-tbody' ).sortable( {
                handle: '.col-order',
                axis:   'y',
                stop:   function () {
                    var order = [];
                    $( '#replymind-rules-tbody tr' ).each( function () {
                        order.push( $( this ).attr( 'data-id' ) );
                    } );
                    $.post( ajaxurl, { action: 'replymind_pro_reorder_rules', nonce: nonce, order: order } );
                }
            } );
        }
    }

    $( function () {
        initSortable();
    } );
})( jQuery );
