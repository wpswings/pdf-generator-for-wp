( function () {
	var cfg = window.pgfwChat || {};
	function add( log, cls, text ) {
		var p = document.createElement( 'div' );
		p.className = 'pgfw-chat-msg ' + cls;
		p.style.margin = '.5em 0';
		if ( 'pgfw-chat-user' === cls ) { p.style.textAlign = 'right'; p.style.fontWeight = '600'; }
		p.textContent = text;
		log.appendChild( p );
		log.scrollTop = log.scrollHeight;
		return p;
	}
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest ? e.target.closest( '.pgfw-chat-form' ) : null;
		if ( ! form ) { return; }
		e.preventDefault();
		var box = form.closest( '.pgfw-chat' ), log = box.querySelector( '.pgfw-chat-log' ), input = form.querySelector( 'input' ), btn = form.querySelector( 'button' );
		var question = input.value.trim();
		if ( question.length < 2 ) { return; }
		add( log, 'pgfw-chat-user', question );
		input.value = '';
		btn.disabled = input.disabled = true;
		var wait = add( log, 'pgfw-chat-bot', cfg.i18n.thinking );
		var headers = { 'Content-Type': 'application/json' };
		if ( cfg.nonce ) { headers[ 'X-WP-Nonce' ] = cfg.nonce; }
		fetch( cfg.endpoint, { method: 'POST', credentials: 'same-origin', headers: headers, body: JSON.stringify( { id: parseInt( box.dataset.id, 10 ), question: question } ) } )
			.then( function ( r ) { return r.json().then( function ( body ) { return { ok: r.ok, body: body }; } ); } )
			.then( function ( res ) {
				wait.textContent = res.ok ? res.body.answer : ( res.body && res.body.message ? res.body.message : cfg.i18n.failed );
				if ( res.ok && res.body.sources && res.body.sources.length ) {
					var d = document.createElement( 'details' ), s = document.createElement( 'summary' );
					s.textContent = cfg.i18n.sources + ': ' + res.body.sources.map( function ( x ) { return cfg.i18n.page + ' ' + x.page; } ).join( ', ' );
					s.style.cursor = 'pointer'; s.style.fontSize = '.9em'; s.style.color = '#50575e';
					d.appendChild( s );
					res.body.sources.forEach( function ( x ) {
						var q = document.createElement( 'blockquote' );
						q.style.cssText = 'margin:.4em 0;padding-left:.8em;border-left:3px solid #c3c4c7;font-size:.9em;';
						q.textContent = '(' + cfg.i18n.page + ' ' + x.page + ') ' + x.excerpt;
						d.appendChild( q );
					} );
					wait.appendChild( d );
				}
			} )
			.catch( function () { wait.textContent = cfg.i18n.failed; } )
			.finally( function () { btn.disabled = input.disabled = false; input.focus(); log.scrollTop = log.scrollHeight; } );
	} );
} )();
