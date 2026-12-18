/**
 * Product Display store templates: viewport width for the full-width
 * break-out (100vw includes the scrollbar, clientWidth does not).
 */
( function () {
	'use strict';

	var root = document.documentElement;
	var set  = function () {
		root.style.setProperty( '--pd-st-vw', root.clientWidth + 'px' );
	};

	set();
	window.addEventListener( 'resize', set );
	document.addEventListener( 'DOMContentLoaded', set );
}() );

/**
 * Product Display store templates: small-screen sidebar.
 *
 * The filter sidebar is a <details> element, open by default so it works
 * without JavaScript. On small screens it starts collapsed.
 */
( function () {
	'use strict';

	var query = window.matchMedia ? window.matchMedia( '(max-width: 991px)' ) : null;
	if ( ! query || ! query.matches ) {
		return;
	}

	var run = function () {
		var toggles = document.querySelectorAll( '.pd-st-sidebar__toggle[open]' );
		for ( var i = 0; i < toggles.length; i++ ) {
			toggles[ i ].removeAttribute( 'open' );
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
}() );
