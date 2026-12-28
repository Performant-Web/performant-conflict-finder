import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import {
	MARKER,
	activePluginsRaw,
	answer,
	generateFixtures,
	generatedSlugs,
	onStep,
	removeFixtures,
	seesMarker,
	startTest,
} from './utils/conflict-test';
import { clearDebugLog, ourLogLines, readDebugLog } from './utils/debug-log';

// SPEC §12 edge case: a whole test with 200 active plugins, one of which prints the marker.
const COUNT = 200;
const SLUGS = [ MARKER, ...generatedSlugs( COUNT ) ];
// SPEC §12 F2: ceil( log2( 201 ) ) = 8 levels, at most two questions a level, plus the baseline answer
// (the same bound BisectTest uses). The issue's "at most 8" counts levels, not answers.
const MAX_ANSWERS = 1 + 2 * Math.ceil( Math.log2( COUNT + 1 ) );

test.describe( 'Large fixture', () => {
	test.describe.configure( { timeout: 10 * 60_000 } );

	let before = '';
	let activated = '';

	test.beforeAll( () => {
		before = activePluginsRaw();
		generateFixtures( COUNT, [ MARKER ] );
		activated = activePluginsRaw();
	} );
	test.afterAll( () => {
		removeFixtures( SLUGS );
		expect( activePluginsRaw() ).toBe( before );
	} );

	test( 'finds the marker plugin among 200 active plugins and leaves the list as it was', async ( { page } ) => {
		clearDebugLog();
		const started = Date.now();
		await startTest( page );

		let answers = 0;
		for ( let guard = 0; guard < 20 && ( await onStep( page ) ); guard++ ) {
			await answer( page, ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed' );
			answers++;
		}
		console.log( `Large fixture: ${ answers } answers, ${ Math.round( ( Date.now() - started ) / 1000 ) } s` );

		await expect( page.getByText( /Found it: Fixture: marker/ ).first() ).toBeVisible();
		expect( answers ).toBeLessThanOrEqual( MAX_ANSWERS );

		// The result ends the test by itself; the list must be exactly what it was before the start.
		expect( await onStep( page ) ).toBe( false );
		expect( activePluginsRaw() ).toBe( activated );
		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
