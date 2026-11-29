/**
 * Featured questions on the front page: each visit shows a fresh selection
 * from every answered question, and every eight seconds one closed question
 * gives way to another. Nothing changes while a question is open, while the
 * pointer or focus is in the band, or while the tab is hidden; readers who
 * prefer reduced motion get the shuffled selection without the rotation.
 * The pool travels in the data-pool attribute. No dependencies.
 */
( function () {
	var band = document.querySelector( '.boi-objections--cols[data-pool]' );

	if ( ! band || ! window.JSON ) {
		return;
	}

	var pool;

	try {
		pool = JSON.parse( band.getAttribute( 'data-pool' ) );
	} catch ( e ) {
		return;
	}

	var items = band.querySelectorAll( '.boi-objection' );

	if ( ! pool || pool.length <= items.length ) {
		return;
	}

	function shuffle( list ) {
		for ( var i = list.length - 1; i > 0; i-- ) {
			var j = Math.floor( Math.random() * ( i + 1 ) );
			var t = list[ i ];
			list[ i ] = list[ j ];
			list[ j ] = t;
		}
		return list;
	}

	function fill( item, q ) {
		item.querySelector( '.boi-objection__claim' ).textContent = q.q;
		item.querySelector( '.boi-objection__answer p' ).textContent = q.a;
		var link = item.querySelector( '.boi-objection__answer a' );
		link.setAttribute( 'href', q.href );
		link.textContent = q.title;
		item.open = false;
	}

	var order = shuffle( pool.slice() );
	var shown = order.slice( 0, items.length );
	var waiting = order.slice( items.length );

	for ( var k = 0; k < items.length; k++ ) {
		fill( items[ k ], shown[ k ] );
	}

	if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}

	var paused = false;
	var slot = 0;

	band.addEventListener( 'mouseenter', function () {
		paused = true;
	} );
	band.addEventListener( 'mouseleave', function () {
		paused = false;
	} );
	band.addEventListener( 'focusin', function () {
		paused = true;
	} );
	band.addEventListener( 'focusout', function () {
		paused = false;
	} );

	window.setInterval( function () {
		if ( paused || document.hidden || band.querySelector( '.boi-objection[open]' ) ) {
			return;
		}

		var item = items[ slot ];
		slot = ( slot + 1 ) % items.length;

		var next = waiting.shift();
		waiting.push( shown[ Array.prototype.indexOf.call( items, item ) ] );
		shown[ Array.prototype.indexOf.call( items, item ) ] = next;

		item.classList.add( 'is-changing' );
		window.setTimeout( function () {
			fill( item, next );
			item.classList.remove( 'is-changing' );
		}, 300 );
	}, 8000 );
}() );
