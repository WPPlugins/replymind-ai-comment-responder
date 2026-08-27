/**
 * ReplyMind — Multi-Provider by Taxonomy (Category / Product Category / any
 * public custom taxonomy).
 *
 * Wires the add/remove/change row UI in the Settings tab. Config is provided
 * by wp_localize_script as window.replyMindCatProvider:
 *
 *   termOptions  : "<option>...</option>" html with all taxonomies grouped
 *                  into <optgroup> blocks. Each option value is
 *                  "{taxonomy}::{term_id}", e.g. "product_cat::42".
 *   openaiModels : { model_id: 'Label', ... }
 *   claudeModels : { model_id: 'Label', ... }
 *   geminiModels : { model_id: 'Label', ... }
 *   removeLabel  : localised "Remove" button text
 *
 * Data submitted to PHP: two hidden inputs per row —
 *   [taxonomy] : e.g. "product_cat"
 *   [term_id]  : e.g. "42"
 * The visible <select> holds a compound value for user convenience; the
 * hidden inputs are synced on every change.
 */
(function ($) {
    'use strict';

    if ( typeof replyMindCatProvider === 'undefined' ) {
        return;
    }

    var cfg          = replyMindCatProvider;
    var termOptions  = String( cfg.termOptions   || '' );
    var openaiModels = cfg.openaiModels || {};
    var claudeModels = cfg.claudeModels || {};
    var geminiModels = cfg.geminiModels || {};
    var removeLabel  = String( cfg.removeLabel || 'Remove' );

    var rowCount = document.querySelectorAll( '#rm-cat-providers .rm-cat-row' ).length;

    function escHtml( str ) {
        return $( '<span>' ).text( String( str == null ? '' : str ) ).html();
    }

    function buildModelOptions() {
        var out = '';
        $.each( openaiModels, function ( val, lbl ) {
            out += '<option value="' + escHtml( val ) + '" data-provider="openai">' + escHtml( lbl ) + '</option>';
        } );
        $.each( claudeModels, function ( val, lbl ) {
            out += '<option value="' + escHtml( val ) + '" data-provider="claude">' + escHtml( lbl ) + '</option>';
        } );
        $.each( geminiModels, function ( val, lbl ) {
            out += '<option value="' + escHtml( val ) + '" data-provider="gemini">' + escHtml( lbl ) + '</option>';
        } );
        return out;
    }

    function syncModels( $row ) {
        var provider = $row.find( '.rm-cat-provider' ).val();
        var $model   = $row.find( '.rm-cat-model' );
        $model.find( 'option' ).each( function () {
            var show = $( this ).data( 'provider' ) === provider;
            $( this ).toggle( show ).prop( 'disabled', ! show );
        } );
        if ( $model.find( 'option:selected' ).data( 'provider' ) !== provider ) {
            $model.find( 'option[data-provider="' + provider + '"]:not(:disabled)' ).first().prop( 'selected', true );
        }
    }

    // Split the compound "taxonomy::term_id" value from the visible select
    // and mirror it into the two hidden inputs the server-side sanitizer
    // reads.
    function syncTermInputs( $row ) {
        var compound = String( $row.find( '.rm-cat-term' ).val() || '' );
        var taxonomy = '';
        var termId   = '';
        var sep      = compound.indexOf( '::' );
        if ( sep !== -1 ) {
            taxonomy = compound.substring( 0, sep );
            termId   = compound.substring( sep + 2 );
        }
        $row.find( '.rm-cat-taxonomy-input' ).val( taxonomy );
        $row.find( '.rm-cat-term-input'     ).val( termId );
    }

    $( document ).on( 'change', '.rm-cat-provider', function () {
        syncModels( $( this ).closest( '.rm-cat-row' ) );
    } );

    $( document ).on( 'change', '.rm-cat-term', function () {
        syncTermInputs( $( this ).closest( '.rm-cat-row' ) );
    } );

    $( document ).on( 'click', '.rm-cat-remove', function () {
        $( this ).closest( '.rm-cat-row' ).remove();
    } );

    $( document ).on( 'click', '#rm-add-cat-provider', function () {
        var idx       = rowCount++;
        var modelOpts = buildModelOptions();
        var $row = $(
            '<div class="rm-cat-row">' +
                '<select class="rm-cat-term" data-index="' + idx + '">' + termOptions + '</select>' +
                '<input type="hidden" name="replymind_pro_settings[category_providers][' + idx + '][taxonomy]" class="rm-cat-taxonomy-input" value="" />' +
                '<input type="hidden" name="replymind_pro_settings[category_providers][' + idx + '][term_id]" class="rm-cat-term-input" value="" />' +
                '<select name="replymind_pro_settings[category_providers][' + idx + '][provider]" class="rm-cat-provider">' +
                    '<option value="openai">OpenAI</option>' +
                    '<option value="claude">Claude</option>' +
                    '<option value="gemini">Gemini</option>' +
                '</select>' +
                '<select name="replymind_pro_settings[category_providers][' + idx + '][model]" class="rm-cat-model">' + modelOpts + '</select>' +
                '<button type="button" class="button rm-cat-remove">' + escHtml( removeLabel ) + '</button>' +
            '</div>'
        );
        $( '#rm-cat-providers' ).append( $row );
        syncModels( $row );
        syncTermInputs( $row );
    } );

    // Initial pass — sync provider→model visibility and (for legacy rows
    // where hidden inputs may already hold values from server-side render)
    // ensure they match the visible select.
    $( function () {
        $( '#rm-cat-providers .rm-cat-row' ).each( function () {
            syncModels( $( this ) );
            syncTermInputs( $( this ) );
        } );
    } );
})( jQuery );
