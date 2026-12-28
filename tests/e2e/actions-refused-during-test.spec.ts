import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIResponse, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { MARKER, activePluginsRaw, endTest, installLoader, removeFixtures, startTest } from './utils/conflict-test';

// SPEC §12 F3, §6.6: during the tester's own test, each plugin, theme and core change sent to WordPress's
// own screens, with a valid nonce, is refused with "End the test first." and changes nothing.
const BASE = 'perfconflict-fixture-base';
const FIXTURES = [ MARKER, BASE ];
const MARKER_FILE = `${ MARKER }/${ MARKER }.php`;
const BASE_FILE = `${ BASE }/${ BASE }.php`;
const PLUGINS = 'wp-content/plugins';
const SOURCE = `${ PLUGINS }/performant-plugin-conflict-finder/tests/fixtures/plugins`;
// Never on wordpress.org's servers: the request must be refused before any download is tried.
const INSTALL_SLUG = 'perfconflict-not-a-real-plugin';
const USER = process.env.WP_USERNAME ?? 'admin';

/** Everything a refused request must leave alone, read with plugins skipped so none can write. */
function state(): Record< string, string > {
	const cli = ( command: string ) => testsCli( `${ command } --skip-plugins --skip-themes` ).trim();
	return {
		active_plugins: activePluginsRaw(),
		stylesheet: cli( 'wp option get stylesheet' ),
		template: cli( 'wp option get template' ),
		installed: cli( 'wp plugin list --field=name' ),
		version: cli( 'wp core version' ),
	};
}

/**
 * A nonce for the logged-in browser session. WordPress mixes the session token into a nonce, so WP-CLI makes
 * it for the same user with the browser's own logged-in cookie: it is the nonce the screen would print.
 */
async function nonceFor( page: Page, action: string ): Promise< string > {
	const cookie = ( await page.context().cookies() ).find( ( { name } ) => name.startsWith( 'wordpress_logged_in_' ) );
	expect( cookie, 'the browser is logged in' ).toBeTruthy();
	const value = encodeURIComponent( decodeURIComponent( cookie!.value ) );
	const php = `$_COOKIE[ LOGGED_IN_COOKIE ] = rawurldecode( "${ value }" ); echo wp_create_nonce( "${ action }" );`;
	return testsCli( `wp eval '${ php }' --user=${ USER } --skip-plugins --skip-themes` ).trim();
}

type Send = ( page: Page ) => Promise< APIResponse >;

/** The changing requests of the issue's Decisions, each sent as WordPress's own screen would send it. */
const REQUESTS: Record< string, Send > = {
	'activate a plugin': async ( page ) =>
		page.request.get( `/wp-admin/plugins.php?action=activate&plugin=${ encodeURIComponent( BASE_FILE ) }&_wpnonce=${ await nonceFor( page, `activate-plugin_${ BASE_FILE }` ) }`, { maxRedirects: 0 } ),
	'deactivate a plugin': async ( page ) =>
		page.request.get( `/wp-admin/plugins.php?action=deactivate&plugin=${ encodeURIComponent( MARKER_FILE ) }&_wpnonce=${ await nonceFor( page, `deactivate-plugin_${ MARKER_FILE }` ) }`, { maxRedirects: 0 } ),
	'delete a plugin': async ( page ) =>
		page.request.post( '/wp-admin/plugins.php', {
			form: { action: 'delete-selected', 'checked[]': BASE_FILE, verify: '1', _wpnonce: await nonceFor( page, 'bulk-plugins' ) },
			maxRedirects: 0,
		} ),
	'update a plugin': async ( page ) =>
		page.request.get( `/wp-admin/update.php?action=upgrade-plugin&plugin=${ encodeURIComponent( MARKER_FILE ) }&_wpnonce=${ await nonceFor( page, `upgrade-plugin_${ MARKER_FILE }` ) }`, { maxRedirects: 0 } ),
	'install a plugin': async ( page ) =>
		page.request.get( `/wp-admin/update.php?action=install-plugin&plugin=${ INSTALL_SLUG }&_wpnonce=${ await nonceFor( page, `install-plugin_${ INSTALL_SLUG }` ) }`, { maxRedirects: 0 } ),
	'switch the theme': async ( page ) => {
		const theme = testsCli( 'wp theme list --status=inactive --field=name --skip-plugins --skip-themes' ).trim().split( '\n' )[ 0 ];
		expect( theme, 'an installed theme that is not the active one' ).toBeTruthy();
		return page.request.get( `/wp-admin/themes.php?action=activate&stylesheet=${ encodeURIComponent( theme ) }&_wpnonce=${ await nonceFor( page, `switch-theme_${ theme }` ) }`, { maxRedirects: 0 } );
	},
	'update core': async ( page ) =>
		page.request.post( '/wp-admin/update-core.php?action=do-core-upgrade', {
			form: { version: '99.0', locale: 'en_US', upgrade: 'Update', _wpnonce: await nonceFor( page, 'upgrade-core' ) },
			maxRedirects: 0,
		} ),
};

test.describe( 'Plugin, theme and core changes during a test', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		// The marker is active (to deactivate and update); base is installed but inactive (to activate and delete).
		for ( const slug of FIXTURES ) {
			testsCli( `cp -r ${ SOURCE }/${ slug } ${ PLUGINS }/${ slug }` );
		}
		testsCli( `wp plugin activate ${ MARKER } performant-plugin-conflict-finder` );
	} );
	test.afterAll( () => {
		removeFixtures( FIXTURES );
	} );

	test( 'each change is refused with "End the test first." and nothing changes; after the test the same activation works', async ( { page } ) => {
		// The loader is a must-use plugin, so it is in the installed list: install it before reading that.
		await installLoader( page );
		const before = state();
		await startTest( page );

		try {
			for ( const [ what, send ] of Object.entries( REQUESTS ) ) {
				const response = await send( page );
				const body = await response.text();
				expect( response.status(), `${ what }: refused with 403` ).toBe( 403 );
				expect( body, `${ what }: says to end the test first` ).toContain( 'End the test first.' );
				expect( body, `${ what }: links to the exit` ).toMatch( /<a href="[^"]*\?perfconflict_end=1">End the test<\/a>/ );
			}
			expect( state(), 'nothing changed' ).toEqual( before );
		} finally {
			// Ends the test even when an assertion above failed, so the spec never leaves one running.
			await endTest( page );
		}

		// The control: the same activation, with a nonce made the same way, works once the test has ended.
		// Without it, every refusal above could come from a broken request rather than from the guard.
		const response = await REQUESTS[ 'activate a plugin' ]( page );
		expect( response.status(), 'the activation is accepted and redirected' ).toBe( 302 );
		try {
			expect( testsCli( `wp plugin is-active ${ BASE } --skip-plugins --skip-themes && echo yes || echo no` ).trim(), 'the control activated the plugin' ).toBe( 'yes' );
		} finally {
			testsCli( `wp plugin deactivate ${ BASE } --skip-plugins --skip-themes || true` );
		}
	} );
} );
