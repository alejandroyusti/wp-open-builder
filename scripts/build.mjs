// Makes dist/: the editor, the dashboard screens and the icons. Run with: npm run build
import { build, context } from 'esbuild';
import { copyFileSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import * as brands from 'simple-icons';
import './texts.mjs';

mkdirSync( 'dist', { recursive: true } );

const escape = ( text ) => String( text ).replaceAll( '&', '&amp;' ).replaceAll( '"', '&quot;' );
const read = ( file ) => JSON.parse( readFileSync( `node_modules/lucide-static/${ file }`, 'utf8' ) );
const tags = read( 'tags.json' );
const icons = {};
for ( const [ name, nodes ] of Object.entries( read( 'icon-nodes.json' ) ) ) {
	icons[ name ] = nodes.map( ( [ tag, attrs ] ) => `<${ tag }${ Object.entries( attrs ).filter( ( [ key ] ) => key !== 'key' ).map( ( [ key, value ] ) => ` ${ key }="${ escape( value ) }"` ).join( '' ) }/>` ).join( '' );
}
// Lucide has no logos. These come from Simple Icons, filled instead of drawn with lines. LinkedIn is the drawing that Simple Icons published until version 13.
const linkedin = 'M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z';
const social = 'facebook instagram x youtube linkedin tiktok whatsapp telegram pinterest threads bluesky mastodon messenger discord spotify applemusic soundcloud twitch vimeo snapchat reddit github dribbble behance medium substack patreon wechat line signal tumblr flickr figma google googlemaps googleplay appstore apple android tripadvisor airbnb trustpilot etsy yelp vk xing wordpress visa mastercard paypal stripe';
for ( const name of social.split( ' ' ) ) {
	const path = 'linkedin' === name ? linkedin : brands[ 'si' + name[ 0 ].toUpperCase() + name.slice( 1 ) ].path;
	icons[ `brand-${ name }` ] = `<path fill="currentColor" stroke="none" d="${ path }"/>`;
	tags[ `brand-${ name }` ] = [ 'logo', 'social', name ];
}
const php = Object.entries( icons ).map( ( [ name, svg ] ) => `'${ name }'=>'${ svg.replaceAll( "'", "\\'" ) }',` ).join( '\n' );
writeFileSync( 'dist/icons.php', `<?php\n// Lucide icons, ISC license: see dist/icons-LICENSE.txt. Those that start with brand- are Simple Icons, CC0. The logos belong to their owners.\nreturn array(\n${ php }\n);\n` );
writeFileSync( 'dist/icons.json', JSON.stringify( Object.fromEntries( Object.entries( icons ).map( ( [ name, svg ] ) => [ name, [ svg, ( tags[ name ] ?? [] ).join( ' ' ) ] ] ) ) ) );
// Lucide renames icons now and then: better to fail here than to show an empty button.
const used = readdirSync( 'editor/src' ).flatMap( ( file ) => [ ...readFileSync( `editor/src/${ file }`, 'utf8' ).matchAll( /(?:icon="|icon: '|icon=\{ [^}]*?'|Icon name="|button\( ')([a-z0-9-]+)/g ) ].map( ( found ) => found[ 1 ] ) );
for ( const name of readdirSync( 'elements' ) ) {
	const { icon, variants = [] } = JSON.parse( readFileSync( `elements/${ name }/block.json`, 'utf8' ) ).wob;
	used.push( icon, ...variants.map( ( variant ) => variant.icon ) );
}
const missing = used.filter( ( name ) => name && ! icons[ name ] );
if ( missing.length ) {
	throw new Error( `These icons do not exist: ${ [ ...new Set( missing ) ].join( ', ' ) }` );
}
copyFileSync( 'node_modules/lucide-static/LICENSE', 'dist/icons-LICENSE.txt' );

const options = {
	entryPoints: { editor: 'editor/src/main.tsx', admin: 'editor/src/admin.tsx' },
	outdir: 'dist',
	bundle: true,
	minify: ! process.argv.includes( '--watch' ),
	sourcemap: process.argv.includes( '--watch' ) ? 'inline' : false,
	target: 'es2022',
	jsx: 'automatic',
	legalComments: 'linked',
	define: { 'process.env.NODE_ENV': process.argv.includes( '--watch' ) ? '"development"' : '"production"' },
	logLevel: 'info',
};
if ( process.argv.includes( '--watch' ) ) {
	await ( await context( options ) ).watch();
} else {
	await build( options );
}
