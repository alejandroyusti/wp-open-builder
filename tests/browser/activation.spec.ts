import { expect, test, type Page } from '@playwright/test';

// PHP messages about our files. WordPress itself may print others on newer PHP versions.
const ourErrors = /(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>:[^\n]*wp-open-builder/;

async function expectClean( page: Page ) {
	expect( await page.content() ).not.toMatch( ourErrors );
}

test( 'the plugin activates and deactivates from the dashboard', async ( { page } ) => {
	const pageErrors: Error[] = [];
	page.on( 'pageerror', ( error ) => pageErrors.push( error ) );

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
	await expectClean( page );

	const home = await page.goto( '/' );
	expect( home?.status() ).toBe( 200 );
	await expectClean( page );

	await page.goto( '/wp-admin/plugins.php' );
	await deactivate.click();
	await expect( activate ).toBeVisible();
	await expectClean( page );
	expect( pageErrors ).toEqual( [] );
} );
