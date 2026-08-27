/**
 * ReplyMind — Instant tab switcher (no page reload)
 *
 * The Settings page renders all 5 tabs' content on initial load. This
 * script swaps which pane is visible on click. No navigation happens,
 * so there is no way for the click to be "swallowed" — the tab is toggled
 * synchronously as soon as the browser dispatches the click.
 *
 * The URL is updated via history.pushState so bookmarks, browser back/
 * forward, and refreshes still all work correctly. The popstate handler
 * re-syncs the visible pane on browser navigation.
 */
( function () {
    'use strict';

    var TAB_ATTR = 'data-replymind-tab';

    function currentTabFromUrl() {
        var m = window.location.search.match( /[?&]tab=([a-z]+)/ );
        return ( m && m[ 1 ] ) ? m[ 1 ] : 'settings';
    }

    function activate( slug, updateHistory ) {
        var tabs = document.querySelectorAll( '.replymind-tab-wrapper .nav-tab' );
        var found = false;
        for ( var i = 0; i < tabs.length; i++ ) {
            var isThis = tabs[ i ].getAttribute( TAB_ATTR ) === slug;
            if ( isThis ) { found = true; }
            tabs[ i ].classList.toggle( 'nav-tab-active', isThis );
            tabs[ i ].setAttribute( 'aria-selected', isThis ? 'true' : 'false' );
        }
        if ( ! found ) { return; }

        var panes = document.querySelectorAll( '.replymind-tab-pane' );
        for ( var j = 0; j < panes.length; j++ ) {
            var paneId = panes[ j ].id || '';
            var paneSlug = paneId.replace( 'replymind-pane-', '' );
            panes[ j ].classList.toggle( 'is-active', paneSlug === slug );
        }

        // Update the URL without a page reload. Preserves other query params.
        if ( updateHistory && window.history && typeof window.history.pushState === 'function' ) {
            try {
                var url = new URL( window.location.href );
                url.searchParams.set( 'tab', slug );
                // Strip any transient one-shot query args (?replymind_show_draft,
                // ?replymind_filter, etc.) that no longer apply after a swap.
                var stale = [ 'replymind_show_draft', 'replymind_filter' ];
                for ( var k = 0; k < stale.length; k++ ) {
                    url.searchParams.delete( stale[ k ] );
                }
                window.history.pushState( { rmTab: slug }, '', url.toString() );
            } catch ( err ) {
                // Older browsers without URL constructor — silently skip.
            }
        }

        // Fire a custom event so tab-specific JS (analytics, rules, etc.)
        // can lazily initialise or refresh state when its pane becomes
        // visible for the first time.
        try {
            document.dispatchEvent( new CustomEvent( 'replymind:tab-shown', { detail: { tab: slug } } ) );
        } catch ( err ) {}
        // Intentionally do NOT scroll. Preserving the user's scroll position
        // matches WP admin's tab UX and avoids jarring page jumps when the
        // active tab has a long body (e.g., Settings → Advanced Settings).
    }

    function handleTabPress( e ) {
        var el = e.target;
        while ( el && el !== document ) {
            if ( el.classList && el.classList.contains( 'nav-tab' )
                 && el.closest && el.closest( '.replymind-tab-wrapper' ) ) {
                break;
            }
            el = el.parentNode;
        }
        if ( ! el || el === document ) { return; }

        // Respect modifier clicks (open-in-new-tab, etc.) — let the browser
        // handle those as normal navigations to the tab-specific URL.
        if ( e.ctrlKey || e.metaKey || e.shiftKey || ( e.button && e.button !== 0 ) ) {
            return;
        }

        var slug = el.getAttribute( TAB_ATTR );
        if ( ! slug ) { return; }

        e.preventDefault();
        e.stopPropagation();
        if ( typeof e.stopImmediatePropagation === 'function' ) {
            e.stopImmediatePropagation();
        }

        activate( slug, true );
    }

    // Capture phase so we run before any other click / mousedown handler.
    document.addEventListener( 'mousedown', handleTabPress, true );
    document.addEventListener( 'click',     handleTabPress, true );

    // Keyboard: Enter / Space on a focused tab activates it.
    document.addEventListener( 'keydown', function ( e ) {
        if ( e.key !== 'Enter' && e.key !== ' ' && e.keyCode !== 13 && e.keyCode !== 32 ) {
            return;
        }
        var el = e.target;
        if ( ! el || ! el.classList || ! el.classList.contains( 'nav-tab' )
             || ! el.closest || ! el.closest( '.replymind-tab-wrapper' ) ) {
            return;
        }
        var slug = el.getAttribute( TAB_ATTR );
        if ( ! slug ) { return; }
        e.preventDefault();
        activate( slug, true );
    }, true );

    // Browser back / forward buttons — sync the visible pane to the URL.
    window.addEventListener( 'popstate', function () {
        activate( currentTabFromUrl(), false );
    } );
} )();
