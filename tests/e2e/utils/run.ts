import { expect, type APIRequestContext, type Page } from '@playwright/test';
import { wpCli } from './debug-log';

// Shared by the release-gate specs (SPEC §12): a connected site on the title lab, a test started from the screen,
// and the test's row read back through WP-CLI. The lab answers Google; nothing leaves the site.
export const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
export const NS = '\\Performant\\SeoTitleTesting';

/** PHP run in WordPress (no single quotes in it), whose echoed JSON comes back parsed. */
export function evalJson< T >( php: string ): T {
	return JSON.parse( wpCli( `eval '${ php }'` ) ) as T;
}

/** The lab's switches (tests/e2e/fixtures/title-lab.php), replacing what was set. */
export function setLab( lab: Record< string, unknown > ): void {
	wpCli( `option update perftitle_lab '${ JSON.stringify( lab ) }' --format=json` );
}

/** The site as connected to Google (a stored key and property, a token the lab never has to ask for) with no tests. */
export function connectedSite(): void {
	wpCli( 'transient set perftitle_google_token lab-token 3000' );
	wpCli( 'option update perftitle_google_key placeholder' );
	wpCli( 'option update perftitle_google_property placeholder' );
	clearTests();
}

export function disconnectedSite(): void {
	wpCli( 'option delete perftitle_google_key' );
	wpCli( 'option delete perftitle_google_property' );
	wpCli( 'transient delete perftitle_google_token' );
	clearTests();
}

export function clearTests(): void {
	wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" ); delete_option( "perftitle_events" );\'' );
}

export type Row = Record< string, string | null >;

/** A test row, newest when no id is given. */
export function testRow( id?: number ): Row {
	return evalJson< Row >(
		id
			? `echo wp_json_encode( ${ NS }\\Tests::get( ${ id } ) );`
			: `$l = ${ NS }\\Tests::list( array() ); echo wp_json_encode( $l["rows"][0] );`
	);
}

/** The post's applied title (the `_perftitle_title` meta), or an empty string. */
export function appliedTitle( postId: number ): string {
	return evalJson< string >( `$m = get_post_meta( ${ postId }, "_perftitle_title", true ); echo wp_json_encode( is_array( $m ) ? (string) $m["title"] : "" );` );
}

/** The change log's entries so far (SPEC F7). */
export function logCount(): number {
	return evalJson< number >( `echo ${ NS }\\Core\\Events::count( "title_change" );` );
}

/** The one `<title>` of a page, as a browser shows it. */
export function titleOf( html: string ): string | undefined {
	return html.match( /<title[^>]*>(.*?)<\/title>/s )?.[ 1 ]?.replace( /&#8211;/g, '–' );
}

/** Start a test on the screen: Check page, then Start test. */
export async function startFromScreen( page: Page, link: string, title: string ): Promise< void > {
	await page.goto( SCREEN );
	await page.getByLabel( 'Page address or post ID' ).fill( link );
	await page.getByLabel( 'Test title' ).fill( title );
	await page.getByRole( 'button', { name: 'Check page' } ).click();
	await expect( page.getByRole( 'button', { name: 'Start test' } ) ).toBeEnabled();
	await page.getByRole( 'button', { name: 'Start test' } ).click();
	await expect( page.locator( '#the-list tr' ).first() ).toContainText( title );
}

/** Run the daily check's steps at once, as `wp performant-title check` does. */
export function checkNow(): string {
	return wpCli( 'performant-title check' );
}

/** Create a test row (and, when `applied`, the post's applied title) directly; returns its id. */
export function makeTest( postId: number, fields: Record< string, string | number > ): number {
	const row = {
		post_id: postId,
		url: `http://localhost:8888/?p=${ postId }`,
		original_title: 'Old',
		length_days: 14,
		state: 'finished',
		applied: 1,
		started_at: '2026-02-20 10:00:00',
		baseline_start: '2026-02-06',
		baseline_end: '2026-02-19',
		...fields,
	};
	const id = evalJson< number >(
		`${ NS }\\Lifecycle::ensure(); $row = json_decode( base64_decode( "${ Buffer.from( JSON.stringify( row ) ).toString( 'base64' ) }" ), true ); echo ${ NS }\\Tests::create( $row );`
	);
	if ( row.applied ) {
		wpCli( `eval '${ NS }\\Title\\Store::set( ${ postId }, ${ JSON.stringify( String( row.test_title ) ) } );'` );
	}
	return id;
}

/** A REST call of the plugin as the signed-in user: the status and the body. */
export async function rest( request: APIRequestContext, method: string, route: string ): Promise< { status: number; body: Record< string, unknown > } > {
	const nonce = await ( await request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const response = await request.fetch( `/?rest_route=/performant-title/v1${ route }`, { method, headers: { 'X-WP-Nonce': nonce }, data: method === 'GET' ? undefined : {}, failOnStatusCode: false } );
	return { status: response.status(), body: ( await response.json().catch( () => ( {} ) ) ) as Record< string, unknown > };
}

/** Whether the daily check is scheduled (SPEC F4: only while a test runs). */
export function dailyCheckScheduled(): boolean {
	return evalJson< boolean >( 'echo wp_json_encode( false !== wp_next_scheduled( "perftitle_daily_check" ) );' );
}
