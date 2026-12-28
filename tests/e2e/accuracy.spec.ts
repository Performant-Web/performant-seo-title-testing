import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';
import { NS, SCREEN, clearTests, connectedSite, disconnectedSite, makeTest, setLab, testRow, type Row } from './utils/run';

// QUALITY §9 accuracy: what the screens say equals the source of truth on a known state.
// The Tests screen is compared with `wp performant-title list --format=json` (matched by test id),
// the result screen with the stored result row. The lab answers Google; nothing leaves the site.
const MONTHS = [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
const STATE_TEXT: Record< string, string > = { measuring: 'Measuring', finished: 'Finished' };
const VERDICT_TEXT: Record< string, string > = {
	'no-data': 'No Search Console data for this page',
	'too-little': 'Too little data to say',
	'position-moved': "The page's position changed, so the titles can't be compared",
	higher: 'Higher click-through rate with the test title',
	lower: 'Lower click-through rate with the test title',
	unclear: 'No clear difference',
};

/** `2026-02-20 10:00:00` (UTC, site time is UTC) in the format `F j, Y g:i a` the spec sets. */
function startedText( utc: string ): string {
	const [ date, time ] = utc.split( ' ' );
	const [ y, m, d ] = date.split( '-' ).map( Number );
	const h = Number( time.slice( 0, 2 ) );
	return `${ MONTHS[ m - 1 ] } ${ d }, ${ y } ${ h % 12 || 12 }:${ time.slice( 3, 5 ) } ${ h < 12 ? 'am' : 'pm' }`;
}

const rate = ( clicks: number, impr: number ) => ( impr > 0 ? `${ ( ( 100 * clicks ) / impr ).toFixed( 1 ) }%` : '—' );
const num = ( v: string | null ) => Number( v ).toLocaleString( 'en-US' );

test.describe( 'The screens say what the source of truth says', () => {
	test.describe.configure( { mode: 'serial' } );
	const pages: number[] = [];
	const links: string[] = [];
	let finishedId = 0;
	let measuringId = 0;
	let stoppedId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		connectedSite();
		wpCli( 'option update date_format "F j, Y"' );
		wpCli( 'option update time_format "g:i a"' );
		for ( const n of [ 1, 2, 3 ] ) {
			const p = await requestUtils.createPage( { title: `Accuracy page ${ n }`, content: 'Accuracy.', status: 'publish' } );
			pages.push( p.id );
			links.push( p.link );
		}
		setLab( {
			now: Date.UTC( 2026, 2, 30, 12 ) / 1000,
			query: 'numbers',
			numbers: {
				page: { clicks: 120, impressions: 3000, position: 4.0 },
				rest: { clicks: 1000, impressions: 50000, position: 5.0 },
			},
		} );
		const dates = { baseline_start: '2026-02-06', baseline_end: '2026-02-19' };
		finishedId = makeTest( pages[ 0 ], {
			url: links[ 0 ],
			test_title: 'Accuracy finished', state: 'measuring', seen_at: '2026-02-21 10:00:00', crawl_at: '2026-03-05 06:30:00', test_start: '2026-03-06', test_end: '2026-03-19', ...dates,
		} );
		stoppedId = makeTest( pages[ 1 ], {
			url: links[ 1 ],
			test_title: 'Accuracy stopped', state: 'stopped', stop_reason: 'owner', decision: 'restored', applied: 0, started_at: '2026-01-10 08:05:00', finished_at: '2026-01-12 09:00:00', baseline_start: '2025-12-27', baseline_end: '2026-01-09',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'option delete date_format' );
		wpCli( 'option delete time_format' );
		disconnectedSite();
		titleLab( 'off' );
		for ( const id of pages ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } ).catch( () => {} );
		}
	} );

	test( 'the result screen equals the stored result row', async ( { page } ) => {
		await page.goto( `${ SCREEN }&test=${ finishedId }` );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.locator( '.perftitle-result table' ) ).toBeVisible( { timeout: 60000 } );

		const r = testRow( finishedId );
		expect( r.state ).toBe( 'finished' );
		expect( Number( r.page_base_impr ) ).toBeGreaterThan( 0 );
		await expect( page.locator( '.perftitle-result h3' ) ).toHaveText( VERDICT_TEXT[ String( r.verdict ) ] );

		const cells = async ( label: string ) => ( await page.locator( '.perftitle-result tbody tr', { has: page.getByRole( 'rowheader', { name: label } ) } ).locator( 'td' ).allTextContents() );
		const counts = ( k: string ) => {
			const out: string[] = [];
			for ( const p of [ 'base', 'test' ] ) {
				out.push( num( r[ `${ k }_${ p }_clicks` ] ), num( r[ `${ k }_${ p }_impr` ] ), rate( Number( r[ `${ k }_${ p }_clicks` ] ), Number( r[ `${ k }_${ p }_impr` ] ) ) );
			}
			return out;
		};
		expect( await cells( 'This page' ) ).toEqual( [ ...counts( 'page' ), Number( r.page_base_pos ).toFixed( 1 ), Number( r.page_test_pos ).toFixed( 1 ) ] );
		expect( await cells( 'Rest of the site' ) ).toEqual( [ ...counts( 'rest' ), '—', '—' ] );

		// One open test at a time: keep the finished one, then start the running one the next test lists.
		wpCli( `eval '${ NS }\\Tests::keep( ${ finishedId } );'` );
		measuringId = makeTest( pages[ 2 ], {
			url: links[ 2 ],
			test_title: 'Accuracy running', state: 'measuring', started_at: '2026-03-25 15:45:00', seen_at: '2026-03-26 10:00:00', crawl_at: '2026-03-27 06:30:00', baseline_start: '2026-03-11', baseline_end: '2026-03-24', test_start: '2026-03-28', test_end: '2026-04-10',
		} );
	} );

	test( 'the Tests screen rows equal wp performant-title list', async ( { page } ) => {
		const cli = JSON.parse( wpCli( 'performant-title list --format=json' ) ) as Row[];
		expect( cli.map( ( r ) => Number( r.id ) ).sort() ).toEqual( [ finishedId, measuringId, stoppedId ].sort() );

		await page.goto( SCREEN );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( cli.length );
		for ( const item of cli ) {
			const row = page.locator( '#the-list tr', { has: page.locator( `a[href*="test=${ item.id }"]` ) } );
			const state = item.state === 'stopped' ? ( { owner: 'Stopped by you' } as Record< string, string > )[ String( item.stop_reason ) ] : STATE_TEXT[ String( item.state ) ];
			expect( state, `no expected text for ${ item.state }/${ item.stop_reason }` ).toBeTruthy();
			await expect( row.locator( 'td.column-state' ) ).toHaveText( state );
			await expect( row.locator( 'td.column-test_title' ) ).toHaveText( String( item.test_title ) );
			await expect( row.locator( 'td.column-verdict' ) ).toHaveText( item.verdict ? VERDICT_TEXT[ String( item.verdict ) ] : '—' );
			await expect( row.locator( 'td.column-on_page' ) ).toHaveText( item.applied === '1' ? 'Test title' : 'Original title' );
			await expect( row.locator( 'td.column-started' ) ).toHaveText( startedText( String( item.started_at ) ) );
		}
	} );
} );
