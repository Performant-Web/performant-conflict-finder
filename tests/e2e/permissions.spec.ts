import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIResponse, Browser, BrowserContext, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { MARKER, SCREEN, activateFixtures, endTest, isMultisite, removeFixtures, sessionsRaw, startTest } from './utils/conflict-test';

// SPEC §12 F1, §9: the five v0.1 admin-post actions are refused for anyone but a person who may test, and
// for anyone who sends no valid nonce. A refused request changes nothing that is stored.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base' ];
const LOADER = 'wp-content/mu-plugins/performant-plugin-conflict-finder-loader.php';
const ADMIN_POST = '/wp-admin/admin-post.php';
const ACTIONS = [ 'install', 'start', 'answer', 'end', 'keep_data' ];
const PASSWORD = 'perfconflict-v1-perm-pass';
// Test-only accounts on the throwaway tests site, made and deleted by this spec. Logins are lowercase letters and digits
// only: on a network, wp user create refuses anything else (no underscores).
const EDITOR = 'perfconflictv1editor';
const SUBSCRIBER = 'perfconflictv1subscriber';
const SITE_ADMIN = 'perfconflictv1siteadmin';
const ACCOUNTS = [ { login: EDITOR, role: 'editor' }, { login: SUBSCRIBER, role: 'subscriber' }, { login: SITE_ADMIN, role: 'administrator' } ];

type Refusal = ( response: APIResponse ) => boolean;
/** The nonce to send for an action, or null to send none. */
type Nonce = ( action: string ) => string | null;

/** A logged-in user who may not test, or who sends no valid nonce: Actions::authorize() answers 403 either way. */
const FORBIDDEN: Refusal = ( response ) => response.status() === 403;

/** A visitor: there is no nopriv hook, so admin-post.php either answers 4xx or redirects to the login page. */
const LOGGED_OUT: Refusal = ( response ) => {
	const status = response.status();
	if ( status >= 300 && status < 400 ) {
		return ( response.headers().location ?? '' ).includes( 'wp-login.php' );
	}
	return status >= 400 && status < 500;
};

/** Everything a refused request must leave alone: the stored sessions, the keep-data option and the loader file. */
function stored(): string {
	const keep = testsCli( 'wp option get perfconflict_keep_data --skip-plugins --skip-themes || echo none' ).trim();
	const loader = testsCli( `test -e ${ LOADER } && echo yes || echo no` ).trim();
	return [ sessionsRaw(), keep, loader ].join( '|' );
}

/** A nonce made by WP-CLI for the given user: right for the user's capability check, but no browser session matches it. */
function nonceOf( login: string ): Nonce {
	return ( action ) => testsCli( `wp eval 'echo wp_create_nonce( "perfconflict_${ action }" );' --user=${ login } --skip-plugins --skip-themes` ).trim();
}

async function loggedIn( browser: Browser, login: string ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), login, PASSWORD );
	return context;
}

/** Send each action with the nonce given for it, and check each gets the expected refusal and changes nothing. */
async function expectRefused( context: BrowserContext, who: string, nonce: Nonce, refusal: Refusal ): Promise< void > {
	const before = stored();
	for ( const action of ACTIONS ) {
		const form: Record< string, string > = { action: `perfconflict_${ action }` };
		const value = nonce( action );
		if ( value !== null ) {
			form._wpnonce = value;
		}
		const response = await context.request.post( ADMIN_POST, { form, maxRedirects: 0 } );
		expect( refusal( response ), `${ who }: ${ action } was refused (status ${ response.status() })` ).toBe( true );
		expect( stored(), `${ who }: ${ action } changed nothing` ).toBe( before );
	}
}

/**
 * The keep-data form's nonce, read from the screen. It must come from the browser: WordPress mixes the
 * session into a nonce, and a nonce made by WP-CLI never matches a browser session.
 */
async function keepDataNonce( page: Page ): Promise< string > {
	await page.goto( SCREEN );
	const form = page.locator( 'form', { has: page.locator( 'input[name="keep_data"]' ) } );
	return form.locator( 'input[name="_wpnonce"]' ).inputValue();
}

/**
 * The control: the administrator's own keep-data request, with the nonce from the screen, is accepted.
 * Without it, every refusal above could come from a broken request rather than from the permission check.
 */
async function expectAccepted( context: BrowserContext, nonce: string ): Promise< void > {
	const previous = testsCli( 'wp option get perfconflict_keep_data --skip-plugins --skip-themes || echo none' ).trim();
	try {
		const response = await context.request.post( ADMIN_POST, { form: { action: 'perfconflict_keep_data', _wpnonce: nonce, keep_data: '1' }, maxRedirects: 0 } );
		expect( response.status(), 'the control request is redirected back to the screen' ).toBe( 302 );
		expect( response.headers().location ?? '', 'the control request reports the save' ).toContain( 'perfconflict_notice=keep_data_saved' );
		expect( testsCli( 'wp option get perfconflict_keep_data --skip-plugins --skip-themes' ).trim(), 'the control request saved the option' ).toBe( '1' );
	} finally {
		testsCli( previous === 'none' ? 'wp option delete perfconflict_keep_data || true' : `wp option update perfconflict_keep_data ${ previous } --skip-plugins --skip-themes` );
	}
}

test.describe( 'Permissions of the v0.1 actions', () => {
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

	test( 'editor and subscriber with their own nonces get 403; an administrator without or with a wrong nonce gets 403; a visitor is refused; the administrator with the nonce is accepted', async ( { browser, page } ) => {
		const control = await keepDataNonce( page );
		await startTest( page ); // A running test, so an answer or an end has something to change if it got through.
		for ( const login of [ EDITOR, SUBSCRIBER ] ) {
			const context = await loggedIn( browser, login );
			await expectRefused( context, login, nonceOf( login ), FORBIDDEN );
			await context.close();
		}
		await expectRefused( page.context(), 'the administrator without a nonce', () => null, FORBIDDEN );
		await expectRefused( page.context(), 'the administrator with a wrong nonce', () => 'not-a-valid-nonce', FORBIDDEN );
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await expectRefused( visitor, 'the visitor', () => null, LOGGED_OUT );
		await visitor.close();

		await expectAccepted( page.context(), control );
		await endTest( page );
	} );

	// Runs only on a multisite tests site. The single-site pass skips it, and bin/check --full's "Playwright multisite"
	// pass (--grep @multisite) runs it on a network; the multisite PHPUnit run proves the same refusal (ActionsTest, site administrator case).
	test( 'a site administrator who is not a super administrator gets 403 (multisite only) @multisite', async ( { browser, page } ) => {
		test.skip( ! isMultisite(), 'Only a network has site administrators who are not super administrators.' );
		await startTest( page );
		const context = await loggedIn( browser, SITE_ADMIN );
		await expectRefused( context, 'the site administrator', nonceOf( SITE_ADMIN ), FORBIDDEN );
		await context.close();
		await endTest( page );
	} );
} );
