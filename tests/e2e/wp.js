// Runs tests/e2e/wp-helper.php with the site's PHP (PGFW_E2E_PHP, default "php").
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

function run( script, args ) {
	const php = ( process.env.PGFW_E2E_PHP || 'php' ).split( ' ' );
	const out = execFileSync( php[ 0 ], [ ...php.slice( 1 ), path.join( __dirname, script ), ...args.map( String ) ], {
		encoding: 'utf8',
		env: process.env,
	} );
	const line = out.trim().split( '\n' ).pop();
	return JSON.parse( line );
}

function wp( ...args ) {
	return run( 'wp-helper.php', args );
}

// Runs tests/e2e/forms-helper.php (form plugin fixtures).
function wpForms( ...args ) {
	return run( 'forms-helper.php', args );
}

module.exports = { wp, wpForms };
