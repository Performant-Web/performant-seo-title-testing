import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { SCREEN } from './utils/run';

// Release read (#103): the Tests tab's script must start without an error. "Check page" in the new-test
// form carries data-perftitle-check but has no progress block, and its setup threw before the rest ran.
test( 'the Tests tab script raises no error', async ( { page } ) => {
	const errors: string[] = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( SCREEN );
	await expect( page.locator( '#perftitle-form' ) ).toBeVisible();
	expect( errors ).toEqual( [] );
} );
