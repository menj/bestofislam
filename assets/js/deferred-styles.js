/**
 * Switches on the stylesheets the theme loads as media="print" so that they
 * do not block the first paint (functions.php, boi_defer_style_tag()).
 *
 * While they apply, the root carries boi-styles-loading, which listicle.css
 * uses to hold every transition, so the colours they set do not animate in.
 * The class goes once each sheet has loaded and two frames have painted.
 */
( function () {
	'use strict';

	var root = document.documentElement;
	var links = document.querySelectorAll( 'link[data-boi-defer]' );
	var waiting = links.length;

	if ( ! waiting ) {
		return;
	}

	function release() {
		requestAnimationFrame( function () {
			requestAnimationFrame( function () {
				root.classList.remove( 'boi-styles-loading' );
			} );
		} );
	}

	function done() {
		waiting -= 1;
		if ( 0 === waiting ) {
			release();
		}
	}

	root.classList.add( 'boi-styles-loading' );

	for ( var i = 0; i < links.length; i++ ) {
		var link = links[ i ];
		if ( link.sheet ) {
			done();
		} else {
			link.addEventListener( 'load', done );
			link.addEventListener( 'error', done );
		}
		link.media = 'all';
	}

	// A sheet that never reports back must not hold the transitions for good.
	setTimeout( function () {
		root.classList.remove( 'boi-styles-loading' );
	}, 3000 );
}() );
