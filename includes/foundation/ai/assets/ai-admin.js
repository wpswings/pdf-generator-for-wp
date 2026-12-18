( function () {
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.pgfw-ai-generate' ) : null;
		if ( ! btn || btn.disabled ) { return; }
		e.preventDefault();
		var box = btn.closest( '.pgfw-ai-box' ), status = box.querySelector( '.pgfw-ai-box-status' ), label = btn.textContent;
		btn.disabled = true;
		btn.textContent = btn.dataset.working;
		status.textContent = '';
		var body = new FormData();
		body.append( 'action', btn.dataset.action );
		body.append( 'post_id', btn.dataset.post );
		body.append( '_ajax_nonce', btn.dataset.nonce );
		fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					status.textContent = res && res.data && res.data.message ? res.data.message : btn.dataset.failed;
					return;
				}
				Object.keys( res.data.fields || {} ).forEach( function ( name ) {
					var field = box.querySelector( '[data-field="' + name + '"]' );
					if ( field ) { field.value = res.data.fields[ name ]; }
					var mirror = box.dataset.mirror ? JSON.parse( box.dataset.mirror ) : {};
					if ( mirror[ name ] && document.querySelector( mirror[ name ] ) ) { document.querySelector( mirror[ name ] ).value = res.data.fields[ name ]; }
				} );
				status.textContent = btn.dataset.done;
			} )
			.catch( function () { status.textContent = btn.dataset.failed; } )
			.finally( function () { btn.disabled = false; btn.textContent = label; } );
	} );
} )();
