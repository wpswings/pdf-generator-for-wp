const fs = require( 'fs' );
const path = require( 'path' );
const { wp } = require( './wp' );

module.exports = async () => {
	const state = wp( 'setup' );
	fs.writeFileSync( path.join( __dirname, '.state.json' ), JSON.stringify( state ) );
};
