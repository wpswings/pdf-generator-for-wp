/**
 * PGFW lead gate modal: asks for the visitor's email before a gated PDF download.
 */
( function () {
	var cfg = window.pgfwLeadGate;
	var modal = document.getElementById( 'pgfw-lead-modal' );
	if ( ! cfg || ! modal ) {
		return;
	}
	var form = modal.querySelector( '.pgfw-lead-form' );
	var errors = modal.querySelector( '.pgfw-lead-errors' );
	var submit = modal.querySelector( '.pgfw-lead-submit' );
	var pending = null;
	var lastFocus = null;

	function sourceOf( link ) {
		var href = link.getAttribute( 'href' ) || '';
		if ( /[?&]action=genpdf\b/.test( href ) ) {
			var match = href.match( /[?&]id=(\d+)/ );
			return { source: 'download_button', id: match ? match[ 1 ] : 0 };
		}
		if ( link.classList.contains( 'pgfw-catalog-link' ) || /[?&]action=pgfw_catalog_download\b/.test( href ) ) {
			return { source: 'catalog', id: 0 };
		}
		return null;
	}

	function open( link, target ) {
		pending = { href: link.href, target: link.getAttribute( 'target' ), source: target.source, id: target.id, button: target.button };
		lastFocus = document.activeElement;
		errors.hidden = true;
		modal.hidden = false;
		document.documentElement.style.overflow = 'hidden';
		var first = form.querySelector( 'input:not([type=hidden]):not([tabindex="-1"])' );
		if ( first ) {
			first.focus();
		}
	}

	function close() {
		modal.hidden = true;
		document.documentElement.style.overflow = '';
		pending = null;
		if ( lastFocus ) {
			lastFocus.focus();
		}
	}

	function showErrors( messages ) {
		errors.innerHTML = '';
		messages.forEach( function ( message ) {
			var p = document.createElement( 'p' );
			p.textContent = message;
			errors.appendChild( p );
		} );
		errors.hidden = false;
	}

	// "Email me this PDF": ask for the lead first, then send the form again.
	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest ? e.target.closest( '#pgfw-submit-email-user' ) : null;
		if ( ! button || ! cfg.gate.download_button ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		var post = document.getElementById( 'pgfw_current_post_id' );
		open( button, { source: 'download_button', id: post ? post.getAttribute( 'data-post-id' ) : 0, button: button } );
		var typed = document.getElementById( 'pgfw-user-email-input' );
		var email = form.querySelector( 'input[type=email]' );
		if ( typed && email && ! email.value ) {
			email.value = typed.value;
		}
	}, true );

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( ! link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey ) {
			return;
		}
		var target = sourceOf( link );
		if ( ! target || ! cfg.gate[ target.source ] ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		open( link, target );
	}, true );

	modal.addEventListener( 'click', function ( e ) {
		if ( e.target.hasAttribute( 'data-pgfw-lead-close' ) ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! modal.hidden ) {
			close();
		}
	} );

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		if ( ! pending ) {
			return;
		}
		if ( ! form.reportValidity() ) {
			return;
		}
		var data = new FormData( form );
		data.append( 'action', cfg.action );
		data.append( 'nonce', cfg.nonce );
		data.append( 'source', pending.source );
		data.append( 'object_id', pending.id );
		data.append( 'page_url', window.location.href );
		submit.disabled = true;
		fetch( cfg.ajax, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return { success: false };
				} );
			} )
			.then( function ( json ) {
				submit.disabled = false;
				if ( ! json || ! json.success ) {
					showErrors( json && json.data && json.data.messages ? json.data.messages : [ cfg.i18n.error ] );
					return;
				}
				var go = pending;
				cfg.gate.download_button = false;
				cfg.gate.catalog = false;
				close();
				if ( go.button ) {
					go.button.click();
				} else if ( go.target === '_blank' ) {
					window.open( go.href, '_blank' );
				} else {
					window.location.href = go.href;
				}
			} )
			.catch( function () {
				submit.disabled = false;
				showErrors( [ cfg.i18n.error ] );
			} );
	} );
}() );
