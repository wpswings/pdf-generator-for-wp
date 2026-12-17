// Runs tests/e2e/wp-helper.php with the site's PHP (PGFW_E2E_PHP, default "php").
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

function wp( ...args ) {
	const php = ( process.env.PGFW_E2E_PHP || 'php' ).split( ' ' );
	const out = execFileSync( php[ 0 ], [ ...php.slice( 1 ), path.join( __dirname, 'wp-helper.php' ), ...args.map( String ) ], {
		encoding: 'utf8',
		env: process.env,
	} );
	const line = out.trim().split( '\n' ).pop();
	return JSON.parse( line );
}

module.exports = { wp };
