import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F11: a finished test's daily numbers, drawn as two inline SVG charts after one click.
const SCREEN = '/wp-admin/tools.php?page=performant-seo-title-testing';
const FIRST = Date.UTC( 2026, 1, 16 );
const DAYS = 31; // 2026-02-16 to 2026-03-18.

function rows( clicks: number, impressions: number ) {
	const out = [];
	for ( let i = 0; i < DAYS; i++ ) {
		const day = new Date( FIRST + i * 86400000 ).toISOString().slice( 0, 10 );
		if ( day !== '2026-03-03' ) {
			out.push( { keys: [ day ], clicks, impressions } );
		}
	}
	return out;
}

test.describe( 'Show daily numbers', () => {
	let pageId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		titleLab( 'on' );
		wpCli( 'transient set perftitle_google_token lab-token 3000' );
		wpCli( 'option update perftitle_google_key placeholder' );
		wpCli( 'option update perftitle_google_property placeholder' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		const created = await requestUtils.createPage( { title: 'Chart spec page', content: 'Chart spec.', status: 'publish' } );
		pageId = created.id;
		const lab = JSON.stringify( { daily: { page: rows( 5, 100 ), rest: rows( 50, 1000 ) } } );
		wpCli( `option update perftitle_lab '${ lab }' --format=json` );
		// The eval below names our classes, which exist only while the plugin is active (the autoloader
		// is loaded by the main file). Activate first: a plugin left inactive (e.g. by the org lifecycle
		// spec's uninstall) would otherwise fail with "Class Lifecycle not found" in eval()'d code.
		wpCli( 'plugin activate performant-seo-title-testing' );
		wpCli(
			`eval '\\Performant\\SeoTitleTesting\\Lifecycle::ensure(); \\Performant\\SeoTitleTesting\\Tests::create( array( "post_id" => ${ pageId }, "url" => get_permalink( ${ pageId } ), "original_title" => "Old", "test_title" => "New", "length_days" => 14, "state" => "finished", "applied" => 0, "started_at" => "2026-02-10 10:00:00", "seen_at" => "2026-02-11 10:00:00", "crawl_at" => "2026-03-01 06:30:00", "baseline_start" => "2026-02-16", "baseline_end" => "2026-02-28", "test_start" => "2026-03-02", "test_end" => "2026-03-18" ) );'`
		);
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perftitle_tests" );\'' );
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		wpCli( 'transient delete perftitle_google_token' );
		titleLab( 'off' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } ).catch( () => {} );
	} );

	test( 'the button draws two charts and their tables', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.locator( '#the-list tr' ).first().getByRole( 'link', { name: 'New' } ).click();
		const area = page.locator( '[data-perftitle-chart]' );
		await expect( area.getByRole( 'button', { name: 'Show daily numbers' } ) ).toBeVisible();
		expect( outboundRequests().filter( ( r ) => r.callers.some( ( c ) => c.includes( 'performant-seo-title-testing' ) ) ) ).toHaveLength( 0 );

		await area.getByRole( 'button', { name: 'Show daily numbers' } ).click();
		await expect( area.locator( 'svg' ) ).toHaveCount( 2 );
		await expect( area ).toContainText( 'Daily numbers as Search Console reports them.' );
		for ( const svg of await area.locator( 'svg' ).all() ) {
			await expect( svg.locator( 'title' ) ).toHaveCount( 1 );
			await expect( svg.locator( 'desc' ) ).toHaveCount( 1 );
		}
		await expect( area.locator( 'svg' ).first().locator( 'text' ) ).toHaveText( 'not counted' );

		await area.locator( 'details' ).first().locator( 'summary' ).click();
		const table = area.locator( 'details' ).first().locator( 'tbody tr' );
		await expect( table ).toHaveCount( DAYS );
		await expect( table.filter( { hasText: '2026-03-03' } ) ).toHaveText( /2026-03-03\s*0\s*0/ );

		const text = await area.innerText();
		expect( text ).not.toMatch( /\b(win|wins|won|winner|better|worse|lift|improved|improvement|significant|proves?|caused?)\b/i );
		const hosts = outboundRequests().filter( ( r ) => ! r.loopback ).map( ( r ) => new URL( r.url ).hostname );
		expect( hosts.length ).toBeGreaterThan( 0 );
		for ( const host of hosts ) {
			expect( host ).toMatch( /googleapis\.com$/ );
		}
	} );
} );
