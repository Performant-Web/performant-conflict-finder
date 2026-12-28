import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';

const SLUG = 'performant-plugin-conflict-finder';
// The plugin's file, as WordPress keys it. The Plugins screen's data-slug and the test utils' plugin map are
// both built from the plugin's name, and the name is not always the slug ("… for WooCommerce").
const PLUGIN = `${ SLUG }/${ SLUG }`;

/**
 * Mark core's plugin update check as just done, for the plugins installed now. Without it, every load of the
 * Plugins screen asks api.wordpress.org (core keeps `checked` only from an answer), and where outbound
 * connections hang that costs twice 3 s per load (HTTPS, then HTTP): the Activate click and its redirect
 * then outlast the click's timeout. Nothing is sent anywhere.
 */
function markUpdateCheckDone(): void {
	testsCli(
		`wp eval 'require_once ABSPATH . "wp-admin/includes/plugin.php"; $c = array(); foreach ( get_plugins() as $f => $p ) { $c[ $f ] = $p["Version"]; } set_site_transient( "update_plugins", (object) array( "last_checked" => time(), "checked" => $c, "response" => array(), "translations" => array(), "no_update" => array() ) );' --skip-plugins --skip-themes`
	);
}

test.describe( 'Smoke', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils
			.rest( { method: 'PUT', path: `/wp/v2/plugins/${ PLUGIN }`, data: { status: 'inactive' } } )
			.catch( () => {} );
		markUpdateCheckDone();
		clearDebugLog();
	} );

	test( 'activates from the Plugins screen with a clean debug.log', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		const row = page.locator( `tr[data-plugin="${ PLUGIN }.php"]` );
		await expect( row ).toBeVisible();

		await row.getByRole( 'link', { name: /^Activate/ } ).click();
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }.php"].active` ) ).toBeVisible();

		// Load a few screens so anything we hook into runs at least once.
		for ( const screen of [ 'index.php', 'plugins.php', 'tools.php', 'options-general.php' ] ) {
			await admin.visitAdminPage( screen );
		}
		await page.goto( '/' );

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
