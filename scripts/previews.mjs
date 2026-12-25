// Takes the picture of every design of the library. Needs the local site: npm run env, and one run of the browser tests.
import { readdirSync, writeFileSync } from 'node:fs';
import { chromium } from '@playwright/test';

const SITE = 'http://localhost:8893';
const only = process.argv.slice( 2 );
const names = readdirSync( 'library' ).filter( ( file ) => file.endsWith( '.html' ) ).map( ( file ) => file.slice( 0, -5 ) ).filter( ( name ) => ! only.length || only.includes( name ) );
const browser = await chromium.launch( { channel: 'chrome' } );
const context = await browser.newContext( { storageState: 'tests/browser/.session.json', viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' } );
const admin = await context.newPage();
await admin.goto( `${ SITE }/wp-admin/post-new.php?post_type=page` );

const run = ( name, input, get = false ) => admin.evaluate( async ( [ name, input, get ] ) => {
	const query = Object.entries( input ).map( ( [ key, value ] ) => `input[${ key }]=${ encodeURIComponent( value ) }` ).join( '&' );
	return window.wp.apiFetch( { path: `/wp-abilities/v1/abilities/wob/${ name }/run${ get ? `?${ query }` : '' }`, ...( get ? {} : { method: 'POST', data: { input } } ) } );
}, [ name, input, get ] );

const fill = ( nodes ) => nodes.map( ( node ) => ( { ...node, attrs: node.type === 'wob/image' && ! node.attrs.image?.url ? { ...node.attrs, dynamic: undefined, image: { url: `${ SITE }/wp-content/plugins/wp-open-builder/library/_photo.svg`, width: 800, height: 800, alt: '' } } : node.attrs, children: fill( node.children ) } ) );

for ( const name of names ) {
	const design = await run( 'library-get', { id: name }, true );
	const made = await run( 'document-create', { title: name, nodes: fill( design.nodes ), settings: { layout: 'canvas', hideTitle: true } } );
	const page = await context.newPage();
	await page.goto( `${ SITE }/?page_id=${ made.id }&preview=true` );
	await page.addStyleTag( { content: '#wpadminbar{display:none}html{margin:0!important}' } );
	const tall = await page.evaluate( () => document.querySelector( '.wob' )?.getBoundingClientRect().height ?? 800 );
	const png = await page.screenshot( { clip: { x: 0, y: 0, width: 1280, height: Math.min( Math.max( tall, 120 ), 1100 ) }, fullPage: true } );
	const webp = await page.evaluate( async ( data ) => {
		const image = new Image();
		image.src = `data:image/png;base64,${ data }`;
		await image.decode();
		const canvas = document.createElement( 'canvas' );
		canvas.width = 480;
		canvas.height = Math.round( ( image.height * 480 ) / image.width );
		const pen = canvas.getContext( '2d' );
		pen.imageSmoothingQuality = 'high';
		pen.drawImage( image, 0, 0, canvas.width, canvas.height );
		return canvas.toDataURL( 'image/webp', 0.8 ).split( ',' )[ 1 ];
	}, png.toString( 'base64' ) );
	writeFileSync( `library/${ name }.webp`, Buffer.from( webp, 'base64' ) );
	if ( process.env.WOB_SHOTS ) {
		writeFileSync( `${ process.env.WOB_SHOTS }/lib-${ name }.png`, png );
	}
	await page.close();
	await run( 'content-trash', { id: made.id } );
}
await browser.close();
console.log( `${ names.length } pictures` );
