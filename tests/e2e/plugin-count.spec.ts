import { test, expect } from '@playwright/test';
import {
	MARKER,
	SCREEN,
	activateFixtures,
	answer,
	endTest,
	onStep,
	removeFixtures,
	sessionOff,
	startByHand,
	startTest,
	storedActivePlugins,
	toggle,
} from './utils/conflict-test';

// QUALITY §9: the "N of M plugins on" the screens show agrees with WordPress's own stored lists (#139).
// The counting rule (Inventory::active(), SPEC F2 and F7): M is every plugin in active_plugins, plus
// active_sitewide_plugins on multisite, whose file exists on disk, this plugin included; must-use plugins
// and drop-ins are not counted (SPEC §7, "plugins only"). N is M minus the plugins the test has off.
// M is read with WP-CLI at the same moment as the screen, never hard-coded: the tests site may have more.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon' ];
const BANNER = '.perfconflict-banner strong';

test.describe( 'Plugin count', () => {
	test.describe.configure( { timeout: 240_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => removeFixtures( FIXTURES ) );

	test( 'the step heading and the banner count the stored active plugins', async ( { page } ) => {
		await startTest( page );
		for ( let guard = 0; guard < 10 && ( await onStep( page ) ) && sessionOff().length === 0; guard++ ) {
			await answer( page, 'Still broken' );
		}
		expect( await onStep( page ), 'a step with at least one plugin off' ).toBe( true );

		await page.goto( SCREEN );
		const all = storedActivePlugins();
		const off = sessionOff();
		expect( off.length ).toBeGreaterThan( 0 );
		expect( all ).toEqual( expect.arrayContaining( off ) );
		const count = `${ all.length - off.length } of ${ all.length } plugins on`;

		await expect( page.getByRole( 'heading', { name: /^Step \d+:/ } ) ).toHaveText( new RegExp( `^\\s*Step \\d+: ${ count }\\s*$` ) );
		await expect( page.locator( BANNER ) ).toHaveText( new RegExp( `^\\s*Testing: ${ count } \\(step \\d+\\)\\s*$` ) );

		await endTest( page );
	} );

	test( 'the manual panel and its banner count the stored active plugins', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: marker', 'off' );

		await page.goto( SCREEN );
		const all = storedActivePlugins();
		expect( all ).toContain( `${ MARKER }/${ MARKER }.php` );
		const count = `Testing by hand: ${ all.length - 1 } of ${ all.length } plugins on`;

		await expect( page.getByRole( 'heading', { name: /^Testing by hand:/ } ) ).toHaveText( count );
		await expect( page.locator( BANNER ) ).toHaveText( count );

		await endTest( page );
	} );
} );
