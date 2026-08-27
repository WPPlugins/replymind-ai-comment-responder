/**
 * ReplyMind — First-run guided tour
 *
 * Uses WordPress core's Pointers API (wp-pointer) to walk a new user through
 * the key parts of the Settings page. Reads config from wp_localize_script
 * as window.replyMindOnboarding:
 *
 *   dismissUrl : URL to hit when the tour ends (server marks user dismissed)
 *   i18n       : { next, back, done, skip, tourStart }
 *   steps      : [ { selector, title, body, edge, align } ... ]
 *
 * Each step's `selector` must resolve to an element on the current page.
 * Steps that don't match on the current URL are skipped silently — that
 * makes it safe to add cross-tab steps in the future without runtime errors.
 */
(function ( $ ) {
    'use strict';

    if ( typeof replyMindOnboarding === 'undefined' ) {
        return;
    }

    var cfg    = replyMindOnboarding;
    var steps  = Array.isArray( cfg.steps ) ? cfg.steps : [];
    var i18n   = cfg.i18n  || {};
    var idx    = 0;

    function closeAll() {
        // Properly close AND destroy every wp-pointer instance. Just removing
        // the .wp-pointer div leaves internal widget data on the anchor
        // element, plus window resize/scroll handlers, which can leave the
        // anchor in a state where the next click hits phantom pointer geometry
        // and gets swallowed. `close` then `destroy` on each instance walks
        // the widget lifecycle properly.
        $( '.wp-pointer' ).each( function () {
            try {
                $( this ).pointer( 'close' ).pointer( 'destroy' );
            } catch ( err ) {
                // Widget already destroyed / not present — ignore.
            }
        } ).remove();

        // Belt-and-suspenders: strip any pointer widget data left on the
        // anchor targets themselves. Without this, jQuery UI holds a
        // reference that can re-render an overlay on the next window resize.
        steps.forEach( function ( s ) {
            try {
                $( s.selector ).removeData( 'wp-pointer' );
            } catch ( err ) {}
        } );
    }

    function finish() {
        closeAll();
        if ( cfg.dismissUrl ) {
            window.location.href = cfg.dismissUrl;
        }
    }

    function showStep( i ) {
        idx = i;
        if ( i >= steps.length ) {
            finish();
            return;
        }

        var step = steps[ i ];
        var $target = $( step.selector );

        // If this step's target is not on the current page, skip forward
        // rather than erroring out.
        if ( ! $target.length ) {
            showStep( i + 1 );
            return;
        }

        // Ensure the target is scrolled into view so the pointer is visible.
        try {
            $target[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'center' } );
        } catch ( e ) {
            // Older browsers: ignore.
        }

        closeAll();

        $target.pointer( {
            content:      '<h3>' + escHtml( step.title ) + '</h3><p>' + escHtml( step.body ) + '</p>',
            pointerClass: 'wp-pointer replymind-pointer',
            position:     {
                edge:  step.edge  || 'left',
                align: step.align || 'center'
            },
            buttons: function ( event, t ) {
                var $wrap = $( '<div class="replymind-pointer-buttons"></div>' );

                if ( i > 0 ) {
                    $( '<a class="button" href="#"></a>' )
                        .text( i18n.back || 'Back' )
                        .on( 'click', function ( e ) {
                            e.preventDefault();
                            showStep( i - 1 );
                        } )
                        .appendTo( $wrap );
                }

                $( '<a class="button" href="#"></a>' )
                    .text( i18n.skip || 'Skip tour' )
                    .on( 'click', function ( e ) {
                        e.preventDefault();
                        finish();
                    } )
                    .appendTo( $wrap );

                var isLast = ( i === steps.length - 1 );
                $( '<a class="button button-primary" href="#"></a>' )
                    .text( isLast ? ( i18n.done || 'Done' ) : ( i18n.next || 'Next' ) )
                    .on( 'click', function ( e ) {
                        e.preventDefault();
                        if ( isLast ) {
                            finish();
                        } else {
                            showStep( i + 1 );
                        }
                    } )
                    .appendTo( $wrap );

                return $wrap;
            },
            close: function () { /* no-op — dismissal is via the buttons */ }
        } ).pointer( 'open' );
    }

    function escHtml( str ) {
        return $( '<span>' ).text( String( str == null ? '' : str ) ).html();
    }

    // The banner's "Take the tour" button is the sole trigger. The tour
    // never opens uninvited; that would be annoying.
    $( document ).on( 'click', '#replymind-start-tour', function ( e ) {
        e.preventDefault();
        showStep( 0 );
    } );
})( jQuery );
