import { expect, type Page } from '@playwright/test';
import { testsCli } from './debug-log';

// Drives a test from Tools → Conflict Finder, as a tester would, for the specs of SPEC §12.
export const SCREEN = '/wp-admin/tools.php?page=performant-conflict-finder';
export const MARKER = 'perfconflict-fixture-marker';
const PLUGINS = 'wp-content/plugins';
const SOURCE = `${ PLUGINS }/performant-conflict-finder/tests/fixtures/plugins`;
const LOADER = 'wp-content/mu-plugins/performant-conflict-finder-loader.php';

/** Copy the fixture plugins (tests/fixtures/plugins) into the site and activate them with ours. */
export function activateFixtures( slugs: string[] ): void {
	for ( const slug of slugs ) {
		testsCli( `cp -r ${ SOURCE }/${ slug } ${ PLUGINS }/${ slug }` );
	}
	testsCli( `wp plugin activate ${ slugs.join( ' ' ) } performant-conflict-finder` );
}

/** Slugs perfconflict-gen-001 to perfconflict-gen-<count>, the names PluginFixtures::generate() uses. */
export function generatedSlugs( count: number ): string[] {
	return Array.from( { length: count }, ( _, i ) => `perfconflict-gen-${ String( i + 1 ).padStart( 3, '0' ) }` );
}

/** Write `count` empty plugins into the site, as PluginFixtures::generate() does, and activate them with the given fixtures and ours. */
export function generateFixtures( count: number, fixtures: string[] = [] ): void {
	const slugs = generatedSlugs( count );
	testsCli(
		`for s in ${ slugs.join( ' ' ) }; do mkdir -p ${ PLUGINS }/$s; ` +
			`printf '<?php\\n/**\\n * Plugin Name: Generated %s\\n * Version: 1.0.0\\n */\\n' "\${s##*-}" > ${ PLUGINS }/$s/$s.php; done`
	);
	activateFixtures( fixtures );
	testsCli( `wp plugin activate ${ slugs.join( ' ' ) }` );
}

/**
 * Remove the fixture plugins, our loader and what a test left in our options.
 * The last command fails the calling spec if the loader is still there: a wrong path in `rm -f` would
 * otherwise pass silently, which is how the #53 cleanup bug survived.
 */
export function removeFixtures( slugs: string[] ): void {
	testsCli(
		`wp plugin deactivate ${ slugs.join( ' ' ) } || true; wp plugin delete ${ slugs.join( ' ' ) } || true; ` +
			`rm -f ${ LOADER }; wp option delete perfconflict_last_result perfconflict_sessions || true; test ! -e ${ LOADER }`
	);
}

/** Open the screen and install (or update) the loader when it offers to. */
export async function installLoader( page: Page ): Promise< void > {
	await page.goto( SCREEN );
	const install = page.getByRole( 'button', { name: /^(Install|Update) the loader$/ } );
	if ( await install.count() ) {
		await Promise.all( [ page.waitForNavigation(), install.click() ] );
	}
}

/**
 * Click a button on the screen and wait for the page it sends us to. When the button is not there, say which page
 * we are on and what it shows: a CI log carries only this message, not the screenshot.
 * The wait is the config's action timeout unless `timeout` is given (only the self-check passes one, to stay fast).
 */
export async function clickToNavigate( page: Page, name: string, timeout?: number ): Promise< void > {
	const button = page.getByRole( 'button', { name } );
	try {
		await button.waitFor( { timeout } );
	} catch {
		const shown = ( await page.locator( 'body' ).innerText().catch( () => '(the page has no body)' ) ).replace( /\s+/g, ' ' ).slice( 0, 600 );
		throw new Error( `No "${ name }" button on ${ page.url() }. The page shows: ${ shown }` );
	}
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
}

/**
 * The shell command that removes a test user. On a network, `wp user delete` alone only takes the user off the
 * current site and the login stays taken, so a retried test could not create it again; --network removes it.
 */
export function deleteUserCommand( login: string ): string {
	return `wp user delete ${ login } --yes --network 2>/dev/null || wp user delete ${ login } --yes || true`;
}

/** Start a test, ticking "keep on" for each plugin named (its label starts with the name). */
export async function startTest( page: Page, keepOn: string[] = [] ): Promise< void > {
	await installLoader( page );
	for ( const name of keepOn ) {
		await page.getByRole( 'checkbox', { name: new RegExp( `^${ name }\\b` ) } ).check();
	}
	await clickToNavigate( page, 'Start the test' );
}

/** Whether the screen shows a step (a test is running). */
export async function onStep( page: Page ): Promise< boolean > {
	return ( await page.getByRole( 'heading', { name: /^Step \d+:/ } ).count() ) > 0;
}

/** Answer the current step from the screen. */
export async function answer( page: Page, label: 'Still broken' | 'Fixed' ): Promise< void > {
	await page.goto( SCREEN );
	const button = page.locator( '#wpbody-content' ).getByRole( 'button', { name: label } );
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
}

/** End the running test from the screen. */
export async function endTest( page: Page ): Promise< void > {
	await page.goto( SCREEN );
	const button = page.locator( '#wpbody-content' ).getByRole( 'button', { name: 'End test' } );
	await Promise.all( [ page.waitForNavigation(), button.click() ] );
	expect( await onStep( page ) ).toBe( false );
}

/** Whether the front end, loaded in this page's browser context, shows the marker fixture's comment. */
export async function seesMarker( page: Page ): Promise< boolean > {
	const front = await page.request.get( '/' );
	return ( await front.text() ).includes( `<!-- ${ MARKER } -->` );
}

/** An option's value, read with WP-CLI `wp option get --format=json`, skipping plugins so none can write. */
export function readOption( name: string ): unknown {
	return JSON.parse( testsCli( `wp option get ${ name } --format=json --skip-plugins --skip-themes` ) );
}

/** Start a test by hand from the screen, as a tester would. */
export async function startByHand( page: Page ): Promise< void > {
	await installLoader( page );
	await clickToNavigate( page, 'Start by hand' );
	await expect( page.getByRole( 'heading', { name: /^Testing by hand: \d+ of \d+ plugins on/ } ) ).toBeVisible();
}

/** Turn a plugin off or on in a manual test, by its name on the panel (for example "Fixture: marker"). */
export async function toggle( page: Page, name: string, to: 'off' | 'on' ): Promise< void > {
	await page.goto( SCREEN );
	const label = `Turn ${ to } ${ name }`;
	await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: label } ).click() ] );
}

/** The stored sessions option as one string (or "none" when it is not stored), read with plugins skipped. */
export function sessionsRaw(): string {
	return testsCli( 'wp option get perfconflict_sessions --format=json --skip-plugins --skip-themes || echo none' ).trim();
}

/** Whether the tests site is a multisite network. */
export function isMultisite(): boolean {
	return testsCli( 'wp eval "echo (int) is_multisite();" --skip-plugins --skip-themes' ).trim() === '1';
}

/** The stored active_plugins as one string, read with plugins skipped, to compare byte for byte. */
export function activePluginsRaw(): string {
	return testsCli( 'wp option get active_plugins --format=json --skip-plugins --skip-themes' ).trim();
}

/** How many session records are stored: zero when the option is not stored or empty. */
export function sessionCount(): number {
	const raw = sessionsRaw();
	return 'none' === raw ? 0 : Object.keys( JSON.parse( raw ) as object ).length;
}

/**
 * WordPress's stored active plugins whose file is on disk: `active_plugins`, plus `active_sitewide_plugins` on
 * multisite, read with plugins skipped so the read is the saved set and not a test's filtered one.
 */
export function storedActivePlugins(): string[] {
	const installed = new Set( testsCli( 'wp plugin list --field=file --skip-plugins --skip-themes' ).split( '\n' ).map( ( line ) => line.trim() ) );
	const stored = Object.values( readOption( 'active_plugins' ) as Record< string, string > );
	if ( isMultisite() ) {
		const network = testsCli( 'wp site option get active_sitewide_plugins --format=json --skip-plugins --skip-themes' );
		stored.push( ...Object.keys( JSON.parse( network ) as Record< string, number > ) );
	}
	return [ ...new Set( stored ) ].filter( ( file ) => installed.has( file ) );
}

/** The plugin files the stored session record (there is one test at a time in a spec) has switched off. */
export function sessionOff(): string[] {
	const records = Object.values( JSON.parse( sessionsRaw() ) as Record< string, { off: string[]; off_network: string[] } > );
	expect( records ).toHaveLength( 1 );
	return [ ...records[ 0 ].off, ...records[ 0 ].off_network ];
}
