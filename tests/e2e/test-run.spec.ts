import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';
import { SCREEN, appliedTitle, checkNow, connectedSite, disconnectedSite, setLab, startFromScreen, testRow } from './utils/run';

// SPEC §12 P1, F4, F5: from Start to `finished` with no step done by hand; the states follow F4 and the stored
// numbers equal the lab's. The lab's clock is fixed: started on 2026-03-02, crawled on the 3rd, so the test
// period is 2026-03-04 to 2026-03-17, and the check that finds it final runs on 2026-03-25.
const TITLE = 'A title for the test-run spec';
const START = Date.UTC( 2026, 2, 2, 12 ) / 1000;
const LATER = Date.UTC( 2026, 2, 25, 12 ) / 1000;
const NUMBERS = {
	page: { clicks: 100, impressions: 2500, position: 5.0 },
	rest: { clicks: 1000, impressions: 50000, position: 5.0 },
};

test.describe( 'A whole test, unattended', () => {
	test.describe.configure( { timeout: 180_000 } );
	let pageId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		connectedSite();
		const created = await requestUtils.createPage( { title: 'Test run spec page', content: 'Test run.', status: 'publish' } );
		pageId = created.id;
		link = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		disconnectedSite();
		titleLab( 'off' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test( 'waiting, measuring, finished, with the lab’s numbers', async ( { page } ) => {
		setLab( { now: START, analytics: { clicks: 100, impressions: 2000 } } );
		await startFromScreen( page, link, TITLE );
		const id = Number( testRow().id );
		expect( appliedTitle( pageId ) ).toBe( TITLE );

		// The page shows the title; Google has not crawled it yet.
		setLab( { now: START, inspect: 'no-crawl' } );
		checkNow();
		expect( testRow( id ).state ).toBe( 'waiting' );

		// The lab's Google crawled the page the day after it was seen.
		wpCli( `eval 'global $wpdb; $wpdb->update( $wpdb->prefix . "perftitle_tests", array( "seen_at" => "2026-03-02 12:00:00" ), array( "id" => ${ id } ) ); \\Performant\\SeoTitleTesting\\Tests::forget();'` );
		setLab( { now: START, inspect: 'crawl-after', seen_at: '2026-03-02 12:00:00' } );
		checkNow();
		const measuring = testRow( id );
		expect( measuring.state ).toBe( 'measuring' );
		expect( measuring.test_start ).toBe( '2026-03-04' );
		expect( measuring.test_end ).toBe( '2026-03-17' );

		// The period is over and final.
		setLab( { now: LATER, inspect: 'crawl-after', seen_at: '2026-03-02 12:00:00', query: 'numbers', numbers: NUMBERS } );
		checkNow();
		const done = testRow( id );
		expect( done.state ).toBe( 'finished' );
		expect( [ done.page_test_clicks, done.page_test_impr, done.rest_test_clicks, done.rest_test_impr ] ).toEqual( [ '100', '2500', '1000', '50000' ] );
		expect( [ done.page_base_clicks, done.page_base_impr, done.rest_base_clicks, done.rest_base_impr ] ).toEqual( [ '100', '2500', '1000', '50000' ] );
		expect( done.verdict ).toBeTruthy();
		expect( appliedTitle( pageId ) ).toBe( TITLE );

		await page.goto( SCREEN + `&test=${ id }` );
		await expect( page.locator( '.perftitle-result' ) ).toBeVisible();
		await expect( page.locator( '.perftitle-limits' ) ).toContainText( 'This compares two stretches of time' );
	} );
} );
