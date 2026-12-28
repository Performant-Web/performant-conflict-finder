import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { setPluginStatus, PLUGIN } from './utils/main-flow';
import {
	MARKER,
	activePluginsRaw,
	activateFixtures,
	endTest,
	installLoader,
	onStep,
	removeFixtures,
	seesMarker,
	sessionCount,
	startTest,
} from './utils/conflict-test';

// SPEC §6.4, §6.7, §12 F6, §14: deactivating our plugin during a test ends it and removes the loader, and an
// orphaned loader (our plugin's main file gone, which is what the loader checks) does nothing for anyone and
// removes itself. The org lifecycle spec owns the uninstall leftover scan; this spec covers the two cases a
// browser must see.
// The orphan case can't remove our plugin's folder here: in the dev stack it is a bind mount the stack's root
// can't write to. So the installed loader's one check is pointed at a main file that doesn't exist, which runs
// the same branch as a deleted plugin, and is pointed back afterwards.
const LOADER = 'wp-content/mu-plugins/performant-plugin-conflict-finder-loader.php';
const MISSING_BASENAME = 'performant-plugin-conflict-finder/orphan-check-missing.php';

function loaderExists(): boolean {
	return testsCli( `test -e ${ LOADER } && echo yes || echo no` ).trim() === 'yes';
}

/** Point the installed loader's check at another path. It names our main file once; a miss fails the spec. */
function pointLoaderAt( from: string, to: string ): void {
	testsCli( `grep -q -F '${ from }' ${ LOADER } && sed -i 's#${ from }#${ to }#' ${ LOADER }` );
}

function mustUseWritable(): boolean {
	return testsCli( 'test -w wp-content/mu-plugins && echo yes || echo no' ).trim() === 'yes';
}

/** The saved active_plugins list, read with plugins skipped, as an array. */
function savedList(): string[] {
	return JSON.parse( activePluginsRaw() ) as string[];
}

test.describe( 'Lifecycle: deactivation during a test, and an orphaned loader', () => {
	test.describe.configure( { timeout: 300_000, mode: 'serial' } );

	test.beforeAll( () => {
		activateFixtures( [ MARKER ] );
	} );

	test.afterAll( async ( { browser, requestUtils } ) => {
		// Our plugin must be active again, and the loader installed, as the other specs expect.
		await setPluginStatus( requestUtils, 'active' );
		removeFixtures( [ MARKER ] );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, 'admin', 'password' );
		await installLoader( page );
		await context.close();
	} );

	test( 'deactivating our plugin during a test ends it, removes the loader and keeps the saved set', async ( { page, requestUtils } ) => {
		await startTest( page );
		expect( sessionCount() ).toBe( 1 );
		expect( loaderExists() ).toBe( true );
		const before = savedList();

		try {
			await setPluginStatus( requestUtils, 'inactive' );

			expect( loaderExists(), 'the loader file is removed on deactivation' ).toBe( false );
			expect( sessionCount(), 'no session record is left' ).toBe( 0 );
			// WordPress drops our own plugin from the list when it is deactivated; nothing else in the saved set may change.
			expect( savedList(), 'the saved set, other than our plugin, is unchanged' ).toEqual( before.filter( ( p ) => p !== `${ PLUGIN }.php` ) );
			expect( await seesMarker( page ), 'the next load shows the saved set' ).toBe( true );
		} finally {
			await setPluginStatus( requestUtils, 'active' );
		}
	} );

	test( 'an orphaned loader does nothing, and removes itself', async ( { browser, page } ) => {
		await startTest( page );
		expect( loaderExists() ).toBe( true );
		const before = activePluginsRaw();
		const writable = mustUseWritable();

		pointLoaderAt( `${ PLUGIN }.php`, MISSING_BASENAME );
		try {
			clearDebugLog();

			const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			const visitorResponse = await visitor.request.get( '/' );
			expect( visitorResponse.status(), 'a visitor loads the front end' ).toBe( 200 );
			expect( await visitorResponse.text(), 'the visitor sees the saved set' ).toContain( `<!-- ${ MARKER } -->` );

			// The sed above edits a file PHP's opcache has compiled, and opcache checks a file's time only every
			// revalidate_freq seconds (2 in the dev image), so the next requests can still run the old loader and
			// filter the tester's set (#138). A deleted plugin never hits this: the loader's text doesn't change.
			// Wait until the web server runs the edited loader: when it can, the first such request removes it.
			if ( writable ) {
				await expect
					.poll( async () => ( await visitor.request.get( '/' ) ).ok() && ! loaderExists(), { message: 'the web server runs the edited loader' } )
					.toBe( true );
			}
			await visitor.close();

			expect( await seesMarker( page ), 'the tester with a test cookie sees the saved set' ).toBe( true );

			const log = readDebugLog();
			expect( ourLogLines( log ), 'debug.log lines from our files' ).toEqual( [] );
			expect( log.split( '\n' ).filter( ( line ) => line.includes( 'performant-plugin-conflict-finder-loader' ) ), 'debug.log lines from the loader' ).toEqual( [] );
			expect( activePluginsRaw(), 'the saved list is unchanged' ).toBe( before );

			if ( writable ) {
				expect( loaderExists(), 'the loader removed itself' ).toBe( false );
			}
		} finally {
			// Point the check back if the loader is still there; if it removed itself, the install below writes it afresh.
			testsCli( `test ! -f ${ LOADER } || sed -i 's#${ MISSING_BASENAME }#${ PLUGIN }.php#' ${ LOADER }` );
		}

		// Reinstall the loader if it removed itself, then end the test from the screen.
		await installLoader( page );
		if ( await onStep( page ) ) {
			await endTest( page );
		}
	} );
} );
