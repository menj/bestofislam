/**
 * Readable search addresses.
 *
 * When a search form is sent, the browser goes straight to /search/term/ in
 * place of /?s=term. The theme makes no redirect of its own: redirects are
 * Rank Math's alone. The form's other fields (the kind and section filters)
 * ride along as query arguments; without this script the form still works
 * at /?s=term.
 */
( function () {
	'use strict';

	var cfg = window.boiSearchPermalinks;

	if ( ! cfg || ! cfg.home || ! cfg.base ) {
		return;
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;

		if ( ! form || 'FORM' !== form.nodeName || ( form.method && 'get' !== form.method.toLowerCase() ) ) {
			return;
		}

		var field = form.querySelector( 'input[name="s"]' );

		if ( ! field ) {
			return;
		}

		// Only forms that search this site.
		var action = form.getAttribute( 'action' ) || cfg.home;
		var target;

		try {
			target = new URL( action, window.location.href );
		} catch ( e ) {
			return;
		}

		if ( target.origin !== window.location.origin || 0 !== ( target.pathname + '/' ).indexOf( new URL( cfg.home ).pathname ) ) {
			return;
		}

		var term = field.value.trim();

		if ( '' === term ) {
			return;
		}

		var params = new URLSearchParams();

		new FormData( form ).forEach( function ( value, key ) {
			if ( 's' !== key && 'paged' !== key && 'string' === typeof value && '' !== value ) {
				params.append( key, value );
			}
		} );

		var url = cfg.home + cfg.base + '/' + encodeURIComponent( term ) + ( cfg.slash ? '/' : '' );
		var query = params.toString();

		event.preventDefault();
		window.location.assign( query ? url + '?' + query : url );
	} );
}() );
