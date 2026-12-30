import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { SCREEN } from './utils/run';

// SPEC §7 (v0.3): the "Email me when a test finishes" box on the Tests tab saves on change, without a reload.
test.describe( 'Email me when a test finishes', () => {
	test.beforeEach( () => {
		wpCli( 'option delete perftitle_email_finished' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perftitle_email_finished' );
	} );

	test( 'ticking and unticking the box is saved', async ( { page } ) => {
		const box = page.getByRole( 'checkbox', { name: 'Email me when a test finishes' } );
		const saved = page.locator( '[data-perftitle-email-saved]' );

		await page.goto( SCREEN );
		await expect( box ).not.toBeChecked();
		await box.check();
		await expect( saved ).toBeVisible();

		await page.reload();
		await expect( box ).toBeChecked();
		await expect( saved ).toBeHidden();
		await box.uncheck();
		await expect( saved ).toBeVisible();

		await page.reload();
		await expect( box ).not.toBeChecked();
	} );
} );
