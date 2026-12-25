import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { titleLab } from './utils/title-lab';
import { SCREEN, appliedTitle, connectedSite, dailyCheckScheduled, disconnectedSite, logCount, makeTest, rest, testRow, titleOf } from './utils/run';
import { wpCli } from './utils/debug-log';

// SPEC §12 F6: Keep and Restore, the prior_test_id chain, the 409 answers, a deleted post.
test.describe( 'Keep and restore', () => {
	test.describe.configure( { timeout: 180_000 } );
	let pageId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		connectedSite();
		const created = await requestUtils.createPage( { title: 'Keep restore page', content: 'Keep restore.', status: 'publish' } );
		pageId = created.id;
		link = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		disconnectedSite();
		titleLab( 'off' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test.beforeEach( () => {
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" ); delete_option( "perftitle_events" );\'' );
		wpCli( `post meta delete ${ pageId } _perftitle_title` );
	} );

	const shown = async ( request: import( '@playwright/test' ).APIRequestContext ) => titleOf( await ( await request.get( link ) ).text() );

	test( 'keep changes nothing on the page; stop applying restores the original', async ( { page } ) => {
		const original = await shown( page.request );
		const id = makeTest( pageId, { test_title: 'Title A', original_title: original ?? '' } );
		const before = logCount();

		await page.goto( `${ SCREEN }&test=${ id }` );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.getByRole( 'button', { name: 'Keep the test title' } ).click();
		await expect.poll( () => testRow( id ).decision ).toBe( 'kept' );
		// The screen reloads itself without ?test= after an action; wait for that navigation to land.
		await page.waitForURL( ( url ) => ! url.searchParams.has( 'test' ) );
		await page.goto( `${ SCREEN }&test=${ id }` );
		await expect( page.getByText( 'This title is shown while the plugin is active.' ) ).toBeVisible();
		expect( await shown( page.request ) ).toBe( 'Title A' );
		expect( logCount() ).toBe( before + 1 );

		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.getByRole( 'button', { name: 'Stop applying this title' } ).click();
		await expect.poll( () => testRow( id ).applied ).toBe( '0' );
		const row = testRow( id );
		expect( [ row.decision, row.applied ] ).toEqual( [ 'restored', '0' ] );
		expect( appliedTitle( pageId ) ).toBe( '' );
		expect( await shown( page.request ) ).toBe( original );
		expect( logCount() ).toBe( before + 2 );
	} );

	test( 'the prior_test_id chain', async ( { page } ) => {
		const one = makeTest( pageId, { test_title: 'Title B', decision: 'kept', applied: 1 } );
		const two = makeTest( pageId, { test_title: 'Title C', prior_test_id: one, started_at: '2026-03-20 10:00:00' } );
		expect( appliedTitle( pageId ) ).toBe( 'Title C' );

		// Restoring #2 gives back #1's title.
		expect( ( await rest( page.request, 'POST', `/tests/${ two }/restore` ) ).status ).toBe( 200 );
		expect( appliedTitle( pageId ) ).toBe( 'Title B' );
		expect( [ testRow( one ).applied, testRow( two ).applied ] ).toEqual( [ '1', '0' ] );

		// Kept instead: #1 stops being applied and reads "Replaced by test #2".
		wpCli( `eval 'global $wpdb; $t = $wpdb->prefix . "perftitle_tests"; $wpdb->update( $t, array( "applied" => 0 ), array( "id" => ${ one } ) ); $wpdb->update( $t, array( "applied" => 1, "decision" => "" ), array( "id" => ${ two } ) ); \\Performant\\SeoTitleTesting\\Title\\Store::set( ${ pageId }, "Title C" ); \\Performant\\SeoTitleTesting\\Tests::forget();'` );
		expect( ( await rest( page.request, 'POST', `/tests/${ two }/keep` ) ).status ).toBe( 200 );
		expect( testRow( one ).applied ).toBe( '0' );
		await page.goto( SCREEN );
		await expect( page.locator( '#the-list tr', { hasText: 'Title B' } ).locator( '[data-colname="On the page now"]' ) ).toHaveText( `Replaced by test #${ two }` );

		// Stop applying #2: the applied title is #1's again.
		expect( ( await rest( page.request, 'POST', `/tests/${ two }/restore` ) ).status ).toBe( 200 );
		expect( appliedTitle( pageId ) ).toBe( 'Title B' );
	} );

	test( 'a running test: restore stops it, keep and restore refuse where they should', async ( { page } ) => {
		const id = makeTest( pageId, { test_title: 'Title D', state: 'measuring', test_start: '2026-03-06', test_end: '2026-03-19' } );
		const kept = await rest( page.request, 'POST', `/tests/${ id }/keep` );
		expect( [ kept.status, kept.body.code ] ).toEqual( [ 409, 'perftitle_not_finished' ] );

		expect( ( await rest( page.request, 'POST', `/tests/${ id }/restore` ) ).status ).toBe( 200 );
		const row = testRow( id );
		expect( [ row.state, row.stop_reason, row.decision, row.applied ] ).toEqual( [ 'stopped', 'owner', 'restored', '0' ] );
		expect( appliedTitle( pageId ) ).toBe( '' );
		expect( dailyCheckScheduled() ).toBe( false );

		const again = await rest( page.request, 'POST', `/tests/${ id }/restore` );
		expect( [ again.status, again.body.code ] ).toEqual( [ 409, 'perftitle_not_applied' ] );
	} );

	test( 'a deleted post', async ( { page, requestUtils } ) => {
		const doomed = await requestUtils.createPage( { title: 'Doomed page', content: 'Doomed.', status: 'publish' } );
		const running = makeTest( doomed.id, { test_title: 'Title E', state: 'measuring', test_start: '2026-03-06', test_end: '2026-03-19' } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ doomed.id }`, params: { force: true } } );
		const row = testRow( running );
		expect( [ row.state, row.stop_reason, row.decision ] ).toEqual( [ 'stopped', 'page-gone', 'restored' ] );

		const other = await requestUtils.createPage( { title: 'Doomed page two', content: 'Doomed.', status: 'publish' } );
		const done = makeTest( other.id, { test_title: 'Title F', decision: 'kept', applied: 1 } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ other.id }`, params: { force: true } } );
		const finished = testRow( done );
		expect( [ finished.state, finished.applied, finished.decision ] ).toEqual( [ 'finished', '0', 'restored' ] );
		await page.goto( SCREEN );
		await expect( page.locator( '#the-list' ) ).toContainText( 'Title F' );
	} );
} );
