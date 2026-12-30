import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { MARKER, activateFixtures, answer, onStep, removeFixtures, seesMarker, sessionsRaw, startByHand, startTest, toggle } from './utils/conflict-test';

// SPEC §8 F5 and F8: every fact in the plain-text note equals its source on the site and the clicks made.
const FIXTURES = [ MARKER, 'perfconflict-fixture-base', 'perfconflict-fixture-addon' ];
const SKIP = '--skip-plugins --skip-themes';

type Session = { step?: number; off: string[]; off_network: string[]; toggles?: { n: number; file: string; to: string; moved?: string[] }[] };

/** A WP-CLI value, trimmed. */
function cli( command: string ): string {
	return testsCli( command ).trim();
}

/** The one stored session (there is one test at a time in this spec). */
function session(): Session {
	const records = Object.values( JSON.parse( sessionsRaw() ) as Record< string, Session > );
	expect( records ).toHaveLength( 1 );
	return records[ 0 ];
}

/** "Name version" of a plugin file, from `wp plugin get`. */
function label( file: string ): string {
	const slug = file.split( '/' )[ 0 ];
	return `${ cli( `wp plugin get ${ slug } --field=title ${ SKIP }` ) } ${ cli( `wp plugin get ${ slug } --field=version ${ SKIP }` ) }`;
}

/** The name alone, as the by-hand lines show it. */
function nameOf( file: string ): string {
	return cli( `wp plugin get ${ file.split( '/' )[ 0 ] } --field=title ${ SKIP }` );
}

async function noteOf( page: Page ): Promise< string > {
	return page.getByLabel( 'Plain-text note for a support request' ).inputValue();
}

/** Scheme, host and port of the home option: the site line states nothing past it. */
function siteLine(): string {
	const url = new URL( cli( `wp option get home ${ SKIP }` ) );
	return `${ url.protocol }//${ url.host }`;
}

function expectVersionsAndSite( note: string ): void {
	const wp = cli( 'wp core version' );
	const php = cli( 'wp eval "echo PHP_VERSION;"' );
	const ours = cli( 'wp plugin get performant-conflict-finder --field=version' );
	expect( note ).toMatch( new RegExp( `^WordPress ${ wp.replace( /\./g, '\\.' ) }, PHP ${ php.replace( /\./g, '\\.' ) }, Performant Conflict Finder ${ ours.replace( /\./g, '\\.' ) }(, multisite)?$`, 'm' ) );
	expect( note.split( '\n' ) ).toContain( `Site: ${ siteLine() }` );
	expect( note ).not.toContain( '@' );
	expect( note ).not.toContain( 'wp-content' );
	for ( const url of note.match( /[a-z][a-z0-9+.-]*:\/\/\S+/gi ) ?? [] ) {
		expect( url, 'a URL in the note' ).toBe( siteLine() );
	}
}

test.describe( 'Note accuracy', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => activateFixtures( FIXTURES ) );
	test.afterAll( () => removeFixtures( FIXTURES ) );

	test( 'the automatic note states the real versions, culprit and steps', async ( { page } ) => {
		await startTest( page );
		const recorded: string[] = [];
		for ( let guard = 0; guard < 20 && ( await onStep( page ) ); guard++ ) {
			const current = session();
			const said = ( await seesMarker( page ) ) ? 'Still broken' : 'Fixed';
			const off = 0 === current.step ? `all optional plugins (${ [ ...current.off, ...current.off_network ].length })` : [ ...current.off, ...current.off_network ].map( label ).join( ', ' );
			recorded.push( `${ current.step }. Off: ${ off }. Answer: ${ said }` );
			await answer( page, said );
		}
		expect( recorded.length ).toBeGreaterThan( 1 );

		const shown = ( await page.getByText( /^Found it: / ).first().innerText() ).trim();
		const note = await noteOf( page );
		expect( shown ).toBe( `Found it: ${ label( `${ MARKER }/${ MARKER }.php` ) }.` );
		expect( note.split( '\n' ) ).toContain( `Result: ${ shown }` );
		expectVersionsAndSite( note );

		const lines = note.split( '\n' );
		const steps = lines.slice( lines.indexOf( 'Steps:' ) + 1, lines.indexOf( 'Nothing on the site was changed.' ) );
		expect( steps ).toEqual( recorded );
	} );

	test( 'the by-hand note lists the toggles in the order pressed', async ( { page } ) => {
		await startByHand( page );
		await toggle( page, 'Fixture: marker', 'off' );
		await toggle( page, 'Fixture: base', 'off' );
		const stored = session().toggles ?? [];
		expect( stored.map( ( t ) => t.file ) ).toEqual( [ `${ MARKER }/${ MARKER }.php`, 'perfconflict-fixture-base/perfconflict-fixture-base.php' ] );
		expect( stored.map( ( t ) => t.n ) ).toEqual( [ ...stored.map( ( t ) => t.n ) ].sort( ( a, b ) => a - b ) );

		await Promise.all( [ page.waitForNavigation(), page.locator( '#perfconflict-mark' ).click() ] );
		const note = await page.locator( '#perfconflict-note' ).inputValue();
		expectVersionsAndSite( note );

		const expected = stored.map( ( t ) => {
			const also = ( t.moved ?? [] ).map( nameOf );
			return `${ t.n }. Turned ${ t.to } ${ nameOf( t.file ) }${ also.length ? ` (also: ${ also.join( ', ' ) })` : '' }`;
		} );
		const lines = note.split( '\n' );
		const listed = lines.slice( lines.indexOf( 'Toggles (by hand):' ) + 1, lines.indexOf( 'Nothing on the site was changed.' ) );
		expect( listed ).toEqual( expected );
	} );
} );
