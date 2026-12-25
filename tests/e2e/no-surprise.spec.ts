import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { titleLab } from './utils/title-lab';
import { appliedTitle, checkNow, connectedSite, disconnectedSite, logCount, rest, setLab, startFromScreen, testRow } from './utils/run';

// SPEC §12 Must never 3: `_perftitle_title` changes only inside Start and Restore, each change has a log entry,
// and a Restore or Disconnect during a run is never overwritten by the run.
const TITLE = 'A title for the no-surprise spec';
const START = Date.UTC( 2026, 2, 2, 12 ) / 1000;

test.describe( 'The title changes only when the owner asks', () => {
	test.describe.configure( { timeout: 180_000 } );
	let pageId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		const created = await requestUtils.createPage( { title: 'No surprise page', content: 'No surprise.', status: 'publish' } );
		pageId = created.id;
		link = created.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		disconnectedSite();
		titleLab( 'off' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test.beforeEach( () => {
		connectedSite();
		setLab( { now: START, analytics: { clicks: 100, impressions: 2000 } } );
	} );

	test( 'checks leave the title alone; Restore during a run is not overwritten', async ( { page } ) => {
		await startFromScreen( page, link, TITLE );
		const id = Number( testRow().id );
		expect( appliedTitle( pageId ) ).toBe( TITLE );
		expect( logCount() ).toBe( 1 );

		setLab( { now: START, inspect: 'no-crawl' } );
		checkNow();
		checkNow();
		expect( appliedTitle( pageId ) ).toBe( TITLE );
		expect( logCount() ).toBe( 1 );

		expect( ( await rest( page.request, 'POST', `/tests/${ id }/restore` ) ).status ).toBe( 200 );
		expect( appliedTitle( pageId ) ).toBe( '' );
		expect( logCount() ).toBe( 2 );

		// A check after the Restore finds nothing to run and writes nothing.
		checkNow();
		const row = testRow( id );
		expect( [ row.state, row.stop_reason, row.applied ] ).toEqual( [ 'stopped', 'owner', '0' ] );
		expect( appliedTitle( pageId ) ).toBe( '' );
		expect( logCount() ).toBe( 2 );
	} );

	test( 'Disconnect during a run stops it and the run never changes the title', async ( { page } ) => {
		await startFromScreen( page, link, TITLE + ' two' );
		const id = Number( testRow().id );
		const before = logCount();

		expect( ( await rest( page.request, 'DELETE', '/google/key' ) ).status ).toBe( 200 );
		const row = testRow( id );
		expect( [ row.state, row.stop_reason ] ).toEqual( [ 'stopped', 'disconnected' ] );
		// The page still shows its test title, as before, until the owner chooses (SPEC F1).
		expect( appliedTitle( pageId ) ).toBe( TITLE + ' two' );
		// Disconnect logs exactly the stopped line; the check that follows writes none (SPEC F4).
		expect( logCount() ).toBe( before + 1 );

		checkNow();
		expect( appliedTitle( pageId ) ).toBe( TITLE + ' two' );
		expect( logCount() ).toBe( before + 1 );
		await page.goto( '/wp-admin/' );
	} );
} );
