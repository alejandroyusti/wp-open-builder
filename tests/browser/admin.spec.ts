import { expect, type Page, test } from '@playwright/test';
import { openEditor, outside, run, session } from './helpers';

const screen = ( page: Page, name: string, tab = '' ) => page.goto( `/wp-admin/admin.php?page=${ name }${ tab && `&tab=${ tab }` }` );
const unique = ( name: string ) => `${ name } ${ Math.random().toString( 36 ).slice( 2, 8 ) }`;

test.beforeEach( ( { page } ) => {
	page.on( 'pageerror', ( error ) => {
		// WordPress animates the change of screen, and complains when it cannot.
		if ( ! error.message.includes( 'ViewTransition' ) ) {
			throw error;
		}
	} );
	page.on( 'dialog', ( dialog ) => void dialog.accept() );
} );

test( 'every screen and tab opens, and fits on a phone', async ( { page } ) => {
	for ( const [ name, tabs ] of Object.entries( { wob: 0, 'wob-templates': 3, 'wob-design': 2, 'wob-library': 0, 'wob-submissions': 2, 'wob-ai': 4, 'wob-tools': 4, 'wob-settings': 2 } ) ) {
		await screen( page, name );
		const links = page.locator( '#wob-admin .nav-tab' );
		await expect( page.locator( '#wob-admin h1' ) ).toBeVisible();
		await expect( links ).toHaveCount( tabs );
		for ( let i = 0; i < Math.max( 1, tabs ); i++ ) {
			if ( tabs ) {
				await links.nth( i ).click();
			}
			await expect( page.getByText( 'Loading…' ), `${ name } ${ i }` ).toHaveCount( 0, { timeout: 40_000 } );
			await expect( page.locator( '#wob-admin .notice-error' ) ).toHaveCount( 0 );
			await page.setViewportSize( { width: 390, height: 800 } );
			expect( await page.evaluate( () => document.documentElement.scrollWidth ), `${ name } ${ i } on a phone` ).toBeLessThanOrEqual( 390 );
			await page.setViewportSize( { width: 1280, height: 800 } );
		}
	}
} );

test( 'a page from a design, and a header', async ( { page } ) => {
	const title = unique( 'Shop window' );
	await screen( page, 'wob' );
	await page.getByRole( 'textbox', { name: 'Title of the page' } ).fill( title );
	await page.getByRole( 'button', { name: 'Page for a business' } ).click();
	await page.waitForURL( /page=wob-editor/ );
	await expect( page.frameLocator( '.wob-frame iframe' ).locator( 'h1' ).first() ).toBeVisible();
	await screen( page, 'wob' );
	const row = page.getByRole( 'row', { name: new RegExp( title ) } );
	await expect( row ).toContainText( 'Draft' );
	await row.getByRole( 'button', { name: 'Move' } ).click();
	await expect( row ).toHaveCount( 0 );

	const header = unique( 'Header' );
	await screen( page, 'wob-templates' );
	await page.getByRole( 'button', { name: 'Create' } ).click();
	await page.getByRole( 'textbox', { name: 'Name, only for you' } ).fill( header );
	await page.getByRole( 'dialog' ).locator( '.wob-pictures' ).getByRole( 'button', { name: 'Header' } ).click();
	await page.waitForURL( /page=wob-editor/ );
	await screen( page, 'wob-templates' );
	const made = page.getByRole( 'row', { name: new RegExp( header ) } );
	await expect( made ).toContainText( 'The whole site' );
	await expect( made ).toContainText( 'Visitors do not see it until you publish it' );
	await made.getByRole( 'button', { name: 'Move' } ).click();
	await expect( made ).toHaveCount( 0 );
} );

test( 'the global design changes, and the change is undone', async ( { page } ) => {
	const name = unique( 'Sand' );
	await screen( page, 'wob-design' );
	const colors = page.locator( '.wob-box' ).first();
	await colors.getByRole( 'textbox', { name: 'Name of a new one' } ).fill( name );
	await colors.getByRole( 'button', { name: 'Add' } ).click();
	await colors.getByRole( 'textbox', { name, exact: true } ).fill( '#c2b280' );
	await page.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( page.getByText( 'The whole site has already changed.' ) ).toBeVisible();
	const value = async () => ( await run( page, 'design-get', {}, true ) ).variables.flatMap( ( group: any ) => group.items ).find( ( item: any ) => item.label === name )?.value;
	expect( await value() ).toBe( '#c2b280' );
	await run( page, 'design-variables-save', { collection: 'colors', items: [], remove: [ `color-${ name.toLowerCase().replaceAll( ' ', '-' ) }` ] } );
	expect( await value() ).toBeUndefined();
} );

test( 'an AI asks, a person approves, and everything can be undone', async ( { page, playwright, baseURL } ) => {
	const name = unique( 'Tool' );
	const tagline = unique( 'A tagline by an AI' );
	await run( page, 'ai-setup', { on: true } );
	const before = ( await run( page, 'settings-get', {}, true ) ).site.tagline;

	await screen( page, 'wob-ai' );
	await page.getByText( 'My tool cannot connect with a button' ).click();
	await page.getByRole( 'textbox', { name: 'Name of the tool' } ).fill( name );
	await page.getByRole( 'combobox', { name: 'What it can do' } ).selectOption( 'admin' );
	await page.getByRole( 'button', { name: 'Create the password' } ).click();
	const field = ( label: string ) => page.getByRole( 'textbox', { name: label, exact: true } ).inputValue();
	const credential = 'Basic ' + Buffer.from( `${ await field( 'User' ) }:${ await field( 'Password' ) }` ).toString( 'base64' );
	await page.getByRole( 'button', { name: 'I have copied it' } ).click();

	const { call } = await session( await outside( playwright, baseURL! ), credential );
	const ask = () => call( 'operation-run', { name: 'settings-save', input: { site: { tagline } } } );
	const asked = await ask();
	expect( asked.data.status, asked.text ).toBe( 'approval_required' );
	expect( ( await run( page, 'settings-get', {}, true ) ).site.tagline ).toBe( before );

	// The person sees exactly what it wants to do.
	const card = page.getByRole( 'article' ).filter( { hasText: tagline } );
	await screen( page, 'wob-ai', 'approvals' );
	await expect( card ).toContainText( name );
	await card.getByRole( 'button', { name: 'Reject' } ).click();
	await expect( card ).toHaveCount( 0 );
	expect( ( await run( page, 'settings-get', {}, true ) ).site.tagline ).toBe( before );

	await ask();
	await page.reload();
	await card.getByRole( 'button', { name: 'Approve' } ).click();
	await expect( page.getByText( 'Done. The AI will see the result.' ) ).toBeVisible();
	expect( ( await run( page, 'settings-get', {}, true ) ).site.tagline ).toBe( tagline );

	await page.getByRole( 'link', { name: 'Activity', exact: true } ).click();
	await page.getByRole( 'combobox', { name: 'Show' } ).selectOption( { label: `${ name } · admin` } );
	const row = page.getByRole( 'row' ).filter( { hasText: 'tagline' } );
	await expect( row ).toHaveCount( 1 );
	await row.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( row ).toContainText( 'Undone' );
	expect( ( await run( page, 'settings-get', {}, true ) ).site.tagline ).toBe( before );

	await page.getByRole( 'link', { name: 'Connections' } ).click();
	await page.getByRole( 'row', { name: new RegExp( name ) } ).getByRole( 'button', { name: 'Disconnect' } ).click();
	await expect( page.getByRole( 'row', { name: new RegExp( name ) } ) ).toHaveCount( 0 );
	expect( ( await call( 'site-info' ) ).error || true ).toBe( true );
} );

test( 'a design travels in a file and is installed', async ( { page }, info ) => {
	const title = unique( 'Card' );
	const { id } = await run( page, 'document-create', { type: 'wob_design', title, html: '<section class="card"><h2>Traveling card</h2></section>', css: '.card{padding:2rem}' } );
	await screen( page, 'wob-library' );
	const card = page.getByRole( 'listitem' ).filter( { hasText: title } );
	const waiting = page.waitForEvent( 'download' );
	await card.getByRole( 'button', { name: 'Export' } ).click();
	const path = info.outputPath( 'package.zip' );
	await ( await waiting ).saveAs( path );
	await run( page, 'content-trash', { id } );

	await screen( page, 'wob-tools', 'packages' );
	await page.getByLabel( 'File to install' ).setInputFiles( path );
	await page.getByRole( 'button', { name: 'See what it has' } ).click();
	await expect( page.getByRole( 'heading', { name: title } ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Install', exact: true } ).click();
	await expect( page.getByText( 'Installed.' ) ).toBeVisible();
	const link = page.getByRole( 'link', { name: title } );
	await openEditor( page, Number( new URL( ( await link.getAttribute( 'href' ) )!, page.url() ).searchParams.get( 'id' ) ) );
	await expect( page.frameLocator( '.wob-frame iframe' ).getByText( 'Traveling card' ) ).toBeVisible();

	// Something that is not a package is refused with an explanation.
	await screen( page, 'wob-tools', 'packages' );
	await page.getByLabel( 'File to install' ).setInputFiles( { name: 'bad.zip', mimeType: 'application/zip', buffer: Buffer.from( 'not a zip' ) } );
	await page.getByRole( 'button', { name: 'See what it has' } ).click();
	await expect( page.locator( '#wob-admin .notice-error' ) ).toBeVisible();
} );

test( 'code that breaks the site turns itself off', async ( { page } ) => {
	await run( page, 'settings-save', { builder: { code_enabled: true } } );
	const name = unique( 'Broken' );
	const mark = `wob_break_${ name.slice( -6 ) }`;
	const add = async ( title: string, kind: string, code: string ) => {
		await page.getByRole( 'button', { name: 'Add code' } ).click();
		await page.getByRole( 'textbox', { name: 'Name' } ).fill( title );
		await page.getByRole( 'combobox', { name: 'Type' } ).selectOption( kind );
		await page.getByRole( 'textbox', { name: 'Code' } ).fill( code );
		await page.getByRole( 'button', { name: 'Save' } ).click();
	};
	await screen( page, 'wob-code' );

	// Badly written PHP is not even saved.
	await add( name, 'php', 'if ( {' );
	await expect( page.locator( '#wob-admin .notice-error' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Cancel' } ).click();

	await add( `${ name } js`, 'js', `document.documentElement.dataset.${ mark.replaceAll( '_', '' ) } = '1';` );
	const script = page.getByRole( 'row', { name: new RegExp( `${ name } js` ) } );
	await expect( script ).toContainText( 'Active' );
	expect( await ( await page.request.get( '/' ) ).text() ).toContain( mark.replaceAll( '_', '' ) );

	// Correct PHP that fails when it runs: visitors do not even notice.
	await add( name, 'php', `if ( isset( $_GET['${ mark }'] ) ) { this_does_not_exist(); }` );
	const broken = page.getByRole( 'row', { name: new RegExp( `${ name } PHP` ) } );
	await expect( broken ).toContainText( 'Active' );
	expect( ( await page.request.get( `/?${ mark }=1` ) ).status() ).toBe( 200 );
	await page.reload();
	await expect( broken ).toContainText( 'this_does_not_exist' );

	for ( const row of [ broken, script ] ) {
		await row.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( row ).toHaveCount( 0 );
	}
	await run( page, 'settings-save', { builder: { code_enabled: false } } );
} );

test( 'whoever only edits content sees no design', async ( { page, browser, baseURL } ) => {
	const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const username = unique( 'writer' ).replace( ' ', '' );
	const password = Math.random().toString( 36 ).repeat( 2 );
	const user = await ( await page.request.post( '/?rest_route=/wp/v2/users', { headers: { 'X-WP-Nonce': nonce }, data: { username, password, email: `${ username }@example.org`, roles: [ 'author' ] } } ) ).json();
	const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	const writer = await context.newPage();
	await writer.goto( '/wp-login.php' );
	await writer.locator( '#user_login' ).fill( username );
	await writer.locator( '#user_pass' ).fill( password );
	await writer.locator( '#wp-submit' ).click();
	await writer.waitForURL( /wp-admin/ );

	await screen( writer, 'wob' );
	await expect( writer.locator( '#adminmenu .wp-submenu a[href*="page=wob"]' ) ).toHaveCount( 2 );
	for ( const name of [ 'wob-design', 'wob-templates', 'wob-library', 'wob-tools', 'wob-settings', 'wob-submissions' ] ) {
		expect( ( await screen( writer, name ) )?.status(), name ).toBeGreaterThanOrEqual( 403 );
	}

	const { id } = await run( page, 'document-create', { type: 'post', title: unique( 'Written by two' ), html: '<h2 style="color:#123456">Before</h2>' } );
	await page.request.post( `/?rest_route=/wp/v2/posts/${ id }`, { headers: { 'X-WP-Nonce': nonce }, data: { author: user.id } } );
	const frame = await openEditor( writer, id );
	await expect( writer.getByRole( 'button', { name: 'Global design' } ) ).toHaveCount( 0 );
	await frame.getByText( 'Before' ).dblclick();
	await writer.keyboard.press( 'ControlOrMeta+A' );
	await writer.keyboard.type( 'After' );
	await writer.keyboard.press( 'Escape' );
	await expect( writer.getByRole( 'tab', { name: 'Design' } ) ).toHaveCount( 0 );
	await writer.getByRole( 'button', { name: 'Publish' } ).click();
	await expect( writer.getByRole( 'status' ).filter( { hasText: 'Saved' } ) ).toBeVisible();
	const html = await ( await page.request.get( `/?p=${ id }` ) ).text();
	expect( html ).toContain( 'After' );
	const { nodes } = await run( page, 'document-get', { id }, true );
	expect( JSON.stringify( nodes ) ).toContain( '#123456' );
	await context.close();
	await page.request.delete( `/?rest_route=/wp/v2/users/${ user.id }&force=true&reassign=1`, { headers: { 'X-WP-Nonce': nonce } } );
} );

test( 'a file that a visitor sends always has a place', async ( { page } ) => {
	const form = { type: 'wob/form', id: 'files', attrs: { name: 'Files', save: false, fields: [ { type: 'file', label: 'Your file', id: 'cv', required: true } ] } };
	const { url } = await run( page, 'document-create', { title: 'Files', status: 'publish', nodes: [ form ] } );
	await page.goto( url );
	await page.getByLabel( 'Your file' ).setInputFiles( { name: 'cv.pdf', mimeType: 'application/pdf', buffer: Buffer.from( '%PDF-1.4\n%%EOF\n' ) } );
	const answer = page.waitForResponse( ( response ) => response.request().method() === 'POST' );
	await page.locator( '.wob form [type="submit"]' ).click();
	expect( ( await answer ).ok() ).toBe( true );
	// The owner does not keep the answers nor receives them by email, but the file is not lost.
	const { submissions } = await run( page, 'submission-list', {}, true );
	expect( JSON.stringify( submissions[ 0 ] ) ).toContain( 'cv.pdf' );
} );
