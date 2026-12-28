import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { SCREEN } from './utils/conflict-test';

// SPEC §12 F1: the loader's install, a foreign file of the same name, a read-only folder and a stale loader,
// as the tester sees them on Tools → Conflict Finder. "Written whole" (temporary file, then rename) is proven
// by LoaderInstallerTest; here we check the result.
const DIR = 'wp-content/mu-plugins';
const LOADER = `${ DIR }/performant-plugin-conflict-finder-loader.php`;
const ADMIN_POST = '/wp-admin/admin-post.php';
const FOREIGN_LINE = '// Somebody elses file with our name.';
const FOREIGN_NOTICE = 'A file with the loader\'s name is already in the must-use folder, and it is not ours. It was left as it is.';

const startButton = ( page: Page ) => page.getByRole( 'button', { name: 'Start the test' } );

/** The mode of mu-plugins (for example 755), or empty when the folder does not exist. */
function dirMode(): string {
	return testsCli( `stat -c %a ${ DIR } 2>/dev/null || true` ).trim();
}

/** Back to a clean state: no loader file, no stored loader version, no stray temporary file. */
function clean(): void {
	testsCli( `chmod 755 ${ DIR } 2>/dev/null || true; rm -f ${ LOADER } ${ LOADER }.tmp-*; wp option delete perfconflict_loader_version --skip-plugins --skip-themes || true` );
}

/** Click an install or update button, then wait for the redirect every outcome makes (Actions::finish). */
async function clickAndWaitForNotice( page: Page, name: string ): Promise< void > {
	await page.getByRole( 'button', { name } ).click();
	await page.waitForURL( /perfconflict_notice=/ );
}

/** The loader's text as the plugin would write it now. */
function expectedContents(): string {
	return testsCli( 'wp eval \'echo Performant\\ConflictFinder\\Loader\\LoaderFile::contents();\'' );
}

function fileText(): string {
	return testsCli( `cat ${ LOADER }` );
}

function fileExists(): boolean {
	return testsCli( `test -e ${ LOADER } && echo yes || echo no` ).trim() === 'yes';
}

test.describe( 'Loader install', () => {
	test.describe.configure( { timeout: 180_000 } );

	let originalMode = '';

	test.beforeAll( () => {
		testsCli( `mkdir -p ${ DIR }` );
		originalMode = dirMode();
	} );
	test.beforeEach( () => {
		clean();
	} );
	test.afterAll( () => {
		// Leave the loader installed and current, as the other specs expect, and the folder as it was.
		testsCli( `chmod ${ originalMode } ${ DIR }` );
		clean();
		testsCli( 'wp eval \'Performant\\ConflictFinder\\Loader\\LoaderInstaller::install();\'' );
		expect( fileExists(), 'the loader is left installed' ).toBe( true );
		expect( fileText() ).toBe( expectedContents() );
		expect( dirMode(), 'mu-plugins has its original mode' ).toBe( originalMode );
	} );

	test( 'install writes the file, shows its path and enables the start', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( startButton( page ) ).toBeDisabled();
		await clickAndWaitForNotice( page, 'Install the loader' );

		expect( fileText() ).toBe( expectedContents() );
		await expect( page.getByText( /The loader is installed at / ) ).toContainText( LOADER );
		await expect( page.getByText( 'Ready', { exact: true } ) ).toBeVisible();
		await expect( startButton( page ) ).toBeEnabled();
	} );

	test( 'a foreign file of the same name is not overwritten', async ( { page } ) => {
		// The screen offers no button for a foreign file, so take a valid nonce while the loader is missing.
		await page.goto( SCREEN );
		const form = page.locator( 'form', { has: page.locator( 'input[name="action"][value="perfconflict_install"]' ) } );
		const nonce = await form.locator( 'input[name="_wpnonce"]' ).inputValue();

		testsCli( `printf '<?php\\n%s\\n' '${ FOREIGN_LINE }' > ${ LOADER }` );
		const before = fileText();
		expect( before ).toContain( FOREIGN_LINE );

		const response = await page.context().request.post( ADMIN_POST, {
			form: { action: 'perfconflict_install', _wpnonce: nonce },
			maxRedirects: 0,
		} );
		expect( response.headers().location ?? '' ).toContain( 'perfconflict_notice=foreign' );
		expect( fileText(), 'the foreign file is byte for byte as it was' ).toBe( before );

		await page.goto( `${ SCREEN }&perfconflict_notice=foreign` );
		await expect( page.locator( '.notice' ).getByText( FOREIGN_NOTICE ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: /^(Install|Update) the loader$/ } ) ).toHaveCount( 0 );
		await expect( startButton( page ) ).toBeDisabled();
		expect( fileText() ).toBe( before );
	} );

	test( 'a read-only folder shows the text to place by hand and writes nothing', async ( { page } ) => {
		await page.goto( SCREEN );
		try {
			testsCli( `chmod 555 ${ DIR }` );
			await clickAndWaitForNotice( page, 'Install the loader' );

			// chmod 555 stops only a non-root writer. If this user is root, the write would succeed and this fails here.
			expect( testsCli( 'id -u' ).trim(), 'the web user is not root, so the read-only folder blocks the write' ).not.toBe( '0' );
			expect( fileExists(), 'no loader file was written' ).toBe( false );
			expect( testsCli( `ls ${ DIR } | grep -c 'tmp-' || true` ).trim(), 'no temporary file was left' ).toBe( '0' );

			await expect( page.getByText( 'The must-use folder can\'t be written to.' ) ).toBeVisible();
			await expect( page.locator( '.notice textarea' ) ).toHaveValue( expectedContents() );
			await expect( page.getByText( /^Save this as .*performant-plugin-conflict-finder-loader\.php to install it by hand\.$/ ) ).toBeVisible();
			await expect( startButton( page ) ).toBeDisabled();
		} finally {
			testsCli( `chmod ${ originalMode } ${ DIR }` );
		}
		expect( dirMode() ).toBe( originalMode );
	} );

	test( 'a stale loader is detected and updated', async ( { page } ) => {
		await page.goto( SCREEN );
		await clickAndWaitForNotice( page, 'Install the loader' );
		await expect( page.getByText( 'Ready', { exact: true } ) ).toBeVisible();

		// Preflight compares the version line in the file with the plugin's fingerprint.
		testsCli( `sed -i -E "s/(PERFCONFLICT_LOADER_VERSION', ')[0-9a-f]{12}/\\1000000000000/" ${ LOADER }` );
		expect( fileText() ).toContain( '000000000000' );

		await page.goto( SCREEN );
		await expect( page.getByText( 'Loader out of date', { exact: true } ) ).toBeVisible();
		await expect( startButton( page ) ).toBeDisabled();
		await clickAndWaitForNotice( page, 'Update the loader' );

		expect( fileText() ).toBe( expectedContents() );
		await page.goto( SCREEN );
		await expect( page.getByText( 'Ready', { exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Update the loader' } ) ).toHaveCount( 0 );
	} );
} );
