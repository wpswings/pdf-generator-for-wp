/**
 * PGFW secure viewer: renders the PDF with PDF.js into canvases. No download or print controls,
 * blocks the save / print shortcuts and the context menu, and draws the dynamic watermark over
 * every page when configured. (A determined user can still capture the screen; this is a deterrent.)
 */
( async function () {
	const cfg = window.pgfwViewer;
	const pdfjsLib = window.pgfwPdfjs;
	// The data link is only for this script: do not leave it in the page or the console.
	delete window.pgfwViewer;
	delete window.pgfwPdfjs;
	document.querySelectorAll( 'script[data-pgfw-config]' ).forEach( ( el ) => el.remove() );
	const wrap = document.getElementById( 'pgfw-pages-wrap' );
	const pageNo = document.getElementById( 'pgfw-page' );
	const pageCount = document.getElementById( 'pgfw-pages' );
	const zoomLabel = document.getElementById( 'pgfw-zoom' );

	if ( cfg.noSave || cfg.noPrint ) {
		document.addEventListener( 'contextmenu', ( e ) => e.preventDefault() );
		document.addEventListener( 'dragstart', ( e ) => e.preventDefault() );
		document.addEventListener( 'keydown', ( e ) => {
			const key = ( e.key || '' ).toLowerCase();
			if ( ( e.ctrlKey || e.metaKey ) && ( ( cfg.noSave && key === 's' ) || ( cfg.noPrint && key === 'p' ) ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true );
	}
	if ( cfg.noPrint ) {
		window.print = function () {};
	}

	pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.worker;

	let pdf;
	try {
		pdf = await pdfjsLib.getDocument( { url: cfg.url, httpHeaders: { 'X-PGFW-Viewer': '1' }, withCredentials: true, isEvalSupported: false, enableXfa: false } ).promise;
	} catch ( err ) {
		wrap.innerHTML = '';
		const msg = document.createElement( 'div' );
		msg.className = 'pgfw-msg';
		msg.textContent = cfg.i18n.error;
		wrap.appendChild( msg );
		return;
	}

	pageCount.textContent = pdf.numPages;
	let scale = 0; // 0 = fit width.
	const pages = [];

	function watermark( box ) {
		if ( ! cfg.watermark ) {
			return;
		}
		const layer = document.createElement( 'div' );
		layer.className = 'pgfw-wm';
		[ 18, 48, 78 ].forEach( ( top ) => {
			const span = document.createElement( 'span' );
			span.textContent = cfg.watermark;
			span.style.top = top + '%';
			span.style.color = cfg.wmColor;
			span.style.opacity = cfg.wmOpacity;
			span.style.fontSize = cfg.wmSize * ( box.clientWidth / 595 ) + 'px';
			span.style.transform = 'rotate(' + cfg.wmAngle + 'deg)';
			layer.appendChild( span );
		} );
		box.appendChild( layer );
	}

	async function render() {
		wrap.innerHTML = '';
		pages.length = 0;
		const first = await pdf.getPage( 1 );
		const base = first.getViewport( { scale: 1 } );
		const fit = Math.min( 2.5, ( wrap.clientWidth - 32 ) / base.width );
		const zoom = scale || fit;
		zoomLabel.textContent = Math.round( zoom * 100 ) + '%';
		const ratio = window.devicePixelRatio || 1;

		for ( let n = 1; n <= pdf.numPages; n++ ) {
			const page = n === 1 ? first : await pdf.getPage( n );
			const viewport = page.getViewport( { scale: zoom } );
			const box = document.createElement( 'div' );
			box.className = 'pgfw-page';
			box.dataset.page = n;
			box.style.width = viewport.width + 'px';
			box.style.height = viewport.height + 'px';
			const canvas = document.createElement( 'canvas' );
			canvas.width = Math.floor( viewport.width * ratio );
			canvas.height = Math.floor( viewport.height * ratio );
			box.appendChild( canvas );
			wrap.appendChild( box );
			watermark( box );
			pages.push( box );
			await page.render( {
				canvas,
				canvasContext: canvas.getContext( '2d' ),
				viewport,
				transform: ratio !== 1 ? [ ratio, 0, 0, ratio, 0, 0 ] : null,
			} ).promise;
		}
		current();
	}

	function current() {
		const mid = window.scrollY + window.innerHeight / 3;
		let n = 1;
		pages.forEach( ( box, i ) => {
			if ( box.offsetTop <= mid ) {
				n = i + 1;
			}
		} );
		pageNo.textContent = pages.length ? n : 0;
		return n;
	}

	function go( n ) {
		const box = pages[ Math.max( 1, Math.min( pages.length, n ) ) - 1 ];
		if ( box ) {
			window.scrollTo( { top: box.offsetTop - 50, behavior: 'smooth' } );
		}
	}

	document.querySelector( '.pgfw-bar' ).addEventListener( 'click', ( e ) => {
		const action = e.target.closest( '[data-pgfw]' );
		if ( ! action ) {
			return;
		}
		const z = parseFloat( zoomLabel.textContent ) / 100;
		switch ( action.dataset.pgfw ) {
			case 'prev': go( current() - 1 ); break;
			case 'next': go( current() + 1 ); break;
			case 'in': scale = Math.min( 4, z + 0.25 ); render(); break;
			case 'out': scale = Math.max( 0.25, z - 0.25 ); render(); break;
			case 'fit': scale = 0; render(); break;
		}
	} );
	window.addEventListener( 'scroll', current, { passive: true } );
	let resizeTimer;
	window.addEventListener( 'resize', () => {
		if ( ! scale ) {
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( render, 200 );
		}
	} );

	render();
}() );
