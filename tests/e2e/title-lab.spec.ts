import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// The title lab (SPEC §12): one published page per case, each named by the post meta `_perftitle_lab`.
const CASES = [ 'noindex', 'canonical', 'no-title', 'stale', 'late-title' ] as const;
const OTHER = 'https://example.com/the-other-address/';
const ids: Record< string, string > = {};

function html( request: { get: ( url: string ) => Promise< { text: () => Promise< string > } > }, name: string ) {
	return request.get( `/?page_id=${ ids[ name ] }` ).then( ( response ) => response.text() );
}

function titleOf( page: string ): string | undefined {
	return page.match( /<title[^>]*>(.*?)<\/title>/s )?.[ 1 ];
}

test.describe( 'Title lab', () => {
	test.beforeAll( () => {
		titleLab( 'on' );
		for ( const name of CASES ) {
			ids[ name ] = wpCli( `post create --post_type=page --post_status=publish --post_title='Lab ${ name }' --porcelain` ).trim();
			wpCli( `post meta add ${ ids[ name ] } _perftitle_lab ${ name }` );
		}
		wpCli( `post meta add ${ ids.canonical } _perftitle_lab ${ OTHER }` );
	} );

	test.afterAll( () => {
		titleLab( 'off' );
		wpCli( `post delete ${ Object.values( ids ).join( ' ' ) } --force` );
	} );

	test( 'each case shows on its page', async ( { request } ) => {
		expect( await html( request, 'noindex' ) ).toMatch( /<meta name="robots" content="noindex">/ );
		expect( await html( request, 'canonical' ) ).toContain( `<link rel="canonical" href="${ OTHER }"` );
		expect( await html( request, 'no-title' ) ).not.toMatch( /<title/i );
		expect( await html( request, 'late-title' ) ).toMatch( /<title[^>]*>Lab Late Title<\/title>/ );
	} );

	test( 'stale serves the first HTML after the title is edited', async ( { request } ) => {
		const first = await html( request, 'stale' );
		expect( first ).toContain( 'Lab stale' );
		wpCli( `post update ${ ids.stale } --post_title='Lab edited'` );
		const again = await html( request, 'stale' );
		// Compared by title: other plugins add per-request markup (nonces, debug panels) to the copy.
		expect( titleOf( again ) ).toBe( titleOf( first ) );
		expect( again ).not.toContain( 'Lab edited' );
	} );

	test( 'the clock is fixed', () => {
		wpCli( `option update perftitle_lab '{"now":1772474400}' --format=json` );
		expect( wpCli( `eval 'echo Performant\\SeoTitleTesting\\Periods::today();'` ) ).toBe( '2026-03-02' );
	} );

	test( 'with the lab off, each page is WordPress\'s own again', async ( { request } ) => {
		titleLab( 'off' );
		expect( await html( request, 'noindex' ) ).not.toMatch( /<meta name="robots" content="noindex">/ );
		expect( await html( request, 'canonical' ) ).not.toContain( OTHER );
		expect( await html( request, 'no-title' ) ).toMatch( /<title/i );
		expect( await html( request, 'late-title' ) ).not.toContain( 'Lab Late Title' );
		const stale = await html( request, 'stale' );
		expect( stale ).toContain( 'Lab edited' );
	} );
} );
