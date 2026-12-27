import { test, expect, type Page } from '@playwright/test';
import { MARKER, SCREEN, activateFixtures, endTest, installLoader, removeFixtures, seesMarker } from './utils/conflict-test';

// SPEC §12 F7: the panel turns a fixture plugin off and on, and refused requests change nothing.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base' ];
const OURS = 'performant-plugin-conflict-finder/performant-plugin-conflict-finder.php';
const MARKER_FILE = `${ MARKER }/${ MARKER }.php`;
const ADMIN_POST = '/wp-admin/admin-post.php';

async function listText( page: Page ): Promise< string > {
	await page.goto( SCREEN );
	return page.locator( '#wpbody-content table' ).innerText();
}

/** The nonce and the step key of the marker's form. */
async function markerForm( page: Page ): Promise< { nonce: string; stepKey: string } > {
	await page.goto( SCREEN );
	const form = page.locator( 'form', { has: page.locator( `input[name="plugin"][value="${ MARKER_FILE }"]` ) } );
	return {
		nonce: await form.locator( 'input[name="_wpnonce"]' ).inputValue(),
		stepKey: await form.locator( 'input[name="step_key"]' ).inputValue(),
	};
}

async function post( page: Page, data: Record< string, string > ): Promise< void > {
	await page.request.post( ADMIN_POST, { form: { action: 'perfconflict_toggle', ...data } } );
}

test.describe( 'Manual toggle', () => {
	test.describe.configure( { timeout: 180_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => removeFixtures( FIXTURES ) );

	test( 'turns the marker plugin off and on with the panel only, and refuses bad requests', async ( { page } ) => {
		await installLoader( page );
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Start by hand' } ).click() ] );
		await expect( page.getByRole( 'heading', { name: /^Testing by hand: \d+ of \d+ plugins on/ } ) ).toBeVisible();
		expect( await seesMarker( page ) ).toBe( true );

		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Turn off Fixture: marker' } ).click() ] );
		await expect( page.getByText( 'Turned off: Fixture: marker.' ) ).toBeVisible();
		expect( await seesMarker( page ) ).toBe( false );

		const stale = await markerForm( page ); // Key of the current view, used again after the next toggle.
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Turn on Fixture: marker' } ).click() ] );
		expect( await seesMarker( page ) ).toBe( true );

		const fresh = await markerForm( page );
		const before = await listText( page );
		await post( page, { _wpnonce: fresh.nonce, plugin: 'nobody/nobody.php', to: 'off', step_key: fresh.stepKey } );
		expect( await listText( page ), 'an unknown identifier' ).toBe( before );
		await post( page, { _wpnonce: fresh.nonce, plugin: OURS, to: 'off', step_key: fresh.stepKey } );
		expect( await listText( page ), 'a kept-on plugin' ).toBe( before );
		await post( page, { _wpnonce: stale.nonce, plugin: MARKER_FILE, to: 'off', step_key: stale.stepKey } );
		expect( await listText( page ), 'a repeated request' ).toBe( before );
		await post( page, { plugin: MARKER_FILE, to: 'off', step_key: fresh.stepKey } );
		expect( await listText( page ), 'no nonce' ).toBe( before );
		expect( await seesMarker( page ) ).toBe( true );

		await endTest( page );
	} );

	test( 'Fixed with the marker off names it and offers the note', async ( { page } ) => {
		await installLoader( page );
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Start by hand' } ).click() ] );
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Turn off Fixture: marker' } ).click() ] );
		await Promise.all( [ page.waitForNavigation(), page.locator( '#perfconflict-mark' ).click() ] );
		await expect( page.locator( 'strong', { hasText: /With this plugin off the problem was fixed: Fixture: marker/ } ) ).toBeVisible();
		const note = await page.locator( '#perfconflict-note' ).inputValue();
		expect( note ).toContain( 'Fixture: marker' );
		expect( note ).toContain( 'Toggles (by hand)' );
	} );
} );
