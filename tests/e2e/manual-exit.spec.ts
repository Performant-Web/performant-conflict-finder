import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import {
	MARKER,
	SCREEN,
	activateFixtures,
	activePluginsRaw,
	removeFixtures,
	seesMarker,
	sessionCount,
	startByHand,
	toggle,
} from './utils/conflict-test';

// SPEC §6.4, §8 F7, §12 v0.2 manual-exit: every way out of a test by hand works in a real browser. The
// banner is on every admin screen, and the admin bar, the end URL, logout, an expired record and a fatal
// each end it. After each one no session record is left and active_plugins is byte-identical.
const FATAL = 'perfconflict-fixture-fatal';
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', FATAL ];
const FATAL_OPTION = 'perfconflict_fixture_fatal';
const EDITOR = 'perfconflict_manual_exit_editor';
// A test-only account on the throwaway tests site, made and deleted by this spec.
const EDITOR_PASSWORD = 'perfconflict-manual-exit-editor-pass';
const ADMIN_PAGES = [ '/wp-admin/index.php', '/wp-admin/plugins.php', '/wp-admin/options-general.php', SCREEN ];

let saved = '';

/** The fixture fatals on every request while this option is 1, so it is on only for the one request under test. */
function setFatal( on: boolean ): void {
	testsCli( `wp option update ${ FATAL_OPTION } ${ on ? 1 : 0 } --skip-plugins --skip-themes` );
}

/** The case's way out left nothing behind: no record for the tester, the saved list untouched. */
function expectEnded(): void {
	expect( sessionCount() ).toBe( 0 );
	expect( activePluginsRaw() ).toBe( saved );
}

async function clickBannerButton( page: Page, name: string ): Promise< void > {
	const button = page.locator( '.perfconflict-banner' ).getByRole( 'button', { name } );
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
}

test.describe( 'Exits from a test by hand', () => {
	test.describe.configure( { timeout: 300_000, mode: 'serial' } );

	test.beforeAll( () => {
		activateFixtures( FIXTURES );
		setFatal( false );
		testsCli( `wp user delete ${ EDITOR } --yes || true; wp user create ${ EDITOR } ${ EDITOR }@example.test --role=editor --user_pass=${ EDITOR_PASSWORD }` );
		saved = activePluginsRaw();
	} );
	test.afterAll( () => {
		setFatal( false );
		testsCli( `wp user delete ${ EDITOR } --yes || true; wp option delete ${ FATAL_OPTION } --skip-plugins --skip-themes || true` );
		removeFixtures( FIXTURES );
		// The fixture's fatal is expected: drop its lines so debug-log.spec.ts and bin/check count only real problems.
		testsCli( `sed -i '/${ FATAL }/d' wp-content/debug.log 2>/dev/null || true` );
	} );

	test( 'the banner is on every admin screen, and its End test ends it', async ( { page } ) => {
		await startByHand( page );
		for ( const path of ADMIN_PAGES ) {
			await page.goto( path );
			const banner = page.locator( '.perfconflict-banner' );
			await expect( banner, path ).toContainText( 'Testing by hand' );
			for ( const name of [ 'Fixed', 'End test' ] ) {
				await expect( banner.getByRole( 'button', { name } ), `${ name } on ${ path }` ).toBeVisible();
			}
			await expect( banner.getByRole( 'button', { name: 'Still broken' } ), path ).toHaveCount( 0 );
		}
		await page.goto( '/wp-admin/index.php' );
		await clickBannerButton( page, 'End test' );
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '.perfconflict-banner' ) ).toHaveCount( 0 );
		expectEnded();
	} );

	test( 'Testing: end in the admin bar ends it', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: marker', 'off' );
		expect( await seesMarker( page ) ).toBe( false );
		await page.goto( '/' );
		await Promise.all( [ page.waitForNavigation(), page.locator( '#wp-admin-bar-perfconflict-end' ).getByRole( 'menuitem' ).click() ] );
		expect( await seesMarker( page ) ).toBe( true );
		expectEnded();
	} );

	test( 'the end URL ends it with no screen', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: marker', 'off' );
		await page.goto( '/?perfconflict_end=1' );
		expect( await seesMarker( page ) ).toBe( true );
		expectEnded();
	} );

	test( 'logging out ends it', async ( { browser } ) => {
		// Its own login: logging out ends that login for good, and the other tests share the stored one.
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, 'admin', 'password' );
		await startByHand( page );
		expect( sessionCount() ).toBe( 1 );
		await page.goto( '/wp-login.php?action=logout' );
		await page.getByRole( 'link', { name: /log out/i } ).click();
		await page.waitForURL( /loggedout=true/ );
		expectEnded();
		await context.close();
	} );

	test( 'an expired record loads the saved set on the next request', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: marker', 'off' );
		expect( await seesMarker( page ) ).toBe( false );

		testsCli(
			'wp eval \'$s = get_option( "perfconflict_sessions" ); foreach ( $s as $k => $r ) { $s[ $k ]["expires"] = time() - 1; } update_option( "perfconflict_sessions", $s, false );\' --skip-plugins --skip-themes'
		);
		expect( await seesMarker( page ) ).toBe( true );

		await page.goto( SCREEN );
		expectEnded();
	} );

	test( 'a fatal ends it, the next request is normal, and the screen gives the hint', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: fatal', 'off' );
		await toggle( page, 'Fixture: fatal', 'on' );

		// Off again right after the one request under test, or every visitor's request would fatal too.
		setFatal( true );
		const fatal = await page.goto( '/wp-admin/' );
		setFatal( false );
		expect( fatal?.status() ).toBe( 500 );

		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.perfconflict-banner' ) ).toHaveCount( 0 );
		expectEnded();

		await page.goto( SCREEN );
		const content = page.locator( '#wpbody-content' );
		await expect( content ).toContainText( 'A fatal error ended the test' );
		await expect( content ).toContainText( `The last plugin you turned on was ${ FATAL }` );
		expectEnded();
	} );

	test( 'an editor logged in during the test never sees the banner', async ( { browser, page } ) => {
		await startByHand( page );
		const editor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const editorPage = await editor.newPage();
		await submitLoginForm( editorPage, EDITOR, EDITOR_PASSWORD );
		for ( const path of [ '/wp-admin/index.php', '/wp-admin/edit.php', '/wp-admin/profile.php' ] ) {
			await editorPage.goto( path );
			await expect( editorPage.locator( '.perfconflict-banner' ), path ).toHaveCount( 0 );
		}
		await editorPage.goto( '/' );
		await expect( editorPage.locator( '#wp-admin-bar-perfconflict-end' ) ).toHaveCount( 0 );
		await editor.close();

		await page.goto( '/wp-admin/index.php' );
		await clickBannerButton( page, 'End test' );
		expectEnded();
	} );
} );
