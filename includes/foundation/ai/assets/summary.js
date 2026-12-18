( function () {
	var cfg = window.pgfwAiSummary || {};
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.pgfw-ai-summary-button' ) : null;
		if ( ! btn || btn.disabled ) { return; }
		e.preventDefault();
		var label = btn.textContent, status = btn.parentNode.querySelector( '.pgfw-ai-summary-status' ), started = Date.now();
		btn.disabled = true;
		btn.textContent = cfg.i18n.working;
		function done( message ) {
			btn.disabled = false;
			btn.textContent = label;
			if ( status ) { status.textContent = message || ''; }
		}
		function ask() {
			var headers = { 'Content-Type': 'application/json' };
			if ( cfg.nonce ) { headers[ 'X-WP-Nonce' ] = cfg.nonce; }
			fetch( cfg.endpoint, { method: 'POST', credentials: 'same-origin', headers: headers, body: JSON.stringify( { post_id: parseInt( btn.dataset.post, 10 ) } ) } )
				.then( function ( r ) { return r.json().then( function ( body ) { return { ok: r.ok, body: body }; } ); } )
				.then( function ( res ) {
					if ( ! res.ok ) { return done( res.body && res.body.message ? res.body.message : cfg.i18n.failed ); }
					if ( 'ready' === res.body.status ) {
						done( '' );
						window.location.href = res.body.url;
						return;
					}
					if ( Date.now() - started > cfg.timeout * 1000 ) { return done( cfg.i18n.slow ); }
					setTimeout( ask, ( res.body.retry_after || 3 ) * 1000 );
				} )
				.catch( function () { done( cfg.i18n.failed ); } );
		}
		if ( status ) { status.textContent = cfg.i18n.wait; }
		ask();
	} );
} )();
