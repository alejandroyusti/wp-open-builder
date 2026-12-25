import type { Definition, Node, Sample } from './types';

export type Item = { node: Node; parent: string; position: number; depth: number };
export type Index = Map< string, Item >;

const cache = new WeakMap< Node[], Index >();

/** Every node by id, in reading order. */
export function index( nodes: Node[] ): Index {
	let map = cache.get( nodes );
	if ( ! map ) {
		map = new Map();
		const walk = ( list: Node[], parent: string, depth: number ) =>
			list.forEach( ( node, position ) => {
				map!.set( node.id, { node, parent, position, depth } );
				walk( node.children, node.id, depth + 1 );
			} );
		walk( nodes, '', 0 );
		cache.set( nodes, map );
	}
	return map;
}

export const find = ( nodes: Node[], id: string ): Node | undefined => index( nodes ).get( id )?.node;

export const childrenOf = ( nodes: Node[], id: string ): Node[] => ( id ? find( nodes, id )?.children ?? [] : nodes );

/** Whether "inside" is the element itself or is somewhere inside it. */
export function contains( nodes: Node[], id: string, inside: string ): boolean {
	const map = index( nodes );
	for ( let at = inside; at; at = map.get( at )?.parent ?? '' ) {
		if ( at === id ) {
			return true;
		}
	}
	return false;
}

/** Copies only the branch that changes, so everything else keeps its identity. */
export function update( nodes: Node[], id: string, change: ( node: Node ) => Node ): Node[] {
	let changed = false;
	const out = nodes.map( ( node ) => {
		if ( changed ) {
			return node;
		}
		if ( node.id === id ) {
			changed = true;
			return change( node );
		}
		const children = update( node.children, id, change );
		if ( children !== node.children ) {
			changed = true;
			return { ...node, children };
		}
		return node;
	} );
	return changed ? out : nodes;
}

const updateChildren = ( nodes: Node[], parent: string, change: ( list: Node[] ) => Node[] ): Node[] =>
	parent ? update( nodes, parent, ( node ) => ( { ...node, children: change( node.children ) } ) ) : change( nodes );

export const insert = ( nodes: Node[], parent: string, position: number, added: Node[] ): Node[] =>
	updateChildren( nodes, parent, ( list ) => [ ...list.slice( 0, position ), ...added, ...list.slice( position ) ] );

export const remove = ( nodes: Node[], id: string ): Node[] =>
	updateChildren( nodes, index( nodes ).get( id )?.parent ?? '', ( list ) => list.filter( ( node ) => node.id !== id ) );

export function move( nodes: Node[], ids: string[], parent: string, position: number ): Node[] {
	const moving = topOnly( nodes, ids );
	const siblings = childrenOf( nodes, parent );
	const before = siblings.slice( 0, position ).filter( ( node ) => moving.includes( node.id ) ).length;
	const list = moving.map( ( id ) => find( nodes, id )! );
	return insert( moving.reduce( remove, nodes ), parent, position - before, list );
}

/** Leaves out the elements that are inside another chosen one. In reading order. */
export function topOnly( nodes: Node[], ids: string[] ): string[] {
	const map = index( nodes );
	return [ ...map.keys() ].filter( ( id ) => ids.includes( id ) && ! ids.some( ( other ) => other !== id && contains( nodes, other, id ) ) );
}

export function newId(): string {
	const bytes = crypto.getRandomValues( new Uint32Array( 2 ) );
	return String.fromCharCode( 97 + ( bytes[ 0 ] % 26 ) ) + ( bytes[ 1 ] + ( bytes[ 0 ] % 1000 ) * 2 ** 32 ).toString( 36 ).slice( -6 );
}

/** Turns samples, or copies, into nodes with ids of their own. References between them follow the copy. */
export function fresh( samples: Sample[] ): Node[] {
	const ids: Record< string, string > = {};
	const build = ( sample: Sample ): Node => {
		const id = newId();
		if ( sample.id ) {
			ids[ sample.id ] = id;
		}
		return { type: sample.type, id, attrs: structuredClone( sample.attrs ?? {} ), children: ( sample.children ?? [] ).map( build ) };
	};
	const nodes = samples.map( build );
	for ( const { node } of index( nodes ).values() ) {
		if ( ids[ node.attrs.listing ] ) {
			node.attrs.listing = ids[ node.attrs.listing ];
		}
		for ( const interaction of node.attrs.interactions ?? [] ) {
			interaction.target = ids[ interaction.target ] ?? interaction.target;
		}
	}
	return nodes;
}

/** Whether a parent accepts a child. The document itself is the empty type. */
export function accepts( elements: Map< string, Definition >, parent: string, child: string ): boolean {
	const own = elements.get( child );
	if ( ! parent ) {
		return ! own?.parent;
	}
	const box = elements.get( parent );
	if ( ! box?.container || ( box.accepts && ! box.accepts.includes( child ) ) ) {
		return false;
	}
	return ! own?.parent || own.parent.includes( parent );
}
