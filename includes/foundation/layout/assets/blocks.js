( function ( wp ) {
	var el = wp.element.createElement, __ = wp.i18n.__, be = wp.blockEditor;
	var box = { border: '1px dashed #8c8f94', padding: '10px 14px', color: '#50575e', fontSize: '13px', textAlign: 'center' };
	wp.blocks.registerBlockType( 'pgfw/page-break', {
		apiVersion: 2,
		title: __( 'PDF Page Break', 'pdf-generator-for-wp' ),
		description: __( 'Starts a new page in the PDF. Not shown on the website.', 'pdf-generator-for-wp' ),
		icon: 'editor-insertmore',
		category: 'layout',
		supports: { html: false },
		edit: function () {
			return el( 'div', be.useBlockProps( { style: box } ), '— ' + __( 'PDF page break', 'pdf-generator-for-wp' ) + ' —' );
		},
		save: function () { return null; }
	} );
	wp.blocks.registerBlockType( 'pgfw/toc', {
		apiVersion: 2,
		title: __( 'PDF Table of Contents', 'pdf-generator-for-wp' ),
		description: __( 'Places the table of contents here in the PDF. Not shown on the website.', 'pdf-generator-for-wp' ),
		icon: 'list-view',
		category: 'layout',
		supports: { html: false, multiple: false },
		edit: function () {
			return el( 'div', be.useBlockProps( { style: box } ), __( 'PDF table of contents (filled in when the PDF is made)', 'pdf-generator-for-wp' ) );
		},
		save: function () { return null; }
	} );
	wp.blocks.registerBlockType( 'pgfw/hide', {
		apiVersion: 2,
		title: __( 'Hide in PDF', 'pdf-generator-for-wp' ),
		description: __( 'Content shown only on the website, or only in the PDF.', 'pdf-generator-for-wp' ),
		icon: 'hidden',
		category: 'layout',
		attributes: { in: { type: 'string', default: 'pdf' } },
		edit: function ( props ) {
			var label = 'web' === props.attributes.in ? __( 'Only in the PDF', 'pdf-generator-for-wp' ) : __( 'Hidden in the PDF', 'pdf-generator-for-wp' );
			return el( wp.element.Fragment, null,
				el( be.InspectorControls, null,
					el( wp.components.PanelBody, { title: __( 'Visibility', 'pdf-generator-for-wp' ) },
						el( wp.components.SelectControl, {
							label: __( 'Show this content', 'pdf-generator-for-wp' ),
							value: props.attributes.in,
							options: [
								{ value: 'pdf', label: __( 'On the website only (hidden in the PDF)', 'pdf-generator-for-wp' ) },
								{ value: 'web', label: __( 'In the PDF only (hidden on the website)', 'pdf-generator-for-wp' ) }
							],
							onChange: function ( v ) { props.setAttributes( { in: v } ); }
						} )
					)
				),
				el( 'div', be.useBlockProps( { style: { border: '1px dashed #8c8f94', padding: '8px' } } ),
					el( 'div', { style: { fontSize: '11px', color: '#50575e', marginBottom: '4px' } }, label ),
					el( be.InnerBlocks )
				)
			);
		},
		save: function () { return el( be.InnerBlocks.Content ); }
	} );
} )( window.wp );
