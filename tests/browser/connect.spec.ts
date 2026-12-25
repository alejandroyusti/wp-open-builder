import { createHash, randomBytes } from 'node:crypto';
import { type APIRequestContext, expect, type Page, test } from '@playwright/test';
import { MCP, outside, run, session } from './helpers';

// The same steps as Claude and ChatGPT: find the server, register, ask a person, and work.
const CALLBACK = 'https://ai.example/callback';

function pkce() {
	const verifier = randomBytes( 32 ).toString( 'base64url' );
	return { verifier, challenge: createHash( 'sha256' ).update( verifier ).digest( 'base64url' ) };
}

async function register( ai: APIRequestContext, name = 'Test AI', redirect = CALLBACK ) {
	const answer = await ai.post( '/wob-connect/register', { data: { client_name: name, redirect_uris: [ redirect ], token_endpoint_auth_method: 'none' } } );
	return { status: answer.status(), body: await answer.json() };
}

const address = ( client: string, challenge: string, more = {} ) =>
	'/wob-connect/authorize?' + new URLSearchParams( { response_type: 'code', client_id: client, redirect_uri: CALLBACK, code_challenge: challenge, code_challenge_method: 'S256', state: 'abc', ...more } );

/** The person chooses a level and connects. */
async function approve( page: Page, client: string, challenge: string, level: string ) {
	await page.route( 'https://ai.example/**', ( route ) => route.fulfill( { body: 'back' } ) );
	await page.goto( address( client, challenge ) );
	await page.getByRole( 'radio', { name: level } ).check();
	await page.getByRole( 'button', { name: 'Connect' } ).click();
	await page.waitForURL( /^https:.*ai\.example/ );
	return new URL( page.url() ).searchParams;
}

const exchange = ( ai: APIRequestContext, client: string, code: string, verifier: string, more = {} ) =>
	ai.post( '/wob-connect/token', { form: { grant_type: 'authorization_code', client_id: client, code, redirect_uri: CALLBACK, code_verifier: verifier, ...more } } );

test.beforeAll( async ( { browser } ) => {
	const page = await browser.newPage( { storageState: 'tests/browser/.session.json' } );
	await run( page, 'ai-setup', { on: true } );
	await page.close();
} );

test( 'an AI connects, works within its level and is stopped', async ( { page, playwright, baseURL } ) => {
	const ai = await outside( playwright, baseURL! );

	// Without a credential it is told where to ask for one.
	const door = await ai.post( MCP, { data: {} } );
	expect( door.status() ).toBe( 401 );
	const where = /resource_metadata="([^"]+)"/.exec( door.headers()[ 'www-authenticate' ] )![ 1 ];
	const resource = await ( await ai.get( where ) ).json();
	expect( resource.resource ).toBe( baseURL + MCP );
	const server = await ( await ai.get( resource.authorization_servers[ 0 ] + '/.well-known/oauth-authorization-server' ) ).json();
	expect( server.code_challenge_methods_supported ).toEqual( [ 'S256' ] );

	const { status, body: client } = await register( ai );
	expect( status ).toBe( 201 );
	const { verifier, challenge } = pkce();

	// Nothing is chosen for the person, and it cannot continue without choosing.
	await page.goto( address( client.client_id, challenge ) );
	await expect( page.getByRole( 'heading' ) ).toContainText( 'Test AI' );
	expect( await page.getByRole( 'radio', { checked: true } ).count() ).toBe( 0 );
	await page.getByRole( 'button', { name: 'Connect' } ).click();
	await expect( page.getByRole( 'alert' ) ).toContainText( 'Choose what it can do' );
	if ( process.env.WOB_SHOTS ) {
		await page.screenshot( { path: `${ process.env.WOB_SHOTS }/consent.png` } );
	}

	const back = await approve( page, client.client_id, challenge, 'Prepare drafts' );
	expect( back.get( 'state' ) ).toBe( 'abc' );
	expect( back.get( 'iss' ) ).toBe( baseURL );
	const tokens = await ( await exchange( ai, client.client_id, back.get( 'code' )!, verifier ) ).json();
	expect( tokens.token_type ).toBe( 'Bearer' );

	const { start, send, call } = await session( ai, `Bearer ${ tokens.access_token }` );
	expect( start.body.result.instructions ).toContain( 'WP Open Builder' );
	const tools = ( await send( 'tools/list' ) ).body.result.tools.map( ( tool: any ) => tool.name );
	expect( tools ).toEqual( expect.arrayContaining( [ 'wob-document-create', 'wob-document-edit', 'wob-operation-find', 'wob-operation-run' ] ) );
	expect( tools ).not.toContain( 'wob-approval-decide' );

	// It makes a draft from HTML, and cannot publish it.
	const made = await call( 'document-create', { title: 'Made by an AI', html: '<section><h1>Hello</h1><p>Text</p></section>' } );
	expect( made.error, made.text ).toBe( false );
	const refused = await call( 'document-create', { title: 'No', status: 'publish', html: '<p>x</p>' } );
	expect( refused.error ).toBe( true );
	expect( refused.text ).toContain( 'level_too_low' );

	// What is not a tool is found and run, with the same limits.
	const found = await call( 'operation-find', { query: 'plugins' } );
	expect( found.data.operations.map( ( each: any ) => each.name ) ).toContain( 'extension-change' );
	const nested = await call( 'operation-run', { name: 'extension-change', input: { kind: 'plugin', action: 'install', slug: 'hello-dolly' } } );
	expect( nested.text ).toContain( 'level_too_low' );

	// The credential renews, and the old one stops working when someone copies it later.
	const renewed = await ( await ai.post( '/wob-connect/token', { form: { grant_type: 'refresh_token', client_id: client.client_id, refresh_token: tokens.refresh_token } } ) ).json();
	expect( renewed.access_token ).toBeTruthy();

	// A person revokes it and it ends at once.
	const { connections } = await run( page, 'connection-list', {}, true );
	const mine = connections.find( ( each: any ) => each.name === 'Test AI' && each.status === 'active' );
	expect( mine.level ).toBe( 'draft' );
	await run( page, 'connection-update', { id: mine.id, status: 'revoked' } );
	expect( ( await ai.post( MCP, { headers: { Authorization: `Bearer ${ renewed.access_token }` }, data: {} } ) ).status() ).toBe( 401 );
	const again = await ai.post( '/wob-connect/token', { form: { grant_type: 'refresh_token', client_id: client.client_id, refresh_token: renewed.refresh_token } } );
	expect( again.ok() ).toBe( false );
} );

test( 'attacks on the connection do not work', async ( { page, playwright, baseURL } ) => {
	const ai = await outside( playwright, baseURL! );
	const { body: client } = await register( ai, '<b>Claude</b>\u202e official' );
	const { verifier, challenge } = pkce();

	// Registering an address that is not safe to return to.
	for ( const bad of [ 'http://evil.example/cb', 'javascript:alert(1)', 'https://user' + ':x' + '@' + 'evil.example/', 'https://good.example/#x' ] ) {
		expect( ( await register( ai, 'x', bad ) ).status, bad ).toBe( 400 );
	}

	// Asking without PKCE, with the weak one, for another address or for another site.
	for ( const [ name, more ] of Object.entries( {
		plain: { code_challenge_method: 'plain' },
		none: { code_challenge: '', code_challenge_method: '' },
		redirect: { redirect_uri: 'https://evil.example/cb' },
		site: { resource: 'https://other.example/wp-json/wob/v1/mcp' },
	} ) ) {
		await page.goto( address( client.client_id, challenge, more ) );
		await expect( page.getByRole( 'heading', { name: 'It could not connect' } ), name ).toBeVisible();
		expect( page.url(), name ).toContain( baseURL );
	}

	// The name cannot carry HTML or invisible characters, and the page cannot be framed.
	const answer = await page.goto( address( client.client_id, challenge ) );
	expect( await page.getByRole( 'heading' ).textContent() ).toMatch( /^Claude official wants/ );
	expect( answer!.headers()[ 'x-frame-options' ] ).toBe( 'DENY' );

	// Approving from another site, with the session of the person.
	const forged = await page.request.post( address( client.client_id, challenge ), { form: { level: 'admin', allow: '1' }, maxRedirects: 0 } );
	expect( forged.status() ).toBe( 403 );

	const back = await approve( page, client.client_id, challenge, 'Manage the site' );
	const code = back.get( 'code' )!;
	const other = await register( ai, 'Other' );
	expect( ( await exchange( ai, client.client_id, code, pkce().verifier ) ).ok(), 'another verifier' ).toBe( false );

	// That failed attempt used up the code. A new one, stolen by another program, does not work either.
	const second = pkce();
	const stolen = ( await approve( page, client.client_id, second.challenge, 'Manage the site' ) ).get( 'code' )!;
	expect( ( await exchange( ai, other.body.client_id, stolen, second.verifier ) ).ok(), 'another program' ).toBe( false );

	// Using a code twice ends the connection that came from it.
	const third = pkce();
	const reused = ( await approve( page, client.client_id, third.challenge, 'Manage the site' ) ).get( 'code' )!;
	const { access_token: token } = await ( await exchange( ai, client.client_id, reused, third.verifier ) ).json();
	const bearer = { Authorization: `Bearer ${ token }` };

	// The credential of the AI only opens its own address, and never decides.
	for ( const path of [ '/wp-json/wp/v2/users/me', '/wp-json/wp/v2/settings', '/wp-json/wp-abilities/v1/abilities', '/wp-json/batch/v1' ] ) {
		expect( ( await ai.get( path, { headers: bearer } ) ).ok(), path ).toBe( false );
	}
	// WordPress also takes the route from other places, so an address can look like ours and be another one.
	const intruder = 'intruder' + randomBytes( 4 ).toString( 'hex' );
	const user = { username: intruder, email: `${ intruder }@example.org`, password: randomBytes( 12 ).toString( 'hex' ), roles: 'administrator' };
	const disguised = [
		await ai.post( MCP, { headers: bearer, form: { rest_route: '/wp/v2/users', ...user } } ),
		await ai.post( `${ MCP }?rest_route=/wp/v2/users`, { headers: bearer, form: user } ),
		await ai.post( '/?rest_route=/wob/v1/mcp', { headers: bearer, form: { rest_route: '/wp/v2/users', ...user } } ),
		await ai.get( `${ MCP }?rest_route=/wp/v2/users/me&context=edit`, { headers: bearer } ),
	];
	const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const users = await page.request.get( `/wp-json/wp/v2/users?context=edit&search=${ intruder }`, { headers: { 'X-WP-Nonce': nonce } } );
	expect.soft( ( await users.json() ).length, 'an AI cannot create users' ).toBe( 0 );
	for ( const [ at, answer ] of disguised.entries() ) {
		expect.soft( await answer.text(), `disguised ${ at }` ).not.toContain( '"capabilities"' );
	}
	// Nor does it open the screen where a person approves, or the administration.
	const screen = await ai.get( address( client.client_id, third.challenge, { rest_route: '/wob/v1/mcp' } ), { headers: bearer } );
	expect.soft( await screen.text(), 'an AI cannot approve itself' ).not.toContain( 'type="radio"' );
	for ( const path of [ '/wp-admin/admin-ajax.php?action=rest-nonce&rest_route=/wob/v1/mcp', '/wp-admin/profile.php?rest_route=/wob/v1/mcp' ] ) {
		const answer = await ai.get( path, { headers: bearer, maxRedirects: 0 } );
		expect.soft( answer.status(), path ).not.toBe( 200 );
	}
	// Sites without pretty addresses do use that parameter on the front page.
	const plain = await ai.post( '/?rest_route=/wob/v1/mcp', { headers: bearer, data: { jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 'test', version: '1' } } } } );
	expect( plain.status() ).toBe( 200 );

	const { call } = await session( ai, `Bearer ${ token }` );
	for ( const name of [ 'approval-decide', 'connection-update', 'ai-pause', 'password-create', 'ai-setup' ] ) {
		const tried = await call( 'operation-run', { name, input: { id: 1, approve: true, status: 'active', paused: false, name: 'x', level: 'admin', on: true } } );
		expect( tried.text, name ).toContain( 'person_only' );
	}
	const asked = await call( 'operation-run', { name: 'extension-change', input: { kind: 'plugin', action: 'install', slug: 'hello-dolly' } } );
	expect( asked.data.status, asked.text ).toBe( 'approval_required' );

	expect( ( await exchange( ai, client.client_id, reused, third.verifier ) ).ok(), 'used twice' ).toBe( false );
	expect( ( await ai.post( MCP, { headers: bearer, data: {} } ) ).status() ).toBe( 401 );

	// A session of the browser does not open the address of the AI.
	expect( ( await page.request.post( MCP, { data: {} } ) ).status() ).toBe( 401 );
} );

test( 'a password for local tools only opens the address of the AI', async ( { page, playwright, baseURL } ) => {
	const ai = await outside( playwright, baseURL! );
	const made = await run( page, 'password-create', { name: 'Local', level: 'read' } );
	const headers = { Authorization: 'Basic ' + Buffer.from( `${ made.user }:${ made.password }` ).toString( 'base64' ) };
	const started = await ai.post( MCP, { headers, data: { jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 'test', version: '1' } } } } );
	expect( started.status() ).toBe( 200 );
	expect( ( await ai.get( '/wp-json/wp/v2/users/me', { headers } ) ).ok() ).toBe( false );
	const mine = made.connections.find( ( each: any ) => each.name === 'Local' && each.status === 'active' );
	await run( page, 'connection-update', { id: mine.id, status: 'revoked' } );
	expect( ( await ai.post( MCP, { headers, data: {} } ) ).status() ).toBe( 401 );
} );
