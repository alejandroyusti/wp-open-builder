import { expect, test, type Page } from '@playwright/test';

// Messages go to a file: shown on screen, the ones from WordPress itself on newer PHP versions break the login.
async function phpLog( page: Page ) {
	const response = await page.request.get( '/wp-content/debug.log' );
	return response.ok() ? await response.text() : '';
}

test( 'the plugin activates and deactivates from the dashboard', async ( { page } ) => {
	const pageErrors: Error[] = [];
	page.on( 'pageerror', ( error ) => pageErrors.push( error ) );
	const logBefore = ( await phpLog( page ) ).length;

	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin/ );

	await page.goto( '/wp-admin/plugins.php' );
	const activate = page.locator( '#activate-wp-open-builder' );
	const deactivate = page.locator( '#deactivate-wp-open-builder' );
	if ( await deactivate.isVisible() ) {
		await deactivate.click();
	}

	await activate.click();
	await expect( deactivate ).toBeVisible();
	await expect( page.locator( '.notice-error', { hasText: 'WP Open Builder' } ) ).toHaveCount( 0 );

	const home = await page.goto( '/' );
	expect( home?.status() ).toBe( 200 );

	await page.goto( '/wp-admin/plugins.php' );
	await deactivate.click();
	await expect( activate ).toBeVisible();
	await activate.click();
	await expect( deactivate ).toBeVisible();

	const messages = ( await phpLog( page ) ).slice( logBefore ).split( '\n' );
	expect( messages.filter( ( line ) => line.includes( 'wp-open-builder' ) ) ).toEqual( [] );
	expect( pageErrors ).toEqual( [] );
	// The other tests start signed in and with the plugin on.
	await page.context().storageState( { path: 'tests/browser/.session.json' } );
} );
