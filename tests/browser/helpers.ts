import { type APIRequestContext, expect, type FrameLocator, type Page } from '@playwright/test';

export const MCP = '/wp-json/wob/v1/mcp';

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

/** A program with no session: what it does never carries the cookies of the person. */
export const outside = ( playwright: any, baseURL: string ): Promise< APIRequestContext > => playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );

/** Speaks MCP with a credential. */
export async function session( ai: APIRequestContext, authorization: string ) {
	const headers: Record< string, string > = { Authorization: authorization, Accept: 'application/json, text/event-stream' };
	let id = 0;
	const send = async ( method: string, params: object = {} ) => {
		const answer = await ai.post( MCP, { headers, data: { jsonrpc: '2.0', id: ++id, method, params } } );
		return { answer, body: await answer.json().catch( () => null ) };
	};
	const start = await send( 'initialize', { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 'test', version: '1' } } );
	headers[ 'Mcp-Session-Id' ] = start.answer.headers()[ 'mcp-session-id' ] ?? '';
	headers[ 'MCP-Protocol-Version' ] = start.body?.result?.protocolVersion ?? '2025-11-25';
	const call = async ( name: string, input: object = {} ) => {
		const { body } = await send( 'tools/call', { name: 'wob-' + name, arguments: input } );
		return { error: !! body.result?.isError || !! body.error, text: body.result?.content?.[ 0 ]?.text ?? body.error?.message, data: body.result?.structuredContent };
	};
	return { start, send, call };
}
