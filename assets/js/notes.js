/**
 * Notes: a preview card beside each reference, and notes in the margin on a
 * wide screen. Without this script a reference is a plain link to its note,
 * and the Notes list works as it always has.
 *
 * On a screen with room to the right of the text, each note is copied into
 * the margin level with the first line that cites it, and a hovered reference
 * lights its margin note. Everywhere else, hovering, focusing or tapping a
 * reference opens a small card with the note's full text and its source links.
 */
( function () {
	'use strict';

	var article = document.querySelector( '.boi-article .wp-block-post-content' );
	if ( ! article ) {
		return;
	}

	var refs = Array.prototype.slice.call( article.querySelectorAll( 'a.boi-note-ref[href^="#"]' ) );
	if ( ! refs.length ) {
		return;
	}

	/** Copies a note's text without its label, its links back or its ids. */
	function noteCopy( li ) {
		var box = document.createElement( 'span' );
		box.innerHTML = li.innerHTML;
		box.querySelectorAll( '.boi-note-back' ).forEach( function ( el ) {
			el.remove();
		} );
		box.querySelectorAll( '[id]' ).forEach( function ( el ) {
			el.removeAttribute( 'id' );
		} );
		return box;
	}

	var notes = [];
	refs.forEach( function ( ref ) {
		var id = decodeURIComponent( ref.getAttribute( 'href' ).slice( 1 ) );
		var li = document.getElementById( id );
		if ( ! li || 'LI' !== li.tagName ) {
			return;
		}
		notes.push( { ref: ref, li: li, number: ref.textContent.replace( /[\[\]\s]/g, '' ) } );
	} );
	if ( ! notes.length ) {
		return;
	}

	/* Margin notes ----------------------------------------------------------- */

	var GAP = 28; // px between the text and the margin note.
	var MIN = 200; // Narrowest useful margin note, px.
	var MAX = 270;
	var SPACE = 14; // Between two margin notes, px.
	var side = [];

	/** The right edge of the text column and the room beyond it. */
	function room() {
		var text = notes[ 0 ].ref.closest( 'p, li, dd, blockquote' ) || notes[ 0 ].ref;
		var card = article.closest( '.wp-block-post-content' );
		var column = text.getBoundingClientRect();
		var edge = column.right;
		// A listicle entry sits in a tinted card: the margin starts past it.
		var entry = text.closest( '.boi-entry, .boi-listicle, [class*="wp-block-bestofislam"]' );
		if ( entry ) {
			edge = Math.max( edge, entry.getBoundingClientRect().right );
		}
		var free = document.documentElement.clientWidth - edge - GAP - 16;
		return { left: edge + GAP - card.getBoundingClientRect().left, width: Math.min( MAX, free ), free: free };
	}

	function clearSide() {
		side.forEach( function ( s ) {
			s.box.remove();
		} );
		side = [];
		article.classList.remove( 'boi-has-sidenotes' );
	}

	function place() {
		var r = room();
		if ( r.free < MIN || 'rtl' === getComputedStyle( article ).direction ) {
			clearSide();
			return false;
		}

		if ( ! side.length ) {
			article.classList.add( 'boi-has-sidenotes' );
			var seen = {};
			notes.forEach( function ( n ) {
				if ( seen[ n.li.id ] ) {
					return;
				}
				seen[ n.li.id ] = true;
				var box = document.createElement( 'span' );
				box.className = 'boi-sidenote';
				box.setAttribute( 'aria-hidden', 'true' ); // A copy: the list below is the one that is read out.
				var num = document.createElement( 'span' );
				num.className = 'boi-sidenote__n';
				num.textContent = n.number;
				box.appendChild( num );
				var copy = noteCopy( n.li );
				while ( copy.firstChild ) {
					box.appendChild( copy.firstChild );
				}
				box.querySelectorAll( 'a' ).forEach( function ( a ) {
					a.tabIndex = -1;
				} );
				article.appendChild( box );
				side.push( { box: box, note: n } );
				box.addEventListener( 'mouseenter', function () {
					n.ref.classList.add( 'is-active' );
				} );
				box.addEventListener( 'mouseleave', function () {
					n.ref.classList.remove( 'is-active' );
				} );
			} );
		}

		var origin = article.getBoundingClientRect().top;
		var floor = 0;
		side.forEach( function ( s ) {
			s.box.style.width = r.width + 'px';
			s.box.style.left = r.left + 'px';
			var top = Math.max( s.note.ref.getBoundingClientRect().top - origin - 4, floor );
			s.box.style.top = top + 'px';
			floor = top + s.box.offsetHeight + SPACE;
		} );
		return true;
	}

	/* The preview card -------------------------------------------------------- */

	var card = null;
	var current = null;
	var timer = 0;

	function buildCard() {
		card = document.createElement( 'div' );
		card.className = 'boi-note-card';
		card.id = 'boi-note-card';
		card.setAttribute( 'role', 'note' );
		card.hidden = true;
		( article.closest( '.boi-article' ) || document.body ).appendChild( card ); // Inside .boi-article, for its colours.
		card.addEventListener( 'mouseenter', function () {
			clearTimeout( timer );
		} );
		card.addEventListener( 'mouseleave', closeSoon );
	}

	function open( n ) {
		if ( ! card ) {
			buildCard();
		}
		clearTimeout( timer );
		if ( current && current !== n ) {
			current.ref.removeAttribute( 'aria-expanded' );
			current.ref.removeAttribute( 'aria-describedby' );
		}
		current = n;

		card.textContent = '';
		var num = document.createElement( 'span' );
		num.className = 'boi-note-card__n';
		num.setAttribute( 'aria-hidden', 'true' );
		num.textContent = n.number;
		card.appendChild( num );
		var copy = noteCopy( n.li );
		while ( copy.firstChild ) {
			card.appendChild( copy.firstChild );
		}
		var go = document.createElement( 'a' );
		go.className = 'boi-note-card__go';
		go.href = '#' + encodeURIComponent( n.li.id );
		go.textContent = n.ref.getAttribute( 'aria-label' ) + ' ↓';
		go.addEventListener( 'click', close );
		card.appendChild( go );

		card.hidden = false;
		n.ref.setAttribute( 'aria-expanded', 'true' );
		n.ref.setAttribute( 'aria-describedby', 'boi-note-card' );

		var at = n.ref.getBoundingClientRect();
		var width = card.offsetWidth;
		var height = card.offsetHeight;
		var left = Math.min( Math.max( at.left + at.width / 2 - width / 2, 16 ), document.documentElement.clientWidth - width - 16 );
		var top = at.top - height - 10;
		if ( top < 8 ) {
			top = at.bottom + 12;
		}
		// Measured from where the card lands at 0, 0, whatever its container.
		card.style.left = '0';
		card.style.top = '0';
		var zero = card.getBoundingClientRect();
		card.style.left = left - zero.left + 'px';
		card.style.top = top - zero.top + 'px';
	}

	function close() {
		clearTimeout( timer );
		if ( card ) {
			card.hidden = true;
		}
		if ( current ) {
			current.ref.removeAttribute( 'aria-expanded' );
			current.ref.removeAttribute( 'aria-describedby' );
			current = null;
		}
	}

	function closeSoon() {
		clearTimeout( timer );
		timer = setTimeout( close, 220 );
	}

	/** The margin note of a reference, when the margin holds them. */
	function sideOf( n ) {
		for ( var i = 0; i < side.length; i++ ) {
			if ( side[ i ].note.li === n.li ) {
				return side[ i ].box;
			}
		}
		return null;
	}

	function show( n, now ) {
		var box = sideOf( n );
		if ( box ) {
			box.classList.add( 'is-active' );
			return;
		}
		clearTimeout( timer );
		if ( now ) {
			open( n );
		} else {
			timer = setTimeout( function () {
				open( n );
			}, 140 );
		}
	}

	function hide( n ) {
		var box = sideOf( n );
		if ( box ) {
			box.classList.remove( 'is-active' );
			return;
		}
		closeSoon();
	}

	var pointer = ''; // What was last pressed; some browsers leave it off the click.
	document.addEventListener( 'pointerdown', function ( e ) {
		pointer = e.pointerType;
	}, true );
	document.addEventListener( 'keydown', function () {
		pointer = '';
	}, true );

	notes.forEach( function ( n ) {
		n.ref.addEventListener( 'pointerenter', function ( e ) {
			if ( 'mouse' === e.pointerType ) {
				show( n, false );
			}
		} );
		n.ref.addEventListener( 'pointerleave', function ( e ) {
			if ( 'mouse' === e.pointerType ) {
				hide( n );
			}
		} );
		n.ref.addEventListener( 'focus', function () {
			if ( n.ref.matches( ':focus-visible' ) ) {
				show( n, true );
			}
		} );
		n.ref.addEventListener( 'blur', function () {
			hide( n );
		} );
		// A tap opens the card first; its link, or a second tap, goes to the note.
		n.ref.addEventListener( 'click', function ( e ) {
			if ( 'touch' === pointer && ! side.length && current !== n ) {
				e.preventDefault();
				open( n );
				return;
			}
			close();
		} );
	} );

	document.addEventListener( 'pointerdown', function ( e ) {
		if ( current && ! card.contains( e.target ) && ! current.ref.contains( e.target ) ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && current ) {
			close();
		}
	} );

	/* Layout changes move the text: images arrive, a question opens, the
	   window is resized. */
	var frame = 0;
	function relayout() {
		cancelAnimationFrame( frame );
		frame = requestAnimationFrame( place );
	}

	place();
	window.addEventListener( 'resize', relayout );
	window.addEventListener( 'load', relayout );
	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( relayout );
	}
	if ( 'ResizeObserver' in window ) {
		new ResizeObserver( relayout ).observe( article );
	}
}() );
