import { expect, test } from '@playwright/test';
import { openEditor, run } from './helpers';

const heading = ( id: string, text: string, more = {} ) => ( { type: 'wob/heading', id, attrs: { text, ...more }, children: [] } );
const SHOTS = process.env.WOB_SHOTS;

test.beforeEach( ( { page } ) => {
	page.on( 'pageerror', ( error ) => {
		throw error;
	} );
} );

test( 'someone builds and publishes a page', async ( { page } ) => {
	const { id } = await run( page, 'document-create', { title: 'Built by hand' } );
	const frame = await openEditor( page, id );
	await expect( page.getByText( 'This page is empty.' ) ).toBeVisible();

	// Add by clicking, and by dragging into the box.
	const add = page.getByRole( 'complementary', { name: 'Add' } );
	await add.getByRole( 'button', { name: 'Section', exact: true } ).click();
	const inner = frame.locator( '.wob-container .wob-container' );
	await expect( inner ).toBeVisible();
	await add.getByRole( 'button', { name: 'Heading', exact: true } ).dragTo( inner );
	const title = frame.locator( '.wob-container .wob-container h2.wob-heading' );
	await expect( title ).toHaveText( 'Write your title here' );
	await add.getByRole( 'button', { name: 'Button', exact: true } ).click();
	await expect( frame.locator( '.wob-container .wob-container .wob-button' ) ).toBeVisible();

	// Write on the page.
	await title.dblclick();
	await page.keyboard.press( 'Control+A' );
	await page.keyboard.type( 'Hello from the page' );
	await page.keyboard.press( 'Escape' );
	await expect( title ).toHaveText( 'Hello from the page' );

	// Change a color, only for this element and at once.
	await page.getByRole( 'tab', { name: 'Design' } ).click();
	await page.getByRole( 'button', { name: 'Choose a color: Color' } ).first().click();
	await page.getByRole( 'button', { name: 'Accent', exact: true } ).click();
	await expect( title ).toHaveCSS( 'color', 'rgb(15, 138, 107)' );

	// Another size only on phones.
	await page.getByRole( 'group', { name: 'See as' } ).getByRole( 'button', { name: 'Phone' } ).click();
	await page.getByRole( 'textbox', { name: 'Size', exact: true } ).first().fill( '20' );
	await expect( title ).toHaveCSS( 'font-size', '20px' );
	await page.getByRole( 'group', { name: 'See as' } ).getByRole( 'button', { name: 'Computer' } ).click();
	await expect( title ).not.toHaveCSS( 'font-size', '20px' );
	if ( SHOTS ) {
		await page.screenshot( { path: `${ SHOTS }/editor.png` } );
	}

	// Undo and do it again.
	await page.getByRole( 'button', { name: 'Undo' } ).click();
	await page.getByRole( 'group', { name: 'See as' } ).getByRole( 'button', { name: 'Phone' } ).click();
	await expect( title ).not.toHaveCSS( 'font-size', '20px' );
	await page.getByRole( 'button', { name: 'Redo' } ).click();
	await expect( title ).toHaveCSS( 'font-size', '20px' );

	await page.getByRole( 'button', { name: 'Publish' } ).click();
	await expect( page.getByText( 'Saved. It is already on the site.' ) ).toBeVisible();
	await page.goto( `/?page_id=${ id }` );
	const real = page.locator( '.wob h2.wob-heading' );
	await expect( real ).toHaveText( 'Hello from the page' );
	await expect( real ).toHaveCSS( 'color', 'rgb(15, 138, 107)' );
	// A page without interactive elements has no scripts of ours.
	await expect( page.locator( 'script[src*="wp-open-builder"]' ) ).toHaveCount( 0 );
	await page.setViewportSize( { width: 390, height: 800 } );
	await expect( real ).toHaveCSS( 'font-size', '20px' );
} );

test( 'everything works with the keyboard', async ( { page } ) => {
	const { id } = await run( page, 'document-create', { title: 'Keyboard', nodes: [ heading( 'one', 'One' ), heading( 'two', 'Two' ), { type: 'wob/container', id: 'box', attrs: {}, children: [] } ] } );
	const frame = await openEditor( page, id );
	const order = () => frame.locator( '[data-wob-root] > *' ).evaluateAll( ( all ) => all.map( ( one ) => ( one as HTMLElement ).dataset.wobId ).join() );
	await page.keyboard.press( 'l' );
	await page.getByRole( 'treeitem' ).first().focus();
	await page.keyboard.press( 'ArrowDown' );
	await expect( page.getByRole( 'treeitem', { name: 'Heading' } ).nth( 1 ) ).toBeFocused();
	await page.keyboard.press( 'Alt+ArrowUp' );
	await expect.poll( order ).toBe( 'two,one,box' );
	await page.keyboard.press( 'Alt+ArrowDown' );
	await page.keyboard.press( 'Alt+ArrowDown' );
	await expect.poll( order ).toBe( 'one,box,two' );
	await page.keyboard.press( 'Alt+ArrowRight' );
	await expect( frame.locator( '[data-wob-id="box"] [data-wob-id="two"]' ) ).toHaveText( 'Two' );
	await page.keyboard.press( 'Control+k' );
	await page.keyboard.type( 'add divider' );
	await page.keyboard.press( 'Enter' );
	await expect( frame.locator( '[data-wob-id="box"] .wob-divider' ) ).toBeAttached();
	await page.keyboard.press( 'Delete' );
	await expect( frame.locator( '.wob-divider' ) ).toHaveCount( 0 );
	await page.keyboard.press( 'Control+s' );
	await expect( page.getByText( 'Draft saved.' ) ).toBeVisible();
} );

test( 'only this one or all the same', async ( { page } ) => {
	const shared = await run( page, 'design-class-save', { id: 'card-title', label: 'Card title', styles: { base: { default: { color: 'rgb(1, 2, 3)' } } } } );
	expect( shared.class.id ).toBe( 'card-title' );
	const { id } = await run( page, 'document-create', { title: 'Shared', nodes: [ heading( 'a1', 'A', { classes: [ 'card-title' ] } ), heading( 'b1', 'B', { classes: [ 'card-title' ] } ) ] } );
	const frame = await openEditor( page, id );
	await frame.locator( '[data-wob-id="a1"]' ).click();
	await page.getByRole( 'tab', { name: 'Design' } ).click();
	await page.getByRole( 'textbox', { name: 'Color', exact: true } ).first().fill( 'blue' );
	const question = page.getByRole( 'dialog', { name: 'Only this one, or all the same?' } );
	await question.getByRole( 'button', { name: 'All of them' } ).click();
	await expect( frame.locator( '[data-wob-id="b1"]' ) ).not.toHaveCSS( 'color', 'rgb(1, 2, 3)' );
	await run( page, 'design-class-delete', { id: 'card-title' } );
} );

test( 'two people at once: nobody loses their work', async ( { page } ) => {
	const { id } = await run( page, 'document-create', { title: 'Together', nodes: [ heading( 'x1', 'Before' ) ] } );
	const frame = await openEditor( page, id );
	const { rev } = await run( page, 'document-get', { id, format: 'outline' }, true );
	await run( page, 'document-edit', { id, rev, changes: [ { do: 'set', id: 'x1', attrs: { text: 'From the AI' } } ] } );
	await frame.locator( '[data-wob-id="x1"]' ).dblclick();
	await page.keyboard.press( 'Control+A' );
	await page.keyboard.type( 'Mine' );
	await page.keyboard.press( 'Control+s' );
	const warning = page.getByRole( 'dialog', { name: 'This page changed while you were editing it' } );
	await expect( warning ).toBeVisible();
	await warning.getByRole( 'button', { name: 'See the other version' } ).click();
	await expect( frame.locator( '[data-wob-id="x1"]' ) ).toHaveText( 'From the AI' );
	await page.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( frame.locator( '[data-wob-id="x1"]' ) ).toHaveText( 'Mine' );
} );

test( 'closing the browser in the middle does not lose work', async ( { page } ) => {
	const { id } = await run( page, 'document-create', { title: 'Closed', nodes: [ heading( 'x1', 'Before' ) ] } );
	let frame = await openEditor( page, id );
	await frame.locator( '[data-wob-id="x1"]' ).dblclick();
	await page.keyboard.press( 'Control+A' );
	await page.keyboard.type( 'Almost lost' );
	await page.waitForTimeout( 700 );
	const other = await page.context().newPage();
	page.on( 'dialog', ( dialog ) => void dialog.accept() );
	await page.close( { runBeforeUnload: false } );
	frame = await openEditor( other, id );
	await expect( frame.locator( '[data-wob-id="x1"]' ) ).toHaveText( 'Before' );
	await other.getByRole( 'button', { name: 'Bring it back' } ).click();
	await expect( frame.locator( '[data-wob-id="x1"]' ) ).toHaveText( 'Almost lost' );
} );

test( 'every element can be added and opened in every tab', async ( { page } ) => {
	const { id } = await run( page, 'document-create', { title: 'All of them' } );
	const frame = await openEditor( page, id );
	const add = page.getByRole( 'complementary', { name: 'Add' } );
	const closed = add.locator( 'details:not([open]) > summary' );
	while ( await closed.count() ) {
		await closed.first().click();
	}
	const names = await add.locator( '.wob-tiles button' ).allInnerTexts();
	expect( names.length ).toBeGreaterThan( 25 );
	for ( const name of names ) {
		await page.keyboard.press( 'Escape' );
		await add.getByRole( 'button', { name, exact: true } ).first().click();
		for ( const tab of [ 'Content', 'Design', 'Advanced' ] ) {
			await page.getByRole( 'tab', { name: tab } ).click();
		}
		await expect( page.getByText( 'The editor stopped' ) ).toHaveCount( 0 );
	}
	await expect.poll( () => frame.locator( '[data-wob-root] > *' ).count() ).toBeGreaterThanOrEqual( names.length );
	await expect( frame.locator( '.wob-failed' ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Publish' } ).click();
	await expect( page.getByText( 'Saved. It is already on the site.' ) ).toBeVisible();
	const answer = await page.goto( `/?page_id=${ id }` );
	expect( answer?.status() ).toBe( 200 );
	if ( SHOTS ) {
		await page.screenshot( { path: `${ SHOTS }/all.png`, fullPage: true } );
	}
} );

test( 'the library adds a ready-made section', async ( { page } ) => {
	const made = await run( page, 'document-create', { title: 'From the library' } );
	const frame = await openEditor( page, made.id );
	await page.getByRole( 'tab', { name: 'Ready-made' } ).click();
	await expect( page.getByRole( 'button', { name: 'Header', exact: true } ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Prices', exact: true } ).click();
	await expect( frame.getByRole( 'heading', { name: 'Clear prices' } ) ).toBeVisible();
	await expect( frame.getByText( 'Choose Business' ) ).toBeVisible();
	await run( page, 'content-trash', { id: made.id } );
} );
