import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F10, §12 Must never 7: the Find pages button on the Tests tab. The lab answers Google.
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
const SENTENCE = 'The pages of this site with the most clicks in the last 28 days, as Search Console reports them. This is not a list of pages to change.';

function setLab( lab: Record< string, unknown > ): void {
	wpCli( `option update perftitle_lab '${ JSON.stringify( lab ) }' --format=json` );
}

const clear403 = () => wpCli( `eval '\\Performant\\SeoTitleTesting\\Lifecycle::set_state( "google_403", null );'` );

test.describe( 'Find pages', () => {
	const ids: number[] = [];
	let rows: Array< { keys: string[]; clicks: number; impressions: number } > = [];
	let links: string[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		wpCli( 'transient set perftitle_google_token lab-token 3000' );
		wpCli( 'option update perftitle_google_key placeholder' );
		wpCli( 'option update perftitle_google_property placeholder' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		const open = await requestUtils.createPage( { title: 'Find spec open page', content: 'Open.', status: 'publish' } );
		const draft = await requestUtils.createPage( { title: 'Find spec draft', content: 'Draft.', status: 'draft' } );
		ids.push( open.id, draft.id );
		for ( let i = 0; i < 25; i++ ) {
			const created = await requestUtils.createPage( { title: `Find spec page ${ i }`, content: 'Page.', status: 'publish' } );
			ids.push( created.id );
			links.push( created.link );
		}
		const row = ( url: string, n: number ) => ( { keys: [ url ], clicks: 5000 - n, impressions: 90000 - n } );
		rows = [
			row( open.link, 0 ),
			row( draft.link, 1 ),
			row( 'https://elsewhere.example/page/', 2 ),
			...links.map( ( url, i ) => row( url, i + 3 ) ),
		];
		for ( let i = 0; i < 25; i++ ) {
			rows.push( row( `https://elsewhere.example/p${ i }/`, 40 + i ) );
		}
		// The open test, on the first page.
		setLab( { pages: rows, analytics: { clicks: 50, impressions: 900 } } );
		const started = wpCli( `eval '$r = \\Performant\\SeoTitleTesting\\Tests\\Starter::start( "${ open.id }", "Find spec test title", 14 ); echo is_wp_error( $r ) ? $r->get_error_message() : "ok";'` );
		expect( started ).toContain( 'ok' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		clear403();
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		wpCli( 'transient delete perftitle_google_token' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		titleLab( 'off' );
		for ( const id of ids ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } ).catch( () => {} );
		}
	} );

	test.beforeEach( () => {
		clear403();
		setLab( { pages: rows } );
	} );

	test( 'lists the pages, leaves three out, and Use this page fills the address', async ( { page } ) => {
		outboundLogger( 'on' );
		await page.goto( SCREEN );
		expect( outboundRequests() ).toEqual( [] );
		const listBefore = await page.locator( '#the-list' ).innerHTML();

		await page.getByRole( 'button', { name: 'Find pages' } ).click();
		const table = page.locator( '[data-perftitle-find-result] table' );
		await expect( table ).toBeVisible();
		await expect( page.getByText( SENTENCE ) ).toBeVisible();
		const body = table.locator( 'tbody tr' );
		await expect( body ).toHaveCount( 20 );
		await expect( body.first().locator( 'td' ).first() ).toHaveText( 'Find spec page 0' );
		await expect( body.nth( 1 ).locator( 'td' ).first() ).toHaveText( 'Find spec page 1' );
		await expect( table ).not.toContainText( 'Find spec open page' );
		await expect( table ).not.toContainText( 'Find spec draft' );

		await body.nth( 1 ).getByRole( 'button', { name: 'Use this page' } ).click();
		await expect( page.getByLabel( 'Page address or post ID' ) ).toHaveValue( links[ 1 ] );
		await expect( page.getByLabel( 'Page address or post ID' ) ).toBeFocused();
		expect( await page.locator( '#the-list' ).innerHTML() ).toBe( listBefore );

		const hosts = [ ...new Set( outboundRequests().map( ( r ) => new URL( r.url ).host ) ) ];
		expect( hosts.filter( ( h ) => h !== 'www.googleapis.com' && h !== 'oauth2.googleapis.com' ) ).toEqual( [] );
		outboundLogger( 'off' );
	} );

	test( 'no rows says so', async ( { page } ) => {
		setLab( { pages: [] } );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Find pages' } ).click();
		await expect( page.getByText( 'Search Console has no page numbers for the last 28 days.' ) ).toBeVisible();
	} );

	test( 'Google 500 shows the numbers-unavailable text', async ( { page } ) => {
		setLab( { pages: '500' } );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Find pages' } ).click();
		await expect( page.locator( '[data-perftitle-find-notice]' ) ).toContainText( 'Search Console numbers unavailable:' );
	} );

	test( 'Google 403 turns the status header red on the next load', async ( { page } ) => {
		setLab( { pages: '403' } );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Find pages' } ).click();
		await expect( page.locator( '[data-perftitle-find-notice]' ) ).toBeVisible();
		await page.reload();
		await expect( page.locator( '[data-perftitle-status].notice-error' ) ).toBeVisible();
	} );

	test( 'not connected: no Find pages button', async ( { page } ) => {
		wpCli( 'option delete perftitle_google_key' );
		await page.goto( SCREEN );
		await expect( page.getByRole( 'button', { name: 'Check page' } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Find pages' } ) ).toHaveCount( 0 );
		wpCli( 'option update perftitle_google_key placeholder' );
	} );
} );
