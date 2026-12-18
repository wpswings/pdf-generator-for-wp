( function ( wp ) {
	var el = wp.element.createElement, __ = wp.i18n.__;
	var docs = ( window.pgfwChatBlock && window.pgfwChatBlock.documents ) || [];
	wp.blocks.registerBlockType( 'pgfw/pdf-chat', {
		apiVersion: 2,
		title: __( 'Chat with PDF', 'pdf-generator-for-wp' ),
		description: __( 'Let visitors ask questions about a flipbook or PDF.', 'pdf-generator-for-wp' ),
		icon: 'format-chat',
		category: 'widgets',
		attributes: { id: { type: 'number', default: 0 } },
		edit: function ( props ) {
			var blockProps = wp.blockEditor.useBlockProps( { style: { border: '1px dashed #c3c4c7', padding: '16px' } } );
			return el( 'div', blockProps,
				el( 'strong', null, __( 'Chat with PDF', 'pdf-generator-for-wp' ) ),
				el( wp.components.SelectControl, {
					label: __( 'Flipbook or PDF', 'pdf-generator-for-wp' ),
					value: props.attributes.id,
					options: [ { value: 0, label: __( '— Select —', 'pdf-generator-for-wp' ) } ].concat( docs ),
					onChange: function ( v ) { props.setAttributes( { id: parseInt( v, 10 ) || 0 } ); },
					help: docs.length ? __( 'Visitors see a question box for this document.', 'pdf-generator-for-wp' ) : __( 'Turn on "Let visitors ask questions" on a flipbook or PDF first.', 'pdf-generator-for-wp' )
				} )
			);
		},
		save: function () { return null; }
	} );
} )( window.wp );
