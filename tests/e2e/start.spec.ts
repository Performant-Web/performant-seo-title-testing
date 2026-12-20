import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// SPEC §8 F8, F2, F6: Tools → SEO Title Testing: check a page, start a test, open its panel, restore.
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
const TEST_TITLE = 'A title for the screen spec';

function titleOf( html: string ): string | undefined {
	// The entity for the dash is decoded as the browser would show it.
	return html.match( /<title[^>]*>(.*?)<\/title>/s )?.[ 1 ]?.replace( /&#8211;/g, '–' );
}

test.describe( 'Start, view and restore a test from the screen', () => {
	let pageId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		wpCli( 'option update perftitle_google_key placeholder' );
		wpCli( 'option update perftitle_google_property placeholder' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		const created = await requestUtils.createPage( { title: 'Screen spec page', content: 'Screen spec.', status: 'publish' } );
		pageId = created.id;
		link = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test( 'check, start, restore', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.getByText( 'No tests yet.' ) ).toBeVisible();

		await page.getByLabel( 'Page address or post ID' ).fill( link );
		await page.getByLabel( 'Test title' ).fill( TEST_TITLE );
		await page.getByRole( 'button', { name: 'Check page' } ).click();
		const original = await ( await page.request.get( link ) ).text();
		await expect( page.locator( '[data-perftitle-original]' ) ).toContainText( titleOf( original ) ?? 'missing' );

		await page.getByRole( 'button', { name: 'Start test' } ).click();
		const row = page.locator( '#the-list tr' ).first();
		await expect( row ).toContainText( TEST_TITLE );
		await expect( row ).toContainText( /Waiting for Google to re-read the page|Title not showing yet/ );
		expect( titleOf( await ( await page.request.get( link ) ).text() ) ).toBe( TEST_TITLE );

		await row.getByRole( 'link', { name: TEST_TITLE } ).click();
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.getByRole( 'button', { name: 'Restore the original title' } ).click();

		const after = page.locator( '#the-list tr' ).first();
		await expect( after ).toContainText( 'Stopped by you' );
		await expect( after.locator( '[data-colname="On the page now"]' ) ).toHaveText( 'Original title' );
		expect( titleOf( await ( await page.request.get( link ) ).text() ) ).toBe( titleOf( original ) );
	} );
} );
