import { expect, test } from '@playwright/test';
import { run } from './helpers';

// Needs WooCommerce: npm run test:shop
test.skip( 'test:shop' !== process.env.npm_lifecycle_event && ! process.env.WOB_SHOP, 'This one needs WooCommerce.' );
test.setTimeout( 300_000 );

const SHOTS = process.env.WOB_SHOTS;
const node = ( type: string, attrs: object = {}, children: object[] = [] ) => ( { type: `wob/${ type }`, attrs, children } );
const part = ( name: string ) => node( 'product', { part: name } );
const stack = ( css: object, children: object[], tag = 'div' ) => node( 'container', { tag, styles: { base: { default: css }, mobile: { default: { 'grid-template-columns': '1fr' } } } }, children );

test( 'a shop made with the builder sells from start to finish', async ( { page, browser, baseURL } ) => {
	const name = `Test mug ${ Math.random().toString( 36 ).slice( 2, 7 ) }`;
	const { product } = await run( page, 'product-save', { name, status: 'publish', regular_price: '18', sale_price: '12.50', short_description: 'Holds a lot of coffee.', manage_stock: true, stock_quantity: 5 } );

	// The design of a product, of the shop, and the three pages.
	const box = { width: '100%', 'max-width': 'var(--wob-content-width)', margin: '0 auto', padding: 'var(--wob-space-m)' };
	const made: number[] = [ product.id ];
	made.push( ( await run( page, 'document-create', {
		type: 'wob_template', title: 'Product', status: 'publish', settings: { template: { kind: 'content', include: [ 'singular:product' ] } },
		nodes: [ stack( box, [
			node( 'shop', { part: 'notices' } ),
			node( 'shop', { part: 'cart-link' } ),
			stack( { display: 'grid', 'grid-template-columns': '1fr 1fr', gap: 'var(--wob-space-l)' }, [ part( 'gallery' ), stack( { gap: 'var(--wob-space-s)' }, [ part( 'title' ), part( 'price' ), part( 'excerpt' ), part( 'add' ), part( 'meta' ) ] ) ] ),
			part( 'tabs' ),
			part( 'related' ),
		], 'section' ) ],
	} ) ).id );
	made.push( ( await run( page, 'document-create', {
		type: 'wob_template', title: 'Shop', status: 'publish', settings: { template: { kind: 'content', include: [ 'archive:product' ] } },
		nodes: [ stack( box, [ node( 'listing', { query: { source: 'current' }, pages: 'numbers' }, [ stack( {}, [ node( 'heading', { level: 3, dynamic: { text: { source: 'post.title' }, link: { source: 'post.url' } } } ), part( 'price' ), part( 'add' ) ], 'article' ) ] ) ] ) ],
	} ) ).id );
	for ( const slug of [ 'cart', 'checkout', 'my-account' ] ) {
		const [ { id } ] = await ( await page.request.get( `/?rest_route=/wp/v2/pages&slug=${ slug }` ) ).json();
		const { rev } = await run( page, 'document-get', { id, format: 'outline' }, true );
		await run( page, 'document-save', { id, rev, nodes: [ stack( box, [ node( 'shop', { part: slug === 'my-account' ? 'account' : slug } ) ] ) ] } );
	}

	// A visitor buys.
	const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	const visitor = await context.newPage();
	const errors: string[] = [];
	visitor.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const shot = async ( id: string ) => SHOTS && ( await visitor.waitForTimeout( 1000 ), visitor ).screenshot( { path: `${ SHOTS }/shop-${ id }.png`, fullPage: true } );

	await visitor.goto( '/shop/' );
	const card = visitor.getByRole( 'article' ).filter( { hasText: name } );
	await expect( card ).toContainText( '12.50' );
	await shot( 'list' );
	await card.getByRole( 'link', { name, exact: true } ).click();
	await expect( visitor.getByRole( 'heading', { level: 1, name } ) ).toBeVisible();
	await expect( visitor.getByText( '5 in stock' ) ).toBeVisible();
	await expect( visitor.locator( '.woocommerce-product-gallery' ) ).toHaveCSS( 'opacity', '1' );
	await visitor.getByRole( 'spinbutton', { name: /quantity/i } ).fill( '2' );
	await visitor.getByRole( 'button', { name: 'Add to cart', exact: true } ).click();
	await expect( visitor.getByText( /added to your cart/ ) ).toBeVisible();
	await expect( visitor.locator( '.wob-cart-count' ) ).toHaveText( '2' );
	await shot( 'product' );

	// A product with sizes: the price changes with the choice.
	await visitor.goto( await page.request.get( '/?rest_route=/wp/v2/product&search=Test shirt' ).then( ( answer ) => answer.json() ).then( ( [ first ] ) => first.link ) );
	await visitor.getByRole( 'combobox', { name: 'Size' } ).selectOption( 'Large' );
	await expect( visitor.locator( '.woocommerce-variation-price' ) ).toContainText( '25.00' );
	await visitor.getByRole( 'button', { name: 'Add to cart', exact: true } ).click();
	await expect( visitor.locator( '.wob-cart-count' ) ).toHaveText( '3' );

	await visitor.locator( '.wob-cart-link' ).click();
	await expect( visitor.locator( '.order-total' ) ).toContainText( '50.00' );
	await shot( 'cart' );
	await visitor.getByRole( 'link', { name: 'Proceed to checkout' } ).click();
	for ( const [ field, value ] of Object.entries( { first_name: 'Ada', last_name: 'Test', address_1: 'Main street 1', city: 'San Francisco', postcode: '94103', phone: '5550100', email: 'buyer@example.org' } ) ) {
		await visitor.locator( `#billing_${ field }` ).fill( value );
	}
	await visitor.locator( '.blockUI' ).first().waitFor( { state: 'detached' } ).catch( () => {} );
	await shot( 'checkout' );
	await visitor.getByRole( 'button', { name: 'Place order' } ).click();
	await visitor.waitForURL( /order-received/ );
	await expect( visitor.getByText( 'Your order has been received' ) ).toBeVisible();
	await expect( visitor.getByRole( 'main' ) ).toContainText( '50.00' );
	await shot( 'received' );
	expect( errors ).toEqual( [] );

	// The stock went down.
	const { products } = await run( page, 'product-list', { search: name }, true );
	expect( products[ 0 ].stock ).toBe( 3 );
	await context.close();

	for ( const id of made ) {
		await run( page, 'content-trash', { id } );
	}
} );
