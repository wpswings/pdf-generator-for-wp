// WPS-8626: place an order -> the order email has the invoice PDF attached; invoice numbers increment.
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const mailpit = require( '../mailpit' );
const { wp } = require( '../wp' );

const state = () => JSON.parse( fs.readFileSync( path.join( __dirname, '..', '.state.json' ), 'utf8' ) );

// Guest checkout with Cash on delivery; works with the block and the classic checkout.
async function placeOrder( page ) {
	const { product_id: productId, email } = state();
	await page.goto( `/?add-to-cart=${ productId }` );
	await page.goto( '/?page_id=' + ( await checkoutPageId( page ) ) );

	if ( await page.locator( '.wc-block-checkout' ).count() ) {
		await page.locator( '#email' ).fill( email );
		await page.locator( '#billing-first_name' ).fill( 'Pdf' );
		await page.locator( '#billing-last_name' ).fill( 'Tester' );
		await page.locator( '#billing-address_1' ).fill( '1 Test Street' );
		await page.locator( '#billing-city' ).fill( 'London' );
		await page.locator( '#billing-postcode' ).fill( 'SW1A 1AA' );
		const phone = page.locator( '#billing-phone' );
		if ( await phone.count() ) {
			await phone.fill( '02000000000' );
		}
		await page.locator( 'input[value="cod"]' ).check( { force: true } ).catch( () => {} );
		await page.locator( '.wc-block-components-checkout-place-order-button' ).click();
	} else {
		await page.locator( '#billing_first_name' ).fill( 'Pdf' );
		await page.locator( '#billing_last_name' ).fill( 'Tester' );
		await page.locator( '#billing_address_1' ).fill( '1 Test Street' );
		await page.locator( '#billing_city' ).fill( 'London' );
		await page.locator( '#billing_postcode' ).fill( 'SW1A 1AA' );
		await page.locator( '#billing_phone' ).fill( '02000000000' );
		await page.locator( '#billing_email' ).fill( email );
		await page.locator( '#payment_method_cod' ).check( { force: true } );
		await page.locator( '#place_order' ).click();
	}

	await page.waitForURL( /order-received/, { timeout: 60000 } );
	const match = page.url().match( /order-received(?:\/|=)(\d+)/ );
	expect( match, 'order id in thank-you URL' ).not.toBeNull();
	return Number( match[ 1 ] );
}

// Checkout URL from the setup state, reduced to a page_id so it works with any permalink setting.
async function checkoutPageId( page ) {
	const url = new URL( state().checkout );
	if ( url.searchParams.get( 'page_id' ) ) {
		return url.searchParams.get( 'page_id' );
	}
	await page.goto( url.pathname );
	return await page.evaluate( () => {
		const m = document.body.className.match( /page-id-(\d+)/ );
		return m ? m[ 1 ] : '';
	} );
}

async function invoiceAttachment( orderId ) {
	const message = await mailpit.waitFor( state().email, `#${ orderId }` );
	const pdf = ( message.Attachments || [] ).find( ( a ) => a.ContentType === 'application/pdf' || /\.pdf$/i.test( a.FileName ) );
	expect( pdf, `PDF attached to "${ message.Subject }"` ).toBeTruthy();
	const bytes = await mailpit.attachment( message.ID, pdf.PartID );
	return { message, pdf, bytes };
}

test.describe( 'WooCommerce order email PDF', () => {
	test.beforeEach( () => {
		test.skip( !! state().skip, state().skip );
	} );

	test.beforeAll( async () => {
		await mailpit.clear();
	} );

	test( 'order email contains the invoice PDF and invoice numbers increment', async ( { browser } ) => {
		const page1 = await ( await browser.newContext() ).newPage();
		const first = await placeOrder( page1 );

		const mail1 = await invoiceAttachment( first );
		expect( mail1.bytes.subarray( 0, 4 ).toString() ).toBe( '%PDF' );
		expect( mail1.bytes.length ).toBeGreaterThan( 1000 );

		const order1 = wp( 'order', first );
		expect( order1.invoice_number ).not.toBe( '' );
		expect( order1.sequence ).toBeGreaterThan( 0 );

		// Fresh session = fresh cart.
		const page2 = await ( await browser.newContext() ).newPage();
		const second = await placeOrder( page2 );
		await invoiceAttachment( second );

		const order2 = wp( 'order', second );
		expect( second ).not.toBe( first );
		expect( order2.sequence ).toBe( order1.sequence + 1 );
		expect( order2.invoice_number ).not.toBe( order1.invoice_number );
	} );
} );
