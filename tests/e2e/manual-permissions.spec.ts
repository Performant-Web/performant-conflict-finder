import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIResponse, Browser, BrowserContext, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { MARKER, SCREEN, activateFixtures, endTest, isMultisite, removeFixtures, sessionsRaw, startByHand } from './utils/conflict-test';

// SPEC §12 F7 permission state: the three manual actions are refused for anyone but the person who
// may test, and a refused request changes nothing in the stored sessions.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base' ];
const MARKER_FILE = `${ MARKER }/${ MARKER }.php`;
const ADMIN_POST = '/wp-admin/admin-post.php';
const ACTIONS = [ 'perfconflict_manual', 'perfconflict_toggle', 'perfconflict_mark' ];
const PASSWORD = 'perfconflict-perm-pass';
const ACCOUNTS = [ { login: 'perfconflict_perm_editor', role: 'editor' }, { login: 'perfconflict_perm_subscriber', role: 'subscriber' }, { login: 'perfconflict_perm_siteadmin', role: 'administrator' } ];

async function loggedIn( browser: Browser, login: string ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), login, PASSWORD );
	return context;
}

/** Whether a response is a refusal: an error status, or a redirect to the login page. */
function refused( response: APIResponse ): boolean {
	const status = response.status();
	if ( status >= 300 && status < 400 ) {
		return ( response.headers().location ?? '' ).includes( 'wp-login.php' );
	}
	return status >= 400;
}

/** Send each manual action with the form's nonce and step key (when a user could have them) and check each is refused. */
async function expectRefused( context: BrowserContext, who: string, fields: Record< string, string > ): Promise< void > {
	const before = sessionsRaw();
	for ( const action of ACTIONS ) {
		const response = await context.request.post( ADMIN_POST, { form: { action, plugin: MARKER_FILE, to: 'off', ...fields }, maxRedirects: 0 } );
		expect( refused( response ), `${ who }: ${ action } was refused (status ${ response.status() })` ).toBe( true );
		expect( sessionsRaw(), `${ who }: ${ action } left the sessions as they were` ).toBe( before );
	}
}

async function formFields( page: Page ): Promise< Record< string, string > > {
	await page.goto( SCREEN );
	const form = page.locator( 'form', { has: page.locator( `input[name="plugin"][value="${ MARKER_FILE }"]` ) } );
	return {
		_wpnonce: await form.locator( 'input[name="_wpnonce"]' ).inputValue(),
		step_key: await form.locator( 'input[name="step_key"]' ).inputValue(),
	};
}

test.describe( 'Manual test permissions', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		for ( const { login, role } of ACCOUNTS ) {
			testsCli( `wp user delete ${ login } --yes || true; wp user create ${ login } ${ login }@example.test --role=${ role } --user_pass=${ PASSWORD }` );
		}
	} );
	test.afterAll( () => {
		for ( const { login } of ACCOUNTS ) {
			testsCli( `wp user delete ${ login } --yes || true` );
		}
		removeFixtures( FIXTURES );
	} );

	test( 'editor, subscriber, visitor and an administrator without a nonce are refused', async ( { browser, page } ) => {
		await startByHand( page ); // A running test, so a toggle or a mark has something to change if it got through.
		const fields = await formFields( page );
		await expectRefused( page.context(), 'the administrator without a nonce', { step_key: fields.step_key } );

		for ( const { login, role } of ACCOUNTS.slice( 0, 2 ) ) {
			const context = await loggedIn( browser, login );
			await expectRefused( context, `the ${ role }, with the administrator's nonce`, fields );
			await context.close();
		}
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await expectRefused( visitor, 'the visitor', fields );
		await visitor.close();

		await endTest( page );
	} );

	test( 'a site administrator who is not a super administrator is refused (multisite only)', async ( { browser, page } ) => {
		test.skip( ! isMultisite(), 'Only a network has site administrators who are not super administrators.' );
		await startByHand( page );
		const fields = await formFields( page );
		const context = await loggedIn( browser, ACCOUNTS[ 2 ].login );
		await expectRefused( context, 'the site administrator', fields );
		await context.close();
		await endTest( page );
	} );
} );
