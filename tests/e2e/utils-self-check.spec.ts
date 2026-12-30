import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clickToNavigate } from './utils/conflict-test';

// The failure path of clickToNavigate: when a start button is missing, the error must name the page's URL and
// what it shows, because a CI log carries only that message. The wait is short here so the case stays fast.
test.describe( 'Test helpers', () => {
	test( 'a missing button names the page and what it shows', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		const url = page.url();
		const shown = ( await page.locator( 'body' ).innerText() ).replace( /\s+/g, ' ' );

		const failure = await clickToNavigate( page, 'No such button', 1_000 ).then(
			() => null,
			( error: Error ) => error.message
		);

		expect( failure ).toContain( 'No "No such button" button on ' );
		expect( failure ).toContain( url );
		expect( failure ).toContain( 'The page shows: ' );
		expect( failure ).toContain( shown.slice( 0, 40 ) );
	} );
} );
