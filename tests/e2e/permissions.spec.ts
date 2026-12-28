import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { SCREEN } from './utils/run';
import { submitLoginForm } from './utils/login';

// SPEC §12 F8: a subscriber and a logged-out request are refused on the screen and on every REST route (401 or 403).
const ROUTES: [ string, string ][] = [
	[ 'GET', '/status' ],
	[ 'POST', '/tests/preview' ],
	[ 'POST', '/tests' ],
	[ 'POST', '/google/key' ],
	[ 'DELETE', '/google/key' ],
	[ 'GET', '/google/properties' ],
	[ 'POST', '/google/property' ],
	[ 'POST', '/check' ],
	[ 'POST', '/check/cancel' ],
	[ 'POST', '/settings' ],
	[ 'POST', '/tests/1/keep' ],
	[ 'POST', '/tests/1/restore' ],
	[ 'DELETE', '/tests/1' ],
];

async function status( request: APIRequestContext, method: string, route: string, nonce?: string ): Promise< number > {
	const response = await request.fetch( `/?rest_route=/performant-title/v1${ route }`, {
		method,
		headers: nonce ? { 'X-WP-Nonce': nonce } : {},
		// Core checks a route's required arguments before its permission, so send them all: the answer is then about who asks.
		data: method === 'GET' ? undefined : { page: 'x', title: 'y', keep_data: true, siteUrl: 'x' },
		failOnStatusCode: false,
	} );
	return response.status();
}

test.describe( 'Who may use the screen and the routes', () => {
	test.beforeAll( () => {
		wpCli( 'user create perftitle_sub sub@example.com --role=subscriber --user_pass=sub-password-1' );
	} );

	test.afterAll( () => {
		wpCli( 'user delete perftitle_sub --yes' );
	} );

	test( 'logged out: the screen sends to the login, every route answers 401 or 403', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( SCREEN );
		await expect( page ).toHaveURL( /wp-login\.php/ );
		for ( const [ method, route ] of ROUTES ) {
			expect( [ 401, 403 ], `${ method } ${ route }` ).toContain( await status( context.request, method, route ) );
		}
		await context.close();
	} );

	test( 'a subscriber: no screen, every route answers 401 or 403', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, 'perftitle_sub', 'sub-password-1' );
		const response = await page.goto( SCREEN );
		expect( response?.status() ).toBe( 403 );
		await expect( page.locator( '.perftitle-wrap' ) ).toHaveCount( 0 );

		const nonce = await ( await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		for ( const [ method, route ] of ROUTES ) {
			expect( [ 401, 403 ], `${ method } ${ route } with a nonce` ).toContain( await status( context.request, method, route, nonce ) );
			expect( [ 401, 403 ], `${ method } ${ route } without one` ).toContain( await status( context.request, method, route ) );
		}
		await context.close();
	} );

	test( 'a cookie request from an administrator without X-WP-Nonce is refused and changes nothing', async ( { page } ) => {
		// The browser is the only place cookie authentication runs; PHPUnit's REST server skips it.
		await page.goto( SCREEN );
		wpCli( 'option update perftitle_keep_data 0' );
		// /settings would store keep_data=true if the request got through, so a change would show.
		expect( [ 401, 403 ] ).toContain( await status( page.request, 'POST', '/settings' ) );
		expect( wpCli( 'option get perftitle_keep_data' ).trim() ).toBe( '0' );
	} );

	test( 'an administrator gets 404 for an unknown test', async ( { page } ) => {
		await page.goto( SCREEN );
		const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		expect( await status( page.request, 'POST', '/tests/999999/keep', nonce ) ).toBe( 404 );
		expect( await status( page.request, 'POST', '/tests/999999/restore', nonce ) ).toBe( 404 );
	} );
} );

