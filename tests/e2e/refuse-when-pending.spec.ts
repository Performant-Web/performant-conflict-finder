import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { MARKER, SCREEN, activateFixtures, installLoader, removeFixtures, sessionsRaw } from './utils/conflict-test';

// SPEC §12 F3, first box: a pending plugin update disables the start, with the reason and a link to the
// Updates screen. The database-upgrade case stays in PHPUnit (PreflightTest): a single site redirects every
// admin screen to upgrade.php while db_version differs, so a browser cannot reach this screen then.
const MARKER_FILE = `${ MARKER }/${ MARKER }.php`;
const ADMIN_POST = '/wp-admin/admin-post.php';
const REASON = 'A plugin update is waiting. Update first, so the test runs on the plugins you will keep.';
const STATUS = 'Not safe to test: updates pending';

/**
 * Put one pending update in the site transient WordPress reads (update_plugins), with last_checked set so
 * WordPress does not go to the outside to refresh it. Nothing is sent anywhere.
 */
function seedPendingUpdate(): void {
	testsCli(
		`wp eval '$u = (object) array( "last_checked" => time(), "checked" => array(), "response" => array( "${ MARKER_FILE }" => (object) array( "slug" => "${ MARKER }", "plugin" => "${ MARKER_FILE }", "new_version" => "99.0.0" ) ) ); set_site_transient( "update_plugins", $u );' --skip-plugins --skip-themes`
	);
}

/** Delete the site transient: on a single site it is stored as the option update_plugins, which `wp transient` does not reach. */
function clearUpdates(): void {
	testsCli( `wp eval 'delete_site_transient( "update_plugins" );' --skip-plugins --skip-themes` );
}

/** The nonce of the start form, read from the page as the tester sees it. */
async function startNonce( page: Page ): Promise< string > {
	const form = page.locator( 'form', { has: page.locator( 'input[name="action"][value="perfconflict_start"]' ) } );
	return form.locator( 'input[name="_wpnonce"]' ).inputValue();
}

test.describe( 'Refuse when pending', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		activateFixtures( [ MARKER ] );
	} );
	test.afterAll( () => {
		clearUpdates();
		removeFixtures( [ MARKER ] );
	} );

	test( 'a pending plugin update disables both starts, with the reason and a link; the control enables them again', async ( { page } ) => {
		await installLoader( page );
		seedPendingUpdate();
		try {
			await page.goto( SCREEN );

			await expect( page.getByText( STATUS, { exact: true } ) ).toBeVisible();
			await expect( page.getByRole( 'button', { name: 'Start the test' } ) ).toBeDisabled();
			await expect( page.getByRole( 'button', { name: 'Start by hand' } ) ).toBeDisabled();
			// The reason is listed with its link, and shown beside both start buttons.
			await expect( page.locator( '#wpbody-content li', { hasText: REASON } ) ).toHaveCount( 1 );
			await expect( page.locator( '#wpbody-content li', { hasText: REASON } ).getByRole( 'link', { name: 'Go to Updates' } ) ).toHaveAttribute( 'href', /update-core\.php/ );
			await expect( page.locator( '#wpbody-content span', { hasText: REASON } ) ).toHaveCount( 2 );

			// A start sent anyway, with a valid nonce, is refused: a notice and no session.
			const before = sessionsRaw();
			const nonce = await startNonce( page );
			const response = await page.context().request.post( ADMIN_POST, {
				form: { action: 'perfconflict_start', _wpnonce: nonce },
				maxRedirects: 0,
			} );
			expect( response.status(), 'the refused start is redirected back to the screen' ).toBe( 302 );
			expect( response.headers().location ?? '', 'the refused start reports not_safe' ).toContain( 'perfconflict_notice=not_safe' );
			expect( sessionsRaw(), 'the refused start left the sessions as they were' ).toBe( before );

			// Control: with no pending update, the same screen enables both starts, so the disabled state comes from the update.
			clearUpdates();
			await page.goto( SCREEN );
			await expect( page.getByRole( 'button', { name: 'Start the test' } ) ).toBeEnabled();
			await expect( page.getByRole( 'button', { name: 'Start by hand' } ) ).toBeEnabled();
			await expect( page.getByText( STATUS, { exact: true } ) ).toHaveCount( 0 );
		} finally {
			clearUpdates();
		}
	} );
} );
