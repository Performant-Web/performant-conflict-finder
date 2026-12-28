import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { MARKER, activateFixtures, endTest, isMultisite, readOption, removeFixtures, seesMarker, startByHand, toggle } from './utils/conflict-test';

// SPEC §6.1, §6.3, §12 manual-never-writes: a manual test, with a plugin kept on that rewrites the
// active plugins on every request, never changes the stored lists, and nobody else sees a toggle.
const WRITER = 'perfconflict-fixture-writer';
const FIXTURES = [ MARKER, WRITER ];
const OTHER = 'perfconflict_manual_admin';
const OTHER_PASSWORD = 'perfconflict-manual-admin-pass';

function writerFlag( on: boolean ): void {
	testsCli( `wp option update perfconflict_fixture_writer ${ on ? 1 : 0 } --skip-plugins --skip-themes` );
}

/** The stored lists of active plugins, as the exact JSON text (also the network list on multisite). */
function storedLists( network: boolean ): string[] {
	const lists = [ JSON.stringify( readOption( 'active_plugins' ) ) ];
	if ( network ) {
		const raw = testsCli( 'wp network meta get 1 active_sitewide_plugins --format=json --skip-plugins --skip-themes' );
		lists.push( raw.trim() );
	}
	return lists;
}

async function otherAdmin( browser: Browser ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), OTHER, OTHER_PASSWORD );
	return context;
}

test.describe( 'Manual test never writes the plugin list', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		writerFlag( false );
		testsCli( `wp user delete ${ OTHER } --yes || true; wp user create ${ OTHER } ${ OTHER }@example.test --role=administrator --user_pass=${ OTHER_PASSWORD }` );
	} );
	test.afterAll( () => {
		writerFlag( false );
		testsCli( 'wp option delete perfconflict_fixture_writer --skip-plugins --skip-themes || true' );
		testsCli( `wp user delete ${ OTHER } --yes || true` );
		removeFixtures( FIXTURES );
	} );

	test( 'the stored lists are byte-identical, and others see the saved set at every toggle', async ( { browser, page } ) => {
		const network = isMultisite();
		const before = storedLists( network );
		const admin = await otherAdmin( browser );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const adminPage = await admin.newPage();
		const visitorPage = await visitor.newPage();

		async function othersSeeMarker( when: string ): Promise< void > {
			expect( await seesMarker( adminPage ), `the other administrator ${ when }` ).toBe( true );
			expect( await seesMarker( visitorPage ), `the visitor ${ when }` ).toBe( true );
		}

		await startByHand( page );
		await othersSeeMarker( 'at the start' );
		const steps: Array< [ string, 'off' | 'on', boolean ] > = [
			[ 'Fixture: marker', 'off', false ],
			[ 'Fixture: writer', 'off', false ],
			[ 'Fixture: marker', 'on', true ],
		];
		for ( const [ name, to, testerSees ] of steps ) {
			// The writer rewrites the lists on any request it loads in, so it is armed only for the tester's
			// requests (as in never-writes-plugin-list) and off again before the others load a page. The fixture
			// also writes only on requests with a test cookie, so the wp-cron loopback a toggle spawns can't (#138).
			writerFlag( true );
			try {
				await toggle( page, name, to );
				await page.goto( '/wp-admin/profile.php' );
				expect( await seesMarker( page ), `the tester after turning ${ name } ${ to }` ).toBe( testerSees );
			} finally {
				writerFlag( false );
			}
			await othersSeeMarker( `after turning ${ name } ${ to }` );
			expect( storedLists( network ), `the stored lists after turning ${ name } ${ to }` ).toEqual( before );
		}

		await endTest( page );
		expect( storedLists( network ), 'the stored lists after the test ended' ).toEqual( before );
		await admin.close();
		await visitor.close();
	} );
} );
