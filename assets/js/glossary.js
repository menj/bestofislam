/**
 * Glossary: find a term as you type, and filter a letter page by kind.
 *
 * Without this script every letter page still lists all its entries and the
 * letters are ordinary links, so nothing here is needed to read an entry.
 */
( function () {
	'use strict';

	var bar = document.querySelector( '.boi-gbar' );
	if ( ! bar ) {
		return;
	}

	/* Combining marks, and the apostrophes and hyphens that spellings vary in. */
	var chars = function ( codes ) {
		return codes.map( function ( c ) {
			return String.fromCharCode( c );
		} ).join( '' );
	};
	var MARKS = new RegExp( '[' + chars( [ 768 ] ) + '-' + chars( [ 879 ] ) + ']', 'g' );
	var QUOTES = new RegExp( '[' + chars( [ 8217, 8216, 703, 702, 39, 96 ] ) + '\\-]', 'g' );

	var norm = function ( s ) {
		return String( s ).toLowerCase().normalize( 'NFD' ).replace( MARKS, '' ).replace( QUOTES, '' );
	};

	var input = bar.querySelector( 'input' );
	var box = bar.querySelector( '.boi-gbar__results' );
	var letters = bar.querySelectorAll( '.boi-gbar__az a' );
	var index = document.querySelector( '.boi-glossary' );
	var terms = [];

	var loading = null;

	/* The names come from the REST route the first time the box is used. */
	function load() {
		if ( ! loading ) {
			loading = window.fetch ? window.fetch( bar.getAttribute( 'data-terms' ), { credentials: 'omit' } ).then( function ( r ) {
				return r.ok ? r.json() : [];
			} ).then( function ( list ) {
				terms = Array.isArray( list ) ? list : [];
				terms.forEach( function ( t ) {
					t.k = norm( t.n );
				} );
			} ).catch( function () {
				loading = null;
			} ) : { then: function () {} };
		}
		return loading;
	}

	/* A letter page: the kind tiles filter the entries under the letter. */
	if ( index ) {
		var items = Array.prototype.slice.call( index.querySelectorAll( '.boi-glossary__item' ) );
		var groups = Array.prototype.slice.call( index.querySelectorAll( '.boi-glossary__group' ) );
		var count = index.querySelector( '.boi-glossary__count' );
		var empty = index.querySelector( '.boi-glossary__empty' );
		var total = +index.getAttribute( 'data-total' );
		var type = '';

		var apply = function () {
			var shown = 0;

			items.forEach( function ( li ) {
				var ok = ! type || li.getAttribute( 'data-type' ) === type;
				li.hidden = ! ok;
				if ( ok ) {
					shown++;
				}
			} );

			groups.forEach( function ( g ) {
				g.hidden = ! g.querySelector( '.boi-glossary__item:not([hidden])' );
			} );

			/* Hide a part heading (Terms, People) when nothing under it is shown. */
			Array.prototype.forEach.call( index.querySelectorAll( '.boi-glossary__part' ), function ( h ) {
				var el = h.nextElementSibling;
				var visible = false;
				while ( el && ! el.classList.contains( 'boi-glossary__part' ) ) {
					if ( el.classList.contains( 'boi-glossary__group' ) && ! el.hidden ) {
						visible = true;
					}
					el = el.nextElementSibling;
				}
				h.hidden = ! visible;
			} );

			count.textContent = shown === total ? total + ' entries' : shown + ' of ' + total + ' entries';
			empty.hidden = shown > 0;
		};

		Array.prototype.forEach.call( index.querySelectorAll( '.boi-chip' ), function ( chip ) {
			chip.addEventListener( 'click', function () {
				type = chip.getAttribute( 'data-type' );
				Array.prototype.forEach.call( index.querySelectorAll( '.boi-chip' ), function ( c ) {
					var on = c === chip;
					c.classList.toggle( 'is-active', on );
					c.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				} );
				apply();
			} );
		} );

		index.querySelector( '.boi-glossary__tools' ).hidden = false;
		apply();
	}

	/* Links to the old one-page index (#letter-a) go to the letter's page. */
	var old = /^#(?:people-)?letter-([a-z]|other)$/.exec( window.location.hash );
	if ( old && document.querySelector( '.boi-gdir' ) ) {
		Array.prototype.forEach.call( letters, function ( a ) {
			if ( a.getAttribute( 'data-letter' ) === 'letter-' + old[ 1 ] ) {
				window.location.replace( a.href );
			}
		} );
	}

	/* Everywhere else: a list of matches under the box. */
	var current = -1;

	function close() {
		box.hidden = true;
		box.innerHTML = '';
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
		current = -1;
	}

	function render() {
		var q = norm( input.value.trim() );
		if ( ! q ) {
			close();
			return;
		}

		var hits = terms.filter( function ( t ) {
			return t.k.indexOf( q ) > -1;
		} ).sort( function ( a, b ) {
			return ( a.k.indexOf( q ) === 0 ? 0 : 1 ) - ( b.k.indexOf( q ) === 0 ? 0 : 1 ) || a.k.length - b.k.length;
		} ).slice( 0, 8 );

		box.innerHTML = '';
		current = -1;
		input.removeAttribute( 'aria-activedescendant' );

		if ( ! hits.length ) {
			close();
			return;
		}

		hits.forEach( function ( t, i ) {
			var li = document.createElement( 'li' );
			var a = document.createElement( 'a' );
			var small = document.createElement( 'small' );
			li.setAttribute( 'role', 'presentation' );
			a.href = t.u;
			a.setAttribute( 'role', 'option' );
			a.id = 'boi-gr-' + i;
			a.textContent = t.n;
			small.textContent = t.s ? 'see ' + t.s : t.t;
			a.appendChild( small );
			li.appendChild( a );
			box.appendChild( li );
		} );

		box.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	}

	function move( d ) {
		var opts = box.querySelectorAll( 'a' );
		if ( ! opts.length ) {
			return;
		}
		if ( opts[ current ] ) {
			opts[ current ].removeAttribute( 'aria-selected' );
		}
		current = ( current + d + opts.length ) % opts.length;
		opts[ current ].setAttribute( 'aria-selected', 'true' );
		input.setAttribute( 'aria-activedescendant', opts[ current ].id );
	}

	input.addEventListener( 'focus', load );
	input.addEventListener( 'input', function () {
		var p = load();
		if ( terms.length ) {
			render();
		} else if ( p ) {
			p.then( render );
		}
	} );
	input.addEventListener( 'keydown', function ( e ) {
		if ( 'ArrowDown' === e.key ) {
			e.preventDefault();
			move( 1 );
		} else if ( 'ArrowUp' === e.key ) {
			e.preventDefault();
			move( -1 );
		} else if ( 'Escape' === e.key ) {
			close();
		} else if ( 'Enter' === e.key ) {
			var opts = box.querySelectorAll( 'a' );
			var pick = opts[ current ] || opts[ 0 ];
			if ( pick ) {
				e.preventDefault();
				window.location.href = pick.href;
			}
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		if ( ! bar.querySelector( '.boi-gbar__search' ).contains( e.target ) ) {
			close();
		}
	} );
}() );
