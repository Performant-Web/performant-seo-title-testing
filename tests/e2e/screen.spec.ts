import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, wpCli } from './utils/debug-log';
import { SCREEN, clearTests, connectedSite, disconnectedSite } from './utils/run';

// SPEC §12 F8, §8 F8: with 500 tests (tests/fixtures/tests/seed.php) the Tests tab shows 20 rows, newest first, and 25 pages.
// The 300 ms server time is recorded here (perf-mu-plugin) and judged by the nightly (DECISIONS row 109).
const SEED = 'eval-file wp-content/plugins/performant-seo-title-testing/tests/fixtures/tests/seed.php';

test.describe( 'The Tests tab with 500 tests', () => {
	test.beforeAll( () => {
		connectedSite();
		wpCli( SEED );
		perfHarness( 'on' );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		wpCli( `${ SEED } clear` );
		clearTests();
		disconnectedSite();
	} );

	test( 'renders 20 rows, newest first, in 25 pages', async ( { page } ) => {
		await page.setExtraHTTPHeaders( { 'X-Perftitle-Perf': '1' } );
		await page.goto( SCREEN );
		await page.setExtraHTTPHeaders( {} );

		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 20 );
		await expect( page.locator( '#the-list tr' ).first() ).toContainText( 'Test title 0' );
		await expect( page.locator( '#the-list tr' ).nth( 1 ) ).toContainText( 'Test title 1' );
		await expect( page.locator( '.tablenav-pages' ).first() ).toContainText( '500 items' );
		await expect( page.locator( '.tablenav-pages .total-pages' ).first() ).toHaveText( '25' );
		await expect( page.locator( '[data-perftitle-status]' ) ).toBeVisible();
		await expect( page.locator( '.subsubnav, .subsubsub' ).first() ).toContainText( 'All (500)' );

		const samples = Object.entries( perfSamples() ).filter( ( [ uri ] ) => uri.includes( 'performant-seo-title-testing' ) );
		expect( samples.length ).toBeGreaterThan( 0 );
		test.info().annotations.push( { type: 'screen-500', description: JSON.stringify( samples ) } );

		await page.goto( SCREEN + '&paged=25' );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 20 );
		await expect( page.locator( '#the-list tr' ).last() ).toContainText( 'Test title 499' );
	} );

	test( 'a state filter narrows the list', async ( { page } ) => {
		await page.goto( SCREEN + '&state=measuring' );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
	} );
} );
