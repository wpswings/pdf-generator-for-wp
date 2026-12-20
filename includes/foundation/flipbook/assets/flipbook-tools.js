/**
 * PGFW flipbook tools: text search and view tracking.
 */
( function () {
	var cfg = window.pgfwFlipbook;
	if ( ! cfg ) {
		return;
	}

	function headers() {
		return cfg.nonce ? { 'X-WP-Nonce': cfg.nonce } : {};
	}

	function store( kind ) {
		try {
			return window[ kind ];
		} catch ( e ) {
			return null;
		}
	}

	function seen( kind, key ) {
		var s = store( kind );
		if ( ! s ) {
			return false;
		}
		if ( s.getItem( key ) ) {
			return true;
		}
		s.setItem( key, '1' );
		return false;
	}

	function track( wrap, flip ) {
		var id = wrap.getAttribute( 'data-pgfw-id' );
		if ( '1' !== wrap.getAttribute( 'data-pgfw-track' ) || wrap.pgfwTracked ) {
			return;
		}
		wrap.pgfwTracked = true;
		var url = cfg.rest + id + '/track';
		if ( ! seen( 'sessionStorage', 'pgfw_fbv_' + id ) ) {
			var day = new Date().toISOString().slice( 0, 10 );
			var body = new FormData();
			body.append( 'event', 'view' );
			body.append( 'unique', seen( 'localStorage', 'pgfw_fbu_' + id + '_' + day ) ? '0' : '1' );
			fetch( url, { method: 'POST', body: body, credentials: 'same-origin', headers: headers() } ).catch( function () {} );
		}
		var furthest = ( flip.getCurrentPageIndex ? flip.getCurrentPageIndex() : 0 ) + 1;
		var sent = false;
		flip.on( 'flip', function ( e ) {
			furthest = Math.max( furthest, e.data + 1 );
		} );
		function send() {
			if ( sent ) {
				return;
			}
			sent = true;
			var body = new FormData();
			body.append( 'event', 'read' );
			body.append( 'pages', String( furthest ) );
			if ( navigator.sendBeacon ) {
				navigator.sendBeacon( url, body );
			} else {
				fetch( url, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true } ).catch( function () {} );
			}
		}
		window.addEventListener( 'pagehide', send );
		document.addEventListener( 'visibilitychange', function () {
			if ( 'hidden' === document.visibilityState ) {
				send();
			}
		} );
	}

	function render( box, data, flip ) {
		box.innerHTML = '';
		box.hidden = false;
		var results = data && data.results ? data.results : [];
		var head = document.createElement( 'p' );
		head.className = 'pgfw-fb-results-head';
		head.textContent = ! results.length ? cfg.i18n.none : ( 1 === results.length ? cfg.i18n.foundOne : cfg.i18n.found.replace( '%d', results.length ) );
		box.appendChild( head );
		if ( ! results.length ) {
			return;
		}
		var list = document.createElement( 'ol' );
		results.forEach( function ( r ) {
			var li = document.createElement( 'li' );
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.setAttribute( 'data-page', r.page );
			var strong = document.createElement( 'strong' );
			strong.textContent = cfg.i18n.page.replace( '%d', r.page );
			var span = document.createElement( 'span' );
			span.textContent = r.snippet;
			btn.appendChild( strong );
			btn.appendChild( span );
			btn.addEventListener( 'click', function () {
				var target = parseInt( btn.getAttribute( 'data-page' ), 10 ) - 1;
				if ( flip && target >= 0 && target < flip.getPageCount() ) {
					flip.flip( target );
				}
			} );
			li.appendChild( btn );
			list.appendChild( li );
		} );
		box.appendChild( list );
	}

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest ? e.target.closest( '.pgfw-fb-search' ) : null;
		if ( ! form ) {
			return;
		}
		e.preventDefault();
		var wrap = form.closest( '.flipbook-wrap' );
		var q = form.querySelector( 'input[name=q]' ).value.trim();
		var box = form.querySelector( '.pgfw-fb-results' );
		if ( q.length < 2 ) {
			return;
		}
		form.classList.add( 'is-busy' );
		fetch( cfg.rest + wrap.getAttribute( 'data-pgfw-id' ) + '/search?q=' + encodeURIComponent( q ), { credentials: 'same-origin', headers: headers() } )
			.then( function ( r ) {
				return r.ok ? r.json() : Promise.reject( r );
			} )
			.then( function ( data ) {
				render( box, data, wrap.pgfwFlip );
			} )
			.catch( function () {
				box.hidden = false;
				box.textContent = cfg.i18n.error;
			} )
			.then( function () {
				form.classList.remove( 'is-busy' );
			} );
	} );

	document.addEventListener( 'pgfw:flipbook-ready', function ( e ) {
		var wrap = e.target;
		if ( wrap && wrap.pgfwFlip && wrap.hasAttribute( 'data-pgfw-id' ) ) {
			track( wrap, wrap.pgfwFlip );
		}
	} );
}() );
