import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F9: the posts page can be tested; its applied title shows on page 1 only, the same to every visitor.
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
const NEW_TITLE = 'New Blog Title';
const SEO_PLUGINS: Record< string, string > = { none: '', 'Yoast SEO': 'wordpress-seo', 'Rank Math': 'seo-by-rank-math' };

const titleOf = ( html: string ) => html.match( /<title[^>]*>(.*?)<\/title>/s )?.[ 1 ]?.replace( /&#8211;/g, '–' );

for ( const [ label, plugin ] of Object.entries( SEO_PLUGINS ) ) {
	test.describe( `Posts page (${ label })`, () => {
		let blog = '';
		let post = '';
		let front = '';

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
			blog = wpCli( "post create --post_type=page --post_status=publish --post_title='Blog' --post_name=blog --porcelain" ).trim();
			front = wpCli( "post create --post_type=page --post_status=publish --post_title='Front' --porcelain" ).trim();
			post = wpCli( "post create --post_status=publish --post_title='A post' --porcelain" ).trim();
			wpCli( `option update show_on_front page` );
			wpCli( `option update page_on_front ${ front }` );
			wpCli( `option update page_for_posts ${ blog }` );
			wpCli( 'option update posts_per_page 1' );
		} );

		test.afterAll( () => {
			wpCli( 'option update show_on_front posts' );
			wpCli( 'option delete page_on_front' );
			wpCli( 'option delete page_for_posts' );
			wpCli( 'option update posts_per_page 10' );
			if ( blog ) {
				wpCli( `post delete ${ blog } ${ front } ${ post } --force` );
			}
			wpCli( 'option delete perftitle_google_key' );
			wpCli( 'option delete perftitle_google_property' );
			wpCli( 'transient delete perftitle_google_token' );
			titleLab( 'off' );
			if ( plugin ) {
				wpCli( `plugin deactivate ${ plugin }` );
				wpCli( `plugin delete ${ plugin }` );
			}
		} );

		test( 'tests the posts page, page 1 only', async ( { page, request } ) => {
			wpCli( "post create --post_status=publish --post_title='Second post' --porcelain" );
			const get = async ( url: string, headers: Record< string, string > = {} ) => ( await request.get( url, { headers } ) ).text();
			const page2Before = titleOf( await get( '/blog/page/2/' ) );
			const frontBefore = titleOf( await get( '/' ) );
			const postBefore = titleOf( await get( `/?p=${ post }` ) );

			await page.goto( SCREEN );
			await page.getByLabel( 'Page address or post ID' ).fill( `${ new URL( page.url() ).origin }/blog/` );
			await page.getByLabel( 'Test title' ).fill( NEW_TITLE );
			await page.getByRole( 'button', { name: 'Check page' } ).click();
			await expect( page.locator( '[data-perftitle-original]' ) ).toBeVisible();
			await page.getByRole( 'button', { name: 'Start test' } ).click();
			const row = page.locator( '#the-list tr' ).first();
			await expect( row ).toContainText( 'Blog (posts page)' );

			expect( titleOf( await get( '/blog/' ) ) ).toBe( NEW_TITLE );
			expect( titleOf( await get( '/blog/', { 'User-Agent': 'Googlebot' } ) ) ).toBe( NEW_TITLE );
			await page.goto( '/blog/' );
			expect( await page.title() ).toBe( NEW_TITLE );
			expect( titleOf( await get( '/blog/page/2/' ) ) ).toBe( page2Before );
			expect( titleOf( await get( '/' ) ) ).toBe( frontBefore );
			expect( titleOf( await get( `/?p=${ post }` ) ) ).toBe( postBefore );

			await page.goto( SCREEN );
			await page.locator( '#the-list tr' ).first().getByRole( 'link', { name: NEW_TITLE } ).click();
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await page.getByRole( 'button', { name: 'Restore the original title' } ).click();
			await expect( page.locator( '#the-list tr' ).first() ).toContainText( 'Stopped by you' );
			expect( titleOf( await get( '/blog/' ) ) ).not.toBe( NEW_TITLE );
		} );
	} );
}
