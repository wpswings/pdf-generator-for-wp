( function () {
	function esc( s ) { var d = document.createElement( 'div' ); d.textContent = s; return d.innerHTML; }
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.pgfw-ai-form-map' ) : null;
		if ( ! btn || btn.disabled ) { return; }
		e.preventDefault();
		var row = btn.closest( '.pgfw-form-row' ), box = btn.closest( '.pgfw-form-map' ), status = box.querySelector( '.pgfw-form-map-status' );
		var template = row.querySelector( 'select[name$="[template]"]' ), custom = row.querySelector( 'textarea[name$="[custom_html]"]' );
		var label = btn.textContent;
		btn.disabled = true; btn.textContent = btn.dataset.working; status.textContent = '';
		var body = new FormData();
		body.append( 'action', 'pgfw_ai_form_map' );
		body.append( '_ajax_nonce', btn.dataset.nonce );
		body.append( 'source', btn.dataset.source );
		body.append( 'form_id', btn.dataset.form );
		body.append( 'template', template ? template.value : '' );
		body.append( 'custom_html', custom ? custom.value : '' );
		fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res || ! res.success ) { status.textContent = res && res.data && res.data.message ? res.data.message : btn.dataset.failed; return; }
				var tbody = box.querySelector( 'tbody' ), name = btn.dataset.name, html = '';
				res.data.rows.forEach( function ( r ) {
					html += '<tr><td><code>{{form.field.' + esc( r.key ) + '}}</code>' + ( r.context ? '<br><span class="description">' + esc( r.context ) + '</span>' : '' ) + '</td><td>';
					if ( r.matched ) {
						html += '&#10003; ' + esc( btn.dataset.matched );
					} else {
						html += '<select name="' + esc( name ) + '[field_map][' + esc( r.key ) + ']"><option value="">' + esc( btn.dataset.none ) + '</option>';
						res.data.fields.forEach( function ( f ) { html += '<option value="' + esc( f.key ) + '"' + ( f.key === r.value ? ' selected' : '' ) + '>' + esc( f.label + ' (' + f.key + ')' ) + '</option>'; } );
						html += '</select>' + ( r.ai ? ' <span style="color:#2271b1;">AI</span>' : '' );
					}
					html += '</td></tr>';
				} );
				tbody.innerHTML = html || '<tr><td colspan="2">' + esc( btn.dataset.empty ) + '</td></tr>';
				status.textContent = res.data.message;
			} )
			.catch( function () { status.textContent = btn.dataset.failed; } )
			.finally( function () { btn.disabled = false; btn.textContent = label; } );
	} );
} )();
