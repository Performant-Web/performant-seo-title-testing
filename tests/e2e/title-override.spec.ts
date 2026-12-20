import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F3 (SPEC §8): the test title in <title>, the same for every visitor, and nothing else on the page changes.
const TEST_TITLE = 'Override Test Title';
const STORE = '\\Performant\\SeoTitleTesting\\Title\\Store';
const SEO_PLUGINS: Record< string, string > = { none: '', 'Yoast SEO': 'wordpress-seo', 'Rank Math': 'seo-by-rank-math' };

const titles = ( html: string ) => html.match( /<title[^>]*>.*?<\/title>/gs ) ?? [];
// The dev site runs Query Monitor, whose per-request data blob differs on every load; it is not part of the page.
const withoutTitle = ( html: string ) =>
	html.replace( /<title[^>]*>.*?<\/title>/s, '' ).replace( /^\s*var QueryMonitorData = .*$/m, '' );

for ( const [ label, plugin ] of Object.entries( SEO_PLUGINS ) ) {
	test.describe( `Title override (${ label })`, () => {
		let a = '';
		let b = '';

		test.beforeAll( () => {
			if ( plugin ) {
				const out = wpCli( `plugin install ${ plugin } --activate 2>&1` );
				test.skip( ! wpCli( `plugin is-active ${ plugin } && echo yes` ).includes( 'yes' ), `cannot install ${ plugin } from wordpress.org: ${ out.slice( 0, 120 ) }` );
			}
			a = wpCli( "post create --post_type=page --post_status=publish --post_title='Override A' --porcelain" ).trim();
			b = wpCli( "post create --post_type=page --post_status=publish --post_title='Override B' --porcelain" ).trim();
		} );

		test.afterAll( () => {
			if ( a ) {
				wpCli( `eval '${ STORE }::set( ${ a }, null );'` );
				wpCli( `post delete ${ a } ${ b } --force` );
			}
			if ( plugin ) {
				wpCli( `plugin deactivate ${ plugin }` );
				wpCli( `plugin delete ${ plugin }` );
			}
		} );

		test( 'shows the test title once, to everyone, and changes nothing else', async ( { request, page } ) => {
			const get = async ( url: string, headers: Record< string, string > = {} ) =>
				( await request.get( url, { headers } ) ).text();
			const beforeA = await get( `/?page_id=${ a }` );
			const beforeB = await get( `/?page_id=${ b }` );
			const beforeHome = await get( '/' );
			const beforeFeed = await get( '/?feed=rss2' );

			wpCli( `eval '${ STORE }::set( ${ a }, "${ TEST_TITLE }" );'` );

			const logged = await get( `/?page_id=${ a }` );
			expect( titles( logged ) ).toHaveLength( 1 );
			expect( logged ).toContain( `>${ TEST_TITLE }</title>` );
			expect( withoutTitle( logged ) ).toBe( withoutTitle( beforeA ) );

			const bot = await get( `/?page_id=${ a }`, { 'User-Agent': 'Googlebot' } );
			expect( withoutTitle( bot ) ).toBe( withoutTitle( logged ) );
			expect( titles( bot ) ).toEqual( titles( logged ) );

			// The page fixture is logged in as the administrator.
			await page.goto( `/?page_id=${ a }` );
			expect( await page.title() ).toBe( TEST_TITLE );

			expect( titles( await get( `/?page_id=${ b }` ) ) ).toEqual( titles( beforeB ) );
			expect( titles( await get( '/' ) ) ).toEqual( titles( beforeHome ) );
			expect( await get( '/?feed=rss2' ) ).not.toContain( TEST_TITLE );
			expect( beforeFeed ).not.toContain( TEST_TITLE );

			wpCli( `eval '${ STORE }::set( ${ a }, null );'` );
			expect( titles( await get( `/?page_id=${ a }` ) ) ).toEqual( titles( beforeA ) );
		} );
	} );
}
