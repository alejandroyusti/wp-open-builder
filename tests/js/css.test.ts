// The editor and PHP must write the same styles. Run with: npm run test:js
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';
import { compile } from '../../editor/src/css.ts';
import { accepts, contains, fresh, index, insert, move, remove } from '../../editor/src/tree.ts';
import type { Definition, Node } from '../../editor/src/types.ts';

const read = ( file: string ) => JSON.parse( readFileSync( new URL( `../../${ file }`, import.meta.url ), 'utf8' ) );
const elements = new Map< string, Definition >();
for ( const name of readdirSync( new URL( '../../elements', import.meta.url ) ) ) {
	const { name: type, wob } = read( `elements/${ name }/block.json` );
	elements.set( type, { ...wob, parts: wob.parts ?? {}, baseCss: '' } );
}
const entrances = { fade: 'opacity:0' };

for ( const { name, nodes, css } of read( 'tests/fixtures/styles.json' ) ) {
	test( name, () => assert.equal( compile( nodes, { elements, entrances, classes: [], points: { tablet: 1024, mobile: 767 } } ), css ) );
}

const box = ( id: string, ...children: Node[] ): Node => ( { type: 'wob/container', id, attrs: {}, children } );

test( 'moving never loses an element', () => {
	const tree = [ box( 'a', box( 'b' ), box( 'c' ), box( 'd' ) ), box( 'e' ) ];
	const ids = ( nodes: Node[] ) => [ ...index( nodes ).keys() ].join( '' );
	assert.equal( ids( move( tree, [ 'b' ], 'a', 3 ) ), 'acdbe' );
	assert.equal( ids( move( tree, [ 'd' ], 'a', 0 ) ), 'adbce' );
	assert.equal( ids( move( tree, [ 'c', 'b' ], '', 0 ) ), 'bcade' );
	assert.equal( ids( remove( tree, 'a' ) ), 'e' );
	assert.equal( ids( insert( tree, 'e', 0, [ box( 'f' ) ] ) ), 'abcdef' );
	assert.ok( contains( tree, 'a', 'd' ) && ! contains( tree, 'd', 'a' ) );
	assert.equal( insert( tree, 'e', 0, [ box( 'f' ) ] )[ 0 ], tree[ 0 ], 'What does not change keeps its identity' );
} );

test( 'a copy points to its own parts', () => {
	const [ copy ] = fresh( [ { type: 'wob/container', id: 'x', children: [ { type: 'wob/listing', id: 'list' }, { type: 'wob/filter', id: 'f', attrs: { listing: 'list' } } ] } ] );
	assert.equal( copy.children[ 1 ].attrs.listing, copy.children[ 0 ].id );
	assert.notEqual( copy.children[ 0 ].id, 'list' );
} );

test( 'only some elements fit inside others', () => {
	assert.ok( accepts( elements, 'wob/tabs', 'wob/tab' ) );
	assert.ok( ! accepts( elements, 'wob/tabs', 'wob/heading' ) );
	assert.ok( ! accepts( elements, '', 'wob/tab' ) );
	assert.ok( ! accepts( elements, 'wob/heading', 'wob/text' ) );
} );
