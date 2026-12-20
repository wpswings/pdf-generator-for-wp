( function ( $ ) {
	var cfg = window.pgfwAiBuilder || {};
	$( function () {
		var $modal = $( '#pgfw-ai-builder-modal' ), $status = $( '#pgfw-ai-builder-status' ), $go = $( '#pgfw-ai-builder-generate' );
		$( '#pgfw-ai-builder-open' ).on( 'click', function () { $status.text( '' ); $modal.show(); $( '#pgfw-ai-builder-prompt' ).trigger( 'focus' ); } );
		$modal.on( 'click', '.pgfw-ai-builder-close', function () { $modal.hide(); } );
		$go.on( 'click', function () {
			var text = $.trim( $( '#pgfw-ai-builder-prompt' ).val() ), api = window.pgfwBuilder;
			if ( ! text || ! api ) { return; }
			var size = api.pageSize(), label = $go.text();
			$go.prop( 'disabled', true ).text( cfg.i18n.working );
			$status.text( cfg.i18n.wait );
			$.post( cfg.ajaxurl, {
				action: 'pgfw_ai_builder_generate',
				_ajax_nonce: cfg.nonce,
				description: text,
				post_type: api.postType(),
				width: size.width,
				height: size.height,
				meta_keys: JSON.stringify( api.metaFields() )
			} ).done( function ( res ) {
				if ( ! res || ! res.success ) { $status.text( res && res.data && res.data.message ? res.data.message : cfg.i18n.failed ); return; }
				api.applyLayout( res.data.layout );
				$modal.hide();
				$( '#pgfw-pdf-builder-status' ).text( res.data.message );
			} ).fail( function () { $status.text( cfg.i18n.failed ); } )
				.always( function () { $go.prop( 'disabled', false ).text( label ); } );
		} );
	} );
} )( jQuery );
