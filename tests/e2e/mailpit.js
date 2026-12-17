// Minimal Mailpit API client (PGFW_E2E_MAILPIT, default http://127.0.0.1:10065).
const base = ( process.env.PGFW_E2E_MAILPIT || 'http://127.0.0.1:10065' ).replace( /\/$/, '' );

async function api( method, url ) {
	const res = await fetch( base + url, { method } );
	if ( ! res.ok ) {
		throw new Error( `Mailpit ${ method } ${ url }: ${ res.status }` );
	}
	return res;
}

module.exports = {
	async clear() {
		await api( 'DELETE', '/api/v1/messages' );
	},
	// Wait for a message to `to` whose subject or text contains `needle`; returns the full message.
	async waitFor( to, needle, timeout = 30000 ) {
		const end = Date.now() + timeout;
		while ( Date.now() < end ) {
			const query = encodeURIComponent( `to:"${ to }"` );
			const list = await ( await api( 'GET', `/api/v1/search?query=${ query }` ) ).json();
			for ( const summary of list.messages || [] ) {
				const message = await ( await api( 'GET', `/api/v1/message/${ summary.ID }` ) ).json();
				if ( message.Subject.includes( needle ) || ( message.Text || '' ).includes( needle ) ) {
					return message;
				}
			}
			await new Promise( ( r ) => setTimeout( r, 1000 ) );
		}
		throw new Error( `No email to ${ to } mentioning "${ needle }" within ${ timeout }ms` );
	},
	async attachment( messageId, partId ) {
		return Buffer.from( await ( await api( 'GET', `/api/v1/message/${ messageId }/part/${ partId }` ) ).arrayBuffer() );
	},
};
