// Collects the texts of the editor and of the elements so that WordPress can translate them.
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';

const php = ( text ) => `'${ text.replaceAll( '\\', '\\\\' ).replaceAll( "'", "\\'" ) }'`;
const call = ( text ) => ( /%(\d\$)?[sd]/.test( text ) ? `/* translators: ${ text.replaceAll( '*/', '' ) } */ __( ${ php( text ) }, 'wp-open-builder' )` : `__( ${ php( text ) }, 'wp-open-builder' )` );
const HEAD = ( about ) => `<?php\n/**\n * ${ about } Written by "npm run build": do not edit.\n *\n * @package WPOpenBuilder\n */\n\n// phpcs:disable\n`;

const editor = new Set();
for ( const file of readdirSync( 'editor/src' ).filter( ( name ) => /\.tsx?$/.test( name ) ) ) {
	for ( const [ , quote, text ] of readFileSync( `editor/src/${ file }`, 'utf8' ).matchAll( /\bt\(\s*(['"])((?:\\.|(?!\1).)*)\1/g ) ) {
		editor.add( text.replaceAll( `\\${ quote }`, quote ) );
	}
}
writeFileSync( 'languages/editor-texts.php', `${ HEAD( 'Texts of the editor and the dashboard screens.' ) }return array(\n${ [ ...editor ].sort().map( ( text ) => `\t${ php( text ) } => ${ call( text ) },` ).join( '\n' ) }\n);\n` );

const KEYS = [ 'title', 'label', 'description', 'text', 'button', 'success', 'empty', 'all', 'name', 'placeholder' ];
const elements = new Set();
const walk = ( value, key, sample ) => {
	if ( typeof value === 'string' ) {
		if ( ( [ 'title', 'label', 'description' ].includes( key ) || ( sample && KEYS.includes( key ) ) ) && /[a-z]/i.test( value ) && ! /^(wob|core)\//.test( value ) ) {
			elements.add( value );
		}
	} else if ( value && typeof value === 'object' ) {
		for ( const [ name, item ] of Object.entries( value ) ) {
			if ( key === 'options' && ! sample ) {
				elements.add( String( item ) );
			} else {
				walk( item, Array.isArray( value ) ? key : name, sample || [ 'template', 'attrs' ].includes( name ) );
			}
		}
	}
};
for ( const name of readdirSync( 'elements' ) ) {
	const { title, description, wob } = JSON.parse( readFileSync( `elements/${ name }/block.json`, 'utf8' ) );
	walk( { title, description, ...wob }, '', false );
}
for ( const name of readdirSync( 'library' ).filter( ( file ) => file.endsWith( '.html' ) ) ) {
	const html = readFileSync( `library/${ name }`, 'utf8' );
	const { title, group } = JSON.parse( html.match( /^<!--\s*(\{[\s\S]*?\})\s*-->/ )[ 1 ] );
	for ( const text of [ title, group, ...[ ...html.matchAll( /\{\{([\s\S]+?)\}\}/g ) ].map( ( found ) => found[ 1 ] ) ] ) {
		elements.add( text );
	}
}
writeFileSync( 'languages/element-texts.php', `${ HEAD( 'Texts of the elements and of the library. Nobody loads this file: it is only for the translation tools.' ) }return array(\n${ [ ...elements ].filter( Boolean ).sort().map( ( text ) => `\t${ call( text ) },` ).join( '\n' ) }\n);\n` );
console.log( `Texts: ${ editor.size } of the editor, ${ elements.size } of the elements` );
