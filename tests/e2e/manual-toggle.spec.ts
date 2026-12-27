import { test, expect, type APIResponse, type Page } from '@playwright/test';
import { MARKER, SCREEN, activateFixtures, endTest, installLoader, removeFixtures, seesMarker, sessionsRaw } from './utils/conflict-test';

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

/** Send a manual toggle request without following the redirect, so the handler's answer can be read. */
async function post( page: Page, data: Record< string, string > ): Promise< APIResponse > {
	return page.request.post( ADMIN_POST, { form: { action: 'perfconflict_toggle', ...data }, maxRedirects: 0 } );
}

/** The notice code our handler redirected with (Actions::finish), or null when there is none. */
function noticeOf( response: APIResponse ): string | null {
	const location = response.headers().location ?? '';
	return new URL( location, 'http://localhost' ).searchParams.get( 'perfconflict_notice' );
}

/** How many toggles the stored sessions hold, over every record. Zero when the option is not stored. */
function toggleCount(): number {
	const raw = sessionsRaw();
	if ( 'none' === raw ) {
		return 0;
	}
	const records = Object.values( JSON.parse( raw ) as Record< string, { toggles?: unknown[] } > );
	return records.reduce( ( sum, record ) => sum + ( record.toggles?.length ?? 0 ), 0 );
}

/**
 * A refused request: the handler answers with the expected reason (a notice code, or 403 for a missing
 * nonce), and neither the list nor the stored toggles change.
 */
async function expectRefused( page: Page, what: string, data: Record< string, string >, reason: string ): Promise< void > {
	const before = await listText( page );
	const toggles = toggleCount();
	const response = await post( page, data );
	if ( '403' === reason ) {
		expect( response.status(), `${ what }: status` ).toBe( 403 );
	} else {
		expect( response.status(), `${ what }: status` ).toBe( 302 );
		expect( noticeOf( response ), `${ what }: notice` ).toBe( reason );
	}
	expect( await listText( page ), what ).toBe( before );
	expect( toggleCount(), `${ what }: stored toggles` ).toBe( toggles );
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
		const toggles = toggleCount();

		// The control: an accepted toggle is shown as one, and adds one stored toggle.
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Turn off Fixture: marker' } ).click() ] );
		await expect( page.getByText( 'Turned off: Fixture: marker.' ) ).toBeVisible();
		await expect( page ).toHaveURL( /perfconflict_notice=toggled/ );
		expect( toggleCount() ).toBe( toggles + 1 );
		expect( await seesMarker( page ) ).toBe( false );

		const stale = await markerForm( page ); // Key of the current view, used again after the next toggle.
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Turn on Fixture: marker' } ).click() ] );
		await expect( page ).toHaveURL( /perfconflict_notice=toggled/ );
		expect( toggleCount() ).toBe( toggles + 2 );
		expect( await seesMarker( page ) ).toBe( true );

		// Each refusal must come from our handler, for the reason expected, and change nothing.
		const fresh = await markerForm( page );
		await expectRefused( page, 'an unknown identifier', { _wpnonce: fresh.nonce, plugin: 'nobody/nobody.php', to: 'off', step_key: fresh.stepKey }, 'unknown_plugin' );
		await expectRefused( page, 'a kept-on plugin', { _wpnonce: fresh.nonce, plugin: OURS, to: 'off', step_key: fresh.stepKey }, 'kept_on' );
		await expectRefused( page, 'a repeated request', { _wpnonce: stale.nonce, plugin: MARKER_FILE, to: 'off', step_key: stale.stepKey }, 'old_view' );
		await expectRefused( page, 'no nonce', { plugin: MARKER_FILE, to: 'off', step_key: fresh.stepKey }, '403' );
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
