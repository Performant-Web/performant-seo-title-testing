import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F4, F5: a measuring test whose period is over; Check now reads the lab's numbers and the panel shows the result.
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';

test.describe( 'Check now shows the result', () => {
	let pageId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		wpCli( 'transient set perftitle_google_token lab-token 3000' );
		wpCli( 'option update perftitle_google_key placeholder' );
		wpCli( 'option update perftitle_google_property placeholder' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		const created = await requestUtils.createPage( { title: 'Result spec page', content: 'Result spec.', status: 'publish' } );
		pageId = created.id;
		const lab = JSON.stringify( {
			now: Date.UTC( 2026, 2, 30, 12 ) / 1000,
			query: 'numbers',
			numbers: {
				page: { clicks: 100, impressions: 2500, position: 5.0 },
				rest: { clicks: 1000, impressions: 50000, position: 5.0 },
			},
		} );
		wpCli( `option update perftitle_lab '${ lab }' --format=json` );
		wpCli(
			`eval '\\Performant\\SeoTitleTesting\\Title\\Store::set( ${ pageId }, "New" ); \\Performant\\SeoTitleTesting\\Lifecycle::ensure(); \\Performant\\SeoTitleTesting\\Tests::create( array( "post_id" => ${ pageId }, "url" => get_permalink( ${ pageId } ), "original_title" => "Old", "test_title" => "New", "length_days" => 14, "state" => "measuring", "applied" => 1, "started_at" => "2026-02-20 10:00:00", "seen_at" => "2026-02-21 10:00:00", "crawl_at" => "2026-03-05 06:30:00", "baseline_start" => "2026-02-06", "baseline_end" => "2026-02-19", "test_start" => "2026-03-06", "test_end" => "2026-03-19" ) );'`
		);
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		wpCli( 'transient delete perftitle_google_token' );
		titleLab( 'off' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test( 'measuring, Check now, result', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.locator( '#the-list tr' ).first().getByRole( 'link', { name: 'New' } ).click();
		await expect( page.getByText( 'Google re-read the page on' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.locator( '.perftitle-result' ) ).toBeVisible( { timeout: 60000 } );
		await expect( page.locator( '.perftitle-result table' ) ).toBeVisible();
		await expect( page.locator( '.perftitle-limits' ) ).toContainText( 'This compares two stretches of time' );

		// Release read (#105): on a 390 px phone the eight-column numbers table scrolls inside its box; the page keeps its width.
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.reload();
		await expect( page.locator( '.perftitle-result table' ) ).toBeVisible();
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBeLessThanOrEqual( 390 );
	} );
} );
