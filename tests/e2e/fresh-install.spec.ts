import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, outboundLogger, outboundRequests, runDueCron } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { SCREEN } from './utils/run';

// SPEC §12 Must never 7: a fresh activation, a visit to every tab and a published post make no outbound request from our files.
const OURS = 'plugins/performant-seo-title-testing/';

test.describe( 'A fresh install contacts nothing', () => {
	test.describe.configure( { timeout: 180_000 } );
	let postId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		if ( postId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } ).catch( () => {} );
		}
	} );

	test( 'activation, every tab, a published post, due cron', async ( { page, requestUtils } ) => {
		outboundRequests();
		await setPluginStatus( requestUtils, 'active' );
		for ( const tab of [ '', '&tab=google', '&tab=log' ] ) {
			const response = await page.goto( SCREEN + tab );
			expect( response?.status(), `tab ${ tab || 'tests' }` ).toBe( 200 );
			await expect( page.locator( '.perftitle-wrap' ) ).toBeVisible();
		}
		const post = await requestUtils.createPost( { title: 'Fresh install post', content: 'Fresh.', status: 'publish' } );
		postId = post.id;
		await page.goto( post.link );
		runDueCron();

		const requests = outboundRequests();
		const ours = requests.filter( ( request ) => ! request.loopback && request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'outbound requests made from our files' ).toEqual( [] );
	} );
} );
