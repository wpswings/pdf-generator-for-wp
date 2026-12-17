// WPS-8635: for each active form plugin, submit the form in the browser and check that the
// notification email carries the generated PDF (Form PDFs: generate + attach to notification).
const { test, expect } = require( '@playwright/test' );
const mailpit = require( '../mailpit' );
const { wpForms } = require( '../wp' );

const SOURCES = [ 'cf7', 'wpforms', 'fluentforms', 'forminator', 'gravityforms' ];

let fixtures = null;

test.describe( 'Form submission → PDF in notification email', () => {
	test.beforeAll( async () => {
		fixtures = wpForms( 'setup' );
		await mailpit.clear();
	} );

	test.afterAll( () => {
		if ( ! process.env.PGFW_E2E_KEEP ) {
			wpForms( 'teardown' );
		}
	} );

	for ( const source of SOURCES ) {
		test( `${ source }: submit → PDF generated and attached`, async ( { page } ) => {
			const form = fixtures.forms[ source ];
			test.skip( ! form, `${ source } is not active` );
			expect( form.error, `fixture for ${ source }` ).toBeUndefined();

			const name = `Ada ${ source } ${ Date.now() }`;
			await page.goto( form.page_url );
			await page.locator( form.fields.name ).first().fill( name );
			await page.locator( form.fields.email ).first().fill( 'ada@example.com' );
			await page.locator( form.fields.message ).first().fill( 'Hello from the PGFW E2E test.' );
			await page.locator( form.submit ).first().click();
			await expect( page.locator( form.success ).first() ).toBeVisible( { timeout: 30000 } );

			// Notification email with the PDF named after the submitted name.
			const message = await mailpit.waitFor( fixtures.email, form.subject );
			const expectedName = form.name_key ? `pgfw-e2e-${ source }-${ name.replace( / /g, '-' ) }` : `pgfw-e2e-${ source }`;
			const pdf = ( message.Attachments || [] ).find( ( a ) => a.FileName.startsWith( expectedName ) && /\.pdf$/i.test( a.FileName ) );
			expect( pdf, `PDF attachment ${ expectedName }.pdf in "${ message.Subject }" (got: ${ ( message.Attachments || [] ).map( ( a ) => a.FileName ).join( ', ' ) || 'none' })` ).toBeTruthy();
			const bytes = await mailpit.attachment( message.ID, pdf.PartID );
			expect( bytes.subarray( 0, 4 ).toString() ).toBe( '%PDF' );

			// Stored file is recorded with its retention date.
			const files = wpForms( 'files', source );
			const row = files.find( ( f ) => f.path.endsWith( pdf.FileName ) );
			expect( row, 'generated files row' ).toBeTruthy();
			expect( row.object_type ).toBe( `form_${ source }` );
			expect( row.expires_at ).toBeTruthy();
		} );
	}
} );
