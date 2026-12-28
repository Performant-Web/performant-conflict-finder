import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIResponse, Browser, BrowserContext, Page } from '@playwright/test';
import { securityProbe, testsCli } from './utils/debug-log';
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

type Refusal = ( response: APIResponse ) => boolean;

/** A logged-in user who may not test, or who sends no nonce: Actions::authorize() and check_admin_referer() both answer 403. */
const FORBIDDEN: Refusal = ( response ) => response.status() === 403;

/** A visitor: there is no nopriv hook, so admin-post.php either answers 4xx or redirects to the login page. */
const LOGGED_OUT: Refusal = ( response ) => {
	const status = response.status();
	if ( status >= 300 && status < 400 ) {
		return ( response.headers().location ?? '' ).includes( 'wp-login.php' );
	}
	return status >= 400 && status < 500;
};

async function loggedIn( browser: Browser, login: string ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), login, PASSWORD );
	return context;
}

type FieldsFor = ( action: string ) => Promise< Record< string, string > >;

/** The same fields for every action. */
const same = ( fields: Record< string, string > ): FieldsFor => async () => fields;

/**
 * A nonce that belongs to this user, for one action, from the probe fixture in their own browser context.
 * WordPress nonces are tied to the user, so only this makes a 403 come from the capability check.
 */
async function ownFields( context: BrowserContext, action: string, stepKey: string ): Promise< Record< string, string > > {
	const response = await context.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` );
	expect( response.status(), `${ action }: the probe answers` ).toBe( 200 );
	const { nonce } = ( await response.json() ) as { nonce: string };
	expect( nonce, `${ action }: the probe gives the user a nonce` ).not.toBe( '' );
	return { _wpnonce: nonce, step_key: stepKey };
}

/** Send each manual action with its fields and check each one gets the expected refusal, and changes nothing. */
async function expectRefused( context: BrowserContext, who: string, fieldsFor: FieldsFor, refusal: Refusal ): Promise< void > {
	const before = sessionsRaw();
	for ( const action of ACTIONS ) {
		const response = await context.request.post( ADMIN_POST, { form: { action, plugin: MARKER_FILE, to: 'off', ...( await fieldsFor( action ) ) }, maxRedirects: 0 } );
		expect( refusal( response ), `${ who }: ${ action } was refused (status ${ response.status() })` ).toBe( true );
		expect( sessionsRaw(), `${ who }: ${ action } left the sessions as they were` ).toBe( before );
	}
}

/**
 * The control: the administrator's own request, with the panel's nonce and step key, is not refused.
 * Without it, a refusal could come from a broken request rather than from the permission check.
 */
async function expectAccepted( context: BrowserContext, fields: Record< string, string > ): Promise< void > {
	const before = sessionsRaw();
	const response = await context.request.post( ADMIN_POST, { form: { action: 'perfconflict_toggle', plugin: MARKER_FILE, to: 'off', ...fields }, maxRedirects: 0 } );
	expect( response.status(), 'the control request is redirected back to the screen' ).toBe( 302 );
	expect( response.headers().location ?? '', 'the control request reports the toggle' ).toContain( 'perfconflict_notice=toggled' );
	expect( sessionsRaw(), 'the control request changed the sessions' ).not.toBe( before );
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
		securityProbe( 'on' );
		for ( const { login, role } of ACCOUNTS ) {
			testsCli( `wp user delete ${ login } --yes || true; wp user create ${ login } ${ login }@example.test --role=${ role } --user_pass=${ PASSWORD }` );
		}
	} );
	test.afterAll( () => {
		for ( const { login } of ACCOUNTS ) {
			testsCli( `wp user delete ${ login } --yes || true` );
		}
		securityProbe( 'off' );
		removeFixtures( FIXTURES );
	} );

	test( 'editor, subscriber and an administrator without a nonce get 403; a visitor is refused; the administrator with the nonce is accepted', async ( { browser, page } ) => {
		await startByHand( page ); // A running test, so a toggle or a mark has something to change if it got through.
		const fields = await formFields( page );
		await expectRefused( page.context(), 'the administrator without a nonce', same( { step_key: fields.step_key } ), FORBIDDEN );

		for ( const { login, role } of ACCOUNTS.slice( 0, 2 ) ) {
			const context = await loggedIn( browser, login );
			await expectRefused( context, `the ${ role }, with their own nonce`, ( action ) => ownFields( context, action, fields.step_key ), FORBIDDEN );
			await context.close();
		}
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await expectRefused( visitor, 'the visitor', same( fields ), LOGGED_OUT );
		await visitor.close();

		await expectAccepted( page.context(), fields );
		await endTest( page );
	} );

	// Runs only on a multisite tests site. The single-site pass skips it, and bin/check --full's "Playwright multisite"
	// pass (--grep @multisite) runs it on a network; the multisite PHPUnit run proves the same refusal (ManualActionsTest, site administrator case).
	test( 'a site administrator who is not a super administrator gets 403 (multisite only) @multisite', async ( { browser, page } ) => {
		test.skip( ! isMultisite(), 'Only a network has site administrators who are not super administrators.' );
		await startByHand( page );
		const fields = await formFields( page );
		const context = await loggedIn( browser, ACCOUNTS[ 2 ].login );
		await expectRefused( context, 'the site administrator', same( fields ), FORBIDDEN );
		await context.close();
		await endTest( page );
	} );
} );
