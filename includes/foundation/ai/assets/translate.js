( function () {
	var cfg = window.pgfwAiTranslate || {};
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.pgfw-ai-translate-button' ) : null;
		if ( ! btn || btn.disabled ) { return; }
		e.preventDefault();
		var box = btn.closest( '.pgfw-ai-translate' ), select = box.querySelector( 'select' ), status = box.querySelector( '.pgfw-ai-translate-status' );
		var label = btn.textContent, started = Date.now();
		if ( ! select.value ) { return; }
		btn.disabled = select.disabled = true;
		btn.textContent = cfg.i18n.working;
		function done( message ) {
			btn.disabled = select.disabled = false;
			btn.textContent = label;
			status.textContent = message || '';
		}
		function ask() {
			var headers = { 'Content-Type': 'application/json' };
			if ( cfg.nonce ) { headers[ 'X-WP-Nonce' ] = cfg.nonce; }
			fetch( cfg.endpoint, { method: 'POST', credentials: 'same-origin', headers: headers, body: JSON.stringify( { post_id: parseInt( box.dataset.post, 10 ), lang: select.value } ) } )
				.then( function ( r ) { return r.json().then( function ( body ) { return { ok: r.ok, body: body }; } ); } )
				.then( function ( res ) {
					if ( ! res.ok ) { return done( res.body && res.body.message ? res.body.message : cfg.i18n.failed ); }
					if ( 'ready' === res.body.status ) { done( '' ); window.location.href = res.body.url; return; }
					if ( Date.now() - started > cfg.timeout * 1000 ) { return done( cfg.i18n.slow ); }
					setTimeout( ask, ( res.body.retry_after || 3 ) * 1000 );
				} )
				.catch( function () { done( cfg.i18n.failed ); } );
		}
		status.textContent = cfg.i18n.wait;
		ask();
	} );
} )();
