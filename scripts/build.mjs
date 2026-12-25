// Makes dist/: the editor, the dashboard screens and the icons. Run with: npm run build
import { build, context } from 'esbuild';
import { copyFileSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import './texts.mjs';

mkdirSync( 'dist', { recursive: true } );

const escape = ( text ) => String( text ).replaceAll( '&', '&amp;' ).replaceAll( '"', '&quot;' );
const read = ( file ) => JSON.parse( readFileSync( `node_modules/lucide-static/${ file }`, 'utf8' ) );
const tags = read( 'tags.json' );
const icons = {};
for ( const [ name, nodes ] of Object.entries( read( 'icon-nodes.json' ) ) ) {
	icons[ name ] = nodes.map( ( [ tag, attrs ] ) => `<${ tag }${ Object.entries( attrs ).filter( ( [ key ] ) => key !== 'key' ).map( ( [ key, value ] ) => ` ${ key }="${ escape( value ) }"` ).join( '' ) }/>` ).join( '' );
}
const php = Object.entries( icons ).map( ( [ name, svg ] ) => `'${ name }'=>'${ svg.replaceAll( "'", "\\'" ) }',` ).join( '\n' );
writeFileSync( 'dist/icons.php', `<?php\n// Lucide icons, ISC license. See dist/icons-LICENSE.txt.\nreturn array(\n${ php }\n);\n` );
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
