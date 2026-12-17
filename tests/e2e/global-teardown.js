const fs = require( 'fs' );
const path = require( 'path' );
const { wp } = require( './wp' );

module.exports = async () => {
	if ( ! process.env.PGFW_E2E_KEEP ) {
		wp( 'teardown' );
	}
	fs.rmSync( path.join( __dirname, '.state.json' ), { force: true } );
};
