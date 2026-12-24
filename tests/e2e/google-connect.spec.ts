import { generateKeyPairSync } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { titleLab } from './utils/title-lab';

// SPEC §8 F1, §12: the Google tab. The lab answers Google's token and sites calls; nothing leaves the site.
const GOOGLE_TAB = '/wp-admin/tools.php?page=performant-seo-title-testing&tab=google';
const EMAIL = 'lab-connect@lab-project.iam.gserviceaccount.com';
const { privateKey } = generateKeyPairSync( 'rsa', {
	modulusLength: 2048,
	privateKeyEncoding: { type: 'pkcs8', format: 'pem' },
	publicKeyEncoding: { type: 'spki', format: 'pem' },
} );

function keyFile( tokenUri = 'https://oauth2.googleapis.com/token' ): string {
	return JSON.stringify( {
		type: 'service_account',
		client_email: EMAIL,
		private_key: privateKey,
		token_uri: tokenUri,
	} );
}

// Any 40-character run of the key's base64 body, or its header.
function holdsKey( text: string ): boolean {
	const body = privateKey.replace( /-----[A-Z ]+-----|\s/g, '' );
	if ( text.includes( 'PRIVATE KEY' ) ) {
		return true;
	}
	for ( let i = 0; i + 40 <= body.length; i += 20 ) {
		if ( text.includes( body.slice( i, i + 40 ) ) ) {
			return true;
		}
	}
	return false;
}

test.describe( 'Connect Google from the Google tab', () => {
	test.beforeAll( () => {
		titleLab( 'on' );
		wpCli( `option update perftitle_lab '{"token":"issued","sites":"domain"}' --format=json` );
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		wpCli( 'transient delete perftitle_google_token' );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		wpCli( 'option delete perftitle_google_key' );
		wpCli( 'option delete perftitle_google_property' );
		wpCli( 'transient delete perftitle_google_token' );
		titleLab( 'off' );
	} );

	test( 'paste a key, connect, disconnect', async ( { page } ) => {
		const host = new URL( wpCli( 'option get home' ).trim() ).hostname;
		await page.goto( GOOGLE_TAB );
		await expect( page.locator( '.perftitle-google ol li' ) ).toHaveCount( 6 );
		await page.getByLabel( 'Key file contents' ).fill( keyFile() );

		// Read the REST answer on its way to the page: the tab reloads as soon as it arrives.
		let rest = '';
		await page.route( /google(%2F|\/)key/, async ( route ) => {
			const response = await route.fetch();
			rest = await response.text();
			await route.fulfill( { response } );
		} );
		await page.getByRole( 'button', { name: 'Connect' } ).click();

		await expect( page.getByText( `Connected as ${ EMAIL } to sc-domain:${ host }` ) ).toBeVisible();
		await expect( page.getByLabel( 'Key file contents' ) ).toHaveCount( 0 );
		expect( rest ).toContain( EMAIL );
		expect( holdsKey( rest ) ).toBe( false );
		expect( holdsKey( await page.content() ) ).toBe( false );
		await page.unrouteAll( { behavior: 'ignoreErrors' } );

		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( page.getByLabel( 'Key file contents' ) ).toBeVisible();
		await expect( page.locator( '.perftitle-google ol li' ) ).toHaveCount( 6 );
	} );

	test( 'a foreign token_uri is refused and nothing is requested', async ( { page } ) => {
		await page.goto( GOOGLE_TAB );
		outboundLogger( 'on' );
		await page.getByLabel( 'Key file contents' ).fill( keyFile( 'https://token.example.com/token' ) );
		await page.getByRole( 'button', { name: 'Connect' } ).click();
		await expect( page.getByText( "The key's token_uri is not Google's token address" ) ).toBeVisible();
		const google = outboundRequests().filter( ( request ) => /googleapis\.com|token\.example\.com/.test( request.url ) );
		expect( google ).toEqual( [] );
		expect( wpCli( 'option get perftitle_google_key' ).trim() ).toBe( '' );
	} );
} );
