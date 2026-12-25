import { expect, type FrameLocator, type Page } from '@playwright/test';

/** Runs one of our operations as the person who is signed in. */
export async function run( page: Page, name: string, input: object, get = false ) {
	const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const flat = ( value: unknown, key: string ): string[] => ( value && typeof value === 'object' ? Object.entries( value ).flatMap( ( [ k, v ] ) => flat( v, `${ key }[${ k }]` ) ) : [ `${ key }=${ encodeURIComponent( String( value ) ) }` ] );
	const url = `/?rest_route=/wp-abilities/v1/abilities/wob/${ name }/run`;
	const response = get ? await page.request.get( `${ url }&${ flat( input, 'input' ).join( '&' ) }`, { headers: { 'X-WP-Nonce': nonce } } ) : await page.request.post( url, { headers: { 'X-WP-Nonce': nonce }, data: { input } } );
	const body = await response.json();
	expect( response.ok(), JSON.stringify( body ) ).toBe( true );
	return body;
}

/** Opens the editor and waits for the page inside it. */
export async function openEditor( page: Page, id: number ): Promise< FrameLocator > {
	await page.goto( `/wp-admin/admin.php?page=wob-editor&id=${ id }` );
	const frame = page.frameLocator( '.wob-frame iframe' );
	await frame.locator( '[data-wob-root]' ).waitFor( { state: 'attached' } );
	await expect( page.getByText( 'Loading the page…' ) ).toHaveCount( 0 );
	return frame;
}
