import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F12: a category archive can be tested; its applied title shows on page 1 only, the same to every visitor,
// and the screens name it "Shoes (Category archive)".
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
const NEW_TITLE = 'Shoes for Every Day';
const LABEL = 'Shoes (Category archive)';
const SEO_PLUGINS: Record< string, string > = { none: '', 'Yoast SEO': 'wordpress-seo', 'Rank Math': 'seo-by-rank-math' };

const titleOf = ( html: string ) => html.match( /<title[^>]*>(.*?)<\/title>/s )?.[ 1 ]?.replace( /&#8211;/g, '–' );

for ( const [ label, plugin ] of Object.entries( SEO_PLUGINS ) ) {
	test.describe( `Term archive (${ label })`, () => {
		let term = '';
		let posts: string[] = [];

		test.beforeAll( () => {
			if ( plugin ) {
				const out = wpCli( `plugin install ${ plugin } --activate 2>&1` );
				test.skip( ! wpCli( `plugin is-active ${ plugin } && echo yes` ).includes( 'yes' ), `cannot install ${ plugin }: ${ out.slice( 0, 120 ) }` );
			}
			titleLab( 'on' );
			wpCli( 'transient set perftitle_google_token lab-token 3000' );
			wpCli( 'option update perftitle_google_key placeholder' );
			wpCli( 'option update perftitle_google_property placeholder' );
			wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
			term = wpCli( 'term create category Shoes --slug=shoes --porcelain' ).trim();
			posts = [ 'Shoe one', 'Shoe two' ].map( ( title ) =>
				wpCli( `post create --post_status=publish --post_title='${ title }' --post_category=${ term } --porcelain` ).trim()
			);
			wpCli( 'option update posts_per_page 1' );
			// The dev site's stored rewrite rules can predate its permalink setting; without them /category/shoes/ is a 404.
			wpCli( 'rewrite flush' );
		} );

		test.afterAll( () => {
			wpCli( 'option update posts_per_page 10' );
			if ( posts.length ) {
				wpCli( `post delete ${ posts.join( ' ' ) } --force` );
			}
			if ( term ) {
				wpCli( `eval '\\Performant\\SeoTitleTesting\\Title\\Store::set_term( ${ term }, null );'` );
				wpCli( `term delete category ${ term }` );
			}
			wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
			wpCli( 'option delete perftitle_google_key' );
			wpCli( 'option delete perftitle_google_property' );
			wpCli( 'transient delete perftitle_google_token' );
			titleLab( 'off' );
			if ( plugin ) {
				wpCli( `plugin deactivate ${ plugin }` );
				wpCli( `plugin delete ${ plugin }` );
			}
		} );

		test( 'tests a category archive, page 1 only, and restores it', async ( { page, request } ) => {
			const get = async ( url: string, headers: Record< string, string > = {} ) => ( await request.get( url, { headers } ) ).text();
			const page1Before = titleOf( await get( '/category/shoes/' ) );
			const page2Before = titleOf( await get( '/category/shoes/page/2/' ) );
			expect( page1Before ).toContain( 'Shoes' );
			expect( page2Before ).toContain( 'Shoes' );

			await page.goto( SCREEN );
			await page.getByLabel( 'Page address or post ID' ).fill( `${ new URL( page.url() ).origin }/category/shoes/` );
			await page.getByLabel( 'Test title' ).fill( NEW_TITLE );
			const preview = page.waitForResponse( ( response ) => response.url().includes( 'preview' ) && 'POST' === response.request().method() );
			await page.getByRole( 'button', { name: 'Check page' } ).click();
			const found = await ( await preview ).json();
			expect( found.headline, JSON.stringify( found ).slice( 0, 300 ) ).toBe( LABEL );
			await expect( page.locator( '[data-perftitle-original]' ) ).toBeVisible();
			await page.getByRole( 'button', { name: 'Start test' } ).click();
			const row = page.locator( '#the-list tr' ).first();
			await expect( row ).toContainText( LABEL );

			expect( titleOf( await get( '/category/shoes/' ) ) ).toBe( NEW_TITLE );
			expect( titleOf( await get( '/category/shoes/', { 'User-Agent': 'Googlebot' } ) ) ).toBe( NEW_TITLE );
			expect( titleOf( await get( '/category/shoes/page/2/' ) ) ).toBe( page2Before );

			await page.locator( '#the-list tr' ).first().getByRole( 'link', { name: NEW_TITLE } ).click();
			await expect( page.locator( '.perftitle-titles' ) ).toContainText( LABEL );
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await page.getByRole( 'button', { name: 'Restore the original title' } ).click();
			await expect( page.locator( '#the-list tr' ).first() ).toContainText( 'Stopped by you' );
			expect( titleOf( await get( '/category/shoes/' ) ) ).toBe( page1Before );
		} );
	} );
}
