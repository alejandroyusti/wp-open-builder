// Everything that the editor knows. The panels read it and the canvas follows it.
import { useSyncExternalStore } from 'react';
import { ApiError, run } from './api';
import { t } from './i18n';
import { accepts, childrenOf, contains, find, fresh, index, insert, move, remove, topOnly, update } from './tree';
import type { Attrs, Collection, Definition, Device, Document, Fields, Node, Rules, Sample, SharedClass, State, Styles, Variable } from './types';

export const data = window.wobData;
export const elements = new Map< string, Definition >( data.elements.map( ( element ) => [ element.name, element ] ) );
export const full = data.mode === 'full';

/** What can be undone. */
type Snapshot = { nodes: Node[]; settings: Attrs; fields: Fields; classes: SharedClass[]; variables: Collection[] };
export type Notice = { text: string; kind: 'info' | 'error'; action?: { label: string; run: () => void } };
type Editor = Snapshot & {
	selected: string[];
	hovered: string;
	device: Device;
	state: State;
	part: string;
	/** Shared class that receives the styles, or empty for this element only. */
	target: string;
	past: Snapshot[];
	future: Snapshot[];
	saved: Snapshot;
	saving: boolean;
	notice: Notice | null;
	conflict: { by: string; rev: string } | null;
	left: '' | 'add' | 'layers' | 'design' | 'page' | 'history';
	tab: 'content' | 'design' | 'advanced';
	dialog: '' | 'commands' | 'keys' | 'save-library';
	scope: { rules: Rules; class: string } | null;
};

const fieldsOf = ( { title, slug, excerpt, status, date, thumbnail }: Document ): Fields => ( { title, slug, excerpt, status, date, thumbnail } );
const start: Snapshot = {
	nodes: data.document.nodes,
	settings: Array.isArray( data.document.settings ) ? {} : data.document.settings,
	fields: fieldsOf( data.document ),
	classes: data.design.classes,
	variables: data.design.variables,
};

let state: Editor = {
	...start,
	selected: [],
	hovered: '',
	device: 'base',
	state: 'default',
	part: '',
	target: '',
	past: [],
	future: [],
	saved: start,
	saving: false,
	notice: null,
	conflict: null,
	left: start.nodes.length ? '' : 'add',
	tab: 'content',
	dialog: '',
	scope: null,
};
// They change when saving, and going back must not bring the old ones.
let rev = data.document.rev;
export let url = data.document.url;
const revs = new Map< object | string, string | undefined >( [
	...data.design.classes.map( ( item ) => [ `class:${ item.id }`, item.rev ] as const ),
	...data.design.variables.map( ( item ) => [ `variables:${ item.id }`, item.rev ] as const ),
] );

const listeners = new Set< () => void >();
export const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => void listeners.delete( listener );
};
export const get = () => state;
export function set( change: Partial< Editor > ) {
	state = { ...state, ...change };
	listeners.forEach( ( listener ) => listener() );
}
/** Reads a part of the state in a component. The part must keep its identity when nothing changes. */
export const use = < T, >( select: ( state: Editor ) => T ): T => useSyncExternalStore( subscribe, () => select( state ) );

const KEYS = [ 'nodes', 'settings', 'fields', 'classes', 'variables' ] as const;
const snapshot = (): Snapshot => ( { nodes: state.nodes, settings: state.settings, fields: state.fields, classes: state.classes, variables: state.variables } );
export const isDirty = ( { saved, ...now }: Editor = state ) => KEYS.some( ( key ) => now[ key ] !== saved[ key ] );

let last = { key: '', at: 0 };
/** Changes something that can be undone. Quick changes with the same key count as one. */
export function change( what: Partial< Snapshot >, key = '', more: Partial< Editor > = {} ) {
	if ( ( Object.keys( what ) as ( keyof Snapshot )[] ).every( ( name ) => what[ name ] === state[ name ] ) ) {
		return set( more );
	}
	const now = Date.now();
	const same = key && key === last.key && now - last.at < 1200 && state.past.length;
	last = { key, at: now };
	set( { ...what, ...more, past: same ? state.past : [ ...state.past.slice( -199 ), snapshot() ], future: [] } );
	keepCopy();
}

const alive = ( nodes: Node[] ) => state.selected.filter( ( id ) => index( nodes ).has( id ) );
export function undo() {
	const back = state.past.at( -1 );
	if ( back ) {
		last.key = '';
		set( { ...back, past: state.past.slice( 0, -1 ), future: [ snapshot(), ...state.future ], selected: alive( back.nodes ) } );
		keepCopy();
	}
}
export function redo() {
	const [ next, ...future ] = state.future;
	if ( next ) {
		last.key = '';
		set( { ...next, past: [ ...state.past, snapshot() ], future, selected: alive( next.nodes ) } );
		keepCopy();
	}
}

/* Selection */

export const definition = ( node?: Node ) => ( node ? elements.get( node.type ) : undefined );
export const selectedNode = ( { nodes, selected }: Editor ) => ( selected.length === 1 ? find( nodes, selected[ 0 ] ) : undefined );
export function select( ids: string[], more: Partial< Editor > = {} ) {
	const same = ids.length === state.selected.length && ids.every( ( id, i ) => id === state.selected[ i ] );
	set( same ? more : { selected: ids, part: '', state: 'default', target: '', ...more } );
}
export function name( node: Node ): string {
	if ( node.attrs.label ) {
		return node.attrs.label;
	}
	if ( node.type === 'foreign' ) {
		return node.attrs.name ? t( 'Block: %s', node.attrs.name.replace( 'core/', '' ) ) : t( 'Classic content' );
	}
	return definition( node )?.title ?? node.type;
}

/* Elements */

export const setAttrs = ( id: string, attrs: Attrs, key = Object.keys( attrs ).join() ) =>
	change(
		{
			nodes: update( state.nodes, id, ( node ) => {
				const next = { ...node.attrs, ...attrs };
				Object.keys( attrs ).forEach( ( attr ) => attrs[ attr ] === undefined && delete next[ attr ] );
				return { ...node, attrs: next };
			} ),
		},
		`${ id }:${ key }`
	);

/** Where something new goes, from what is selected now. */
export function place( type: string ): { parent: string; position: number } | null {
	const map = index( state.nodes );
	const at = map.get( state.selected.at( -1 ) ?? '' );
	if ( at && accepts( elements, at.node.type, type ) ) {
		return { parent: at.node.id, position: at.node.children.length };
	}
	for ( let item = at; item; item = map.get( item.parent ) ) {
		if ( accepts( elements, map.get( item.parent )?.node.type ?? '', type ) ) {
			return { parent: item.parent, position: item.position + 1 };
		}
	}
	return accepts( elements, '', type ) ? { parent: '', position: state.nodes.length } : null;
}

export function add( samples: Sample[], where?: { parent: string; position: number } | null ) {
	const spot = where ?? ( samples[ 0 ] && place( samples[ 0 ].type ) );
	if ( ! full || ! spot || ! samples.length ) {
		if ( full ) {
			set( { notice: { kind: 'error', text: t( 'That does not fit here.' ) } } );
		}
		return;
	}
	const nodes = fresh( samples );
	change( { nodes: insert( state.nodes, spot.parent, spot.position, nodes ) }, '', { selected: nodes.map( ( node ) => node.id ), part: '', target: '', state: 'default', tab: 'content' } );
}

/** The starting design of an element, or of one of its variants. */
export function sample( type: string, variant?: { attrs?: Attrs; children?: Sample[] } ): Sample {
	const element = elements.get( type )!;
	return { type, attrs: { ...element.template, ...variant?.attrs }, children: ( variant?.children ?? element.children ).map( complete ) };
}
const complete = ( child: Sample ): Sample => {
	const element = elements.get( child.type );
	return { ...child, attrs: { ...child.attrs }, children: ( child.children ?? element?.children ?? [] ).map( complete ) };
};

export function removeSelected( ids = state.selected ) {
	if ( ! full || ! ids.length ) {
		return;
	}
	const map = index( state.nodes );
	const first = map.get( topOnly( state.nodes, ids )[ 0 ] );
	const nodes = topOnly( state.nodes, ids ).reduce( remove, state.nodes );
	// The next one stays selected, so the keyboard does not lose its place.
	const near = first && ( childrenOf( nodes, first.parent )[ first.position ] ?? childrenOf( nodes, first.parent ).at( -1 ) );
	change( { nodes }, '', { selected: near ? [ near.id ] : first?.parent ? [ first.parent ] : [], part: '', target: '' } );
}

export function duplicate( ids = state.selected ) {
	if ( ! full || ! ids.length ) {
		return;
	}
	let nodes = state.nodes;
	const selected: string[] = [];
	for ( const id of topOnly( nodes, ids ) ) {
		const { node, parent, position } = index( nodes ).get( id )!;
		const [ copy ] = fresh( [ node ] );
		nodes = insert( nodes, parent, position + 1, [ copy ] );
		selected.push( copy.id );
	}
	change( { nodes }, '', { selected } );
}

/** Whether the elements can go inside a parent. */
export function canMove( ids: string[], parent: string ): boolean {
	const type = parent ? find( state.nodes, parent )?.type ?? '' : '';
	return full && ids.every( ( id ) => ! contains( state.nodes, id, parent ) && accepts( elements, type, find( state.nodes, id )?.type ?? '' ) );
}
export function moveTo( ids: string[], parent: string, position: number ) {
	if ( canMove( ids, parent ) ) {
		change( { nodes: move( state.nodes, ids, parent, position ) }, '', { selected: topOnly( state.nodes, ids ) } );
	}
}
/** Moves with the keyboard: among its siblings, out of its box or into the previous one. */
export function nudge( where: 'up' | 'down' | 'out' | 'in' ) {
	const map = index( state.nodes );
	const item = map.get( state.selected[ 0 ] );
	if ( ! item || state.selected.length > 1 ) {
		return;
	}
	const { node, parent, position } = item;
	const siblings = childrenOf( state.nodes, parent );
	if ( where === 'up' && position ) {
		moveTo( [ node.id ], parent, position - 1 );
	} else if ( where === 'down' && position < siblings.length - 1 ) {
		moveTo( [ node.id ], parent, position + 2 );
	} else if ( where === 'out' && parent ) {
		moveTo( [ node.id ], map.get( parent )!.parent, map.get( parent )!.position + 1 );
	} else if ( where === 'in' && position ) {
		moveTo( [ node.id ], siblings[ position - 1 ].id, siblings[ position - 1 ].children.length );
	}
}

/** Puts the selected elements inside a new box. */
export function wrap() {
	const ids = topOnly( state.nodes, state.selected );
	const at = index( state.nodes ).get( ids[ 0 ] );
	const parentType = at?.parent ? find( state.nodes, at.parent )!.type : '';
	if ( ! full || ! at || ! accepts( elements, parentType, 'wob/container' ) || ids.some( ( id ) => ! accepts( elements, 'wob/container', find( state.nodes, id )!.type ) ) ) {
		return;
	}
	const [ box ] = fresh( [ { type: 'wob/container' } ] );
	change( { nodes: move( insert( state.nodes, at.parent, at.position, [ box ] ), ids, box.id, 0 ) }, '', { selected: [ box.id ] } );
}

/* Styles */

const setIn = ( styles: Styles, device: Device, name: State, rules: Rules ): Styles => {
	const next = { ...styles[ device ]?.[ name ], ...rules };
	Object.keys( next ).forEach( ( property ) => next[ property ] === '' && delete next[ property ] );
	const states = { ...styles[ device ], [ name ]: next };
	if ( ! Object.keys( next ).length ) {
		delete states[ name ];
	}
	const out = { ...styles, [ device ]: states };
	if ( ! Object.keys( states ).length ) {
		delete out[ device ];
	}
	return out;
};
const withRules = < T extends { styles?: Styles; parts?: Record< string, Styles > } >( holder: T, rules: Rules ): T =>
	state.part
		? { ...holder, parts: { ...holder.parts, [ state.part ]: setIn( holder.parts?.[ state.part ] ?? {}, state.device, state.state, rules ) } }
		: { ...holder, styles: setIn( holder.styles ?? {}, state.device, state.state, rules ) };

/** Changes styles of what is selected. An empty value takes the property away. */
export function style( rules: Rules, scope?: 'one' | 'all' ) {
	const chosen = state.selected.map( ( id ) => find( state.nodes, id )! ).filter( Boolean );
	const shared = state.target || ( chosen.length === 1 ? ( chosen[ 0 ].attrs.classes ?? [] ).at( -1 ) : '' );
	if ( ! scope && shared && ! state.target && ! asked.has( chosen[ 0 ].id ) && state.classes.some( ( item ) => item.id === shared ) ) {
		return set( { scope: { rules, class: shared } } );
	}
	const key = `style:${ state.selected }:${ state.target }:${ Object.keys( rules ) }`;
	if ( scope === 'all' || ( ! scope && state.target ) ) {
		return change( { classes: state.classes.map( ( item ) => ( item.id === shared ? withRules( item, rules ) : item ) ) }, key, { target: shared, scope: null } );
	}
	chosen.forEach( ( { id } ) => asked.add( id ) );
	change( { nodes: chosen.reduce( ( nodes, { id } ) => update( nodes, id, ( node ) => ( { ...node, attrs: withRules( node.attrs, rules ) } ) ), state.nodes ) }, key, { scope: null } );
}
/** Elements for which the person already answered "only this one". */
const asked = new Set< string >();

/** The value that applies now, and where it comes from. */
export function current( property: string, { nodes, selected, classes, target, device, state: name, part }: Editor = state ): { value: string; own: boolean; from: string } {
	const node = find( nodes, selected[ 0 ] );
	const pick = ( holder?: { styles?: Styles; parts?: Record< string, Styles > } ) => ( part ? holder?.parts?.[ part ] : holder?.styles ) ?? {};
	const mine = target ? classes.find( ( item ) => item.id === target ) : node?.attrs;
	const own = pick( mine )[ device ]?.[ name ]?.[ property ];
	if ( own !== undefined ) {
		return { value: own, own: true, from: '' };
	}
	const devices: Device[] = device === 'mobile' ? [ 'mobile', 'tablet', 'base' ] : device === 'tablet' ? [ 'tablet', 'base' ] : [ 'base' ];
	const states: State[] = name === 'default' ? [ 'default' ] : [ name, 'default' ];
	const holders: [ string, Parameters< typeof pick >[ 0 ] ][] = [ [ '', mine ] ];
	if ( ! target ) {
		[ ...( node?.attrs.classes ?? [] ) ].reverse().forEach( ( id: string ) => holders.push( [ id, classes.find( ( item ) => item.id === id ) ] ) );
	}
	for ( const [ from, holder ] of holders ) {
		for ( const one of states ) {
			for ( const at of devices ) {
				const value = pick( holder )[ at ]?.[ one ]?.[ property ];
				if ( value !== undefined ) {
					return { value, own: false, from: holder && from ? ( holder as SharedClass ).label : at };
				}
			}
		}
	}
	return { value: '', own: false, from: '' };
}

/* Copy and paste. What is copied also works in another tab of the same site. */

const CLIP = 'wob-clipboard';
export function copy( only: 'elements' | 'styles' = 'elements' ) {
	const chosen = topOnly( state.nodes, state.selected ).map( ( id ) => find( state.nodes, id )! );
	if ( ! chosen.length ) {
		return;
	}
	const { styles, parts, classes, css, animation, effects } = chosen[ 0 ].attrs;
	localStorage.setItem( CLIP, JSON.stringify( only === 'styles' ? { styles: { styles, parts, classes, css, animation, effects } } : { nodes: chosen } ) );
	set( { notice: { kind: 'info', text: only === 'styles' ? t( 'Styles copied.' ) : t( 'Copied.' ) } } );
}
export function paste( only: 'elements' | 'styles' = 'elements' ) {
	const clip = JSON.parse( localStorage.getItem( CLIP ) ?? '{}' );
	if ( only === 'elements' && clip.nodes ) {
		return add( clip.nodes );
	}
	const from = clip.styles ?? clip.nodes?.[ 0 ]?.attrs;
	if ( full && from ) {
		const { styles, parts, classes, css, animation, effects } = from;
		const next = JSON.parse( JSON.stringify( { styles, parts, classes, css, animation, effects } ) );
		change( {
			nodes: state.selected.reduce(
				( nodes, id ) =>
					update( nodes, id, ( node ) => {
						const rest = { ...node.attrs };
						[ 'styles', 'parts', 'classes', 'css', 'animation', 'effects' ].forEach( ( key ) => delete rest[ key ] );
						return { ...node, attrs: { ...rest, ...next } };
					} ),
				state.nodes
			),
		} );
	}
}

/* Shared design */

export const newClass = ( label: string, from: Node ) => {
	const id = `${ label.toLowerCase().normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ).slice( 0, 30 ) || 'class' }-${ from.id.slice( 0, 4 ) }`;
	const { styles, parts, css, ...rest } = from.attrs;
	change(
		{
			classes: [ ...state.classes, { id, label, styles: styles ?? {}, parts: parts ?? {}, ...( css ? { css } : {} ) } ],
			nodes: update( state.nodes, from.id, ( node ) => ( { ...node, attrs: { ...rest, classes: [ ...( rest.classes ?? [] ), id ] } } ) ),
		},
		'',
		{ target: id }
	);
};
export const setVariable = ( collection: string, item: Partial< Variable > & { id: string } ) =>
	change(
		{
			variables: state.variables.map( ( group ) =>
				group.id !== collection
					? group
					: { ...group, items: group.items.some( ( old ) => old.id === item.id ) ? group.items.map( ( old ) => ( old.id === item.id ? { ...old, ...item } : old ) ) : [ ...group.items, { label: item.id, value: '', ...item } ] }
			),
		},
		`variable:${ item.id }:${ Object.keys( item ) }`
	);

/* Save */

const DRAFT = `wob-draft-${ data.document.id }`;
let copying = 0;
function keepCopy() {
	clearTimeout( copying );
	copying = window.setTimeout( writeCopy, 400 );
}
export function writeCopy() {
	try {
		if ( isDirty() ) {
			localStorage.setItem( DRAFT, JSON.stringify( { rev, date: Date.now(), ...snapshot() } ) );
		}
	} catch {
		// The browser has no room. The server keeps its own copy.
	}
}
export function localCopy(): ( Snapshot & { rev: string; date: number } ) | null {
	try {
		const kept = JSON.parse( localStorage.getItem( DRAFT ) ?? 'null' );
		return kept && Array.isArray( kept.nodes ) && JSON.stringify( kept.nodes ) !== JSON.stringify( state.saved.nodes ) ? kept : null;
	} catch {
		return null;
	}
}
export const dropCopy = () => localStorage.removeItem( DRAFT );

let autosaved = state.nodes;
export async function autosave() {
	if ( state.saving || autosaved === state.nodes || state.saved.nodes === state.nodes ) {
		return;
	}
	const { nodes, settings } = state;
	autosaved = nodes;
	try {
		await run( 'document-autosave', { id: data.document.id, nodes, settings } );
	} catch {
		autosaved = state.saved.nodes;
	}
}

export async function save( status?: string, over?: string ): Promise< boolean > {
	if ( state.saving ) {
		return false;
	}
	if ( status && status !== state.fields.status ) {
		change( { fields: { ...state.fields, status } } );
	}
	const now = snapshot();
	const { saved } = state;
	set( { saving: true, notice: null, conflict: null } );
	try {
		for ( const item of now.classes ) {
			if ( ! saved.classes.includes( item ) ) {
				const { id, label, styles, parts, css } = item;
				const answer = await run( 'design-class-save', { id, label, styles: styles ?? {}, parts: parts ?? {}, css: css ?? '', ...( revs.get( `class:${ id }` ) ? { rev: revs.get( `class:${ id }` ) } : {} ) } );
				revs.set( `class:${ id }`, answer.class.rev );
			}
		}
		for ( const group of now.variables ) {
			const before = saved.variables.find( ( item ) => item.id === group.id );
			if ( before !== group ) {
				const answer = await run( 'design-variables-save', {
					collection: group.id,
					label: group.label,
					items: group.items.filter( ( item ) => ! before?.items.includes( item ) ),
					remove: before?.items.filter( ( old ) => ! group.items.some( ( item ) => item.id === old.id ) ).map( ( item ) => item.id ) ?? [],
					...( revs.get( `variables:${ group.id }` ) ? { rev: revs.get( `variables:${ group.id }` ) } : {} ),
				} );
				revs.set( `variables:${ group.id }`, answer.collection.rev );
			}
		}
		const fields = Object.fromEntries( Object.entries( now.fields ).filter( ( [ key, value ] ) => value !== saved.fields[ key as keyof Fields ] ) );
		const answer = await run( 'document-save', { id: data.document.id, rev: over ?? rev, nodes: now.nodes, ...( full ? { settings: now.settings } : {} ), ...fields } );
		rev = answer.rev;
		url = answer.url;
		// The site decides the last word on these: it can change a repeated address, for example.
		const clean = { ...now, fields: fieldsOf( answer ) };
		set( { saving: false, saved: clean, ...( state.fields === now.fields ? { fields: clean.fields } : {} ), notice: { kind: 'info', text: [ 'publish', 'private', 'future' ].includes( answer.status ) ? t( 'Saved. It is already on the site.' ) : t( 'Draft saved.' ) } } );
		if ( state.nodes === now.nodes ) {
			clearTimeout( copying );
			dropCopy();
		}
		return true;
	} catch ( error ) {
		writeCopy();
		if ( error instanceof ApiError && error.code === 'conflict' ) {
			set( { saving: false, conflict: { by: String( error.data.by ?? '' ), rev: String( error.data.rev ?? '' ) } } );
		} else {
			set( { saving: false, notice: { kind: 'error', text: ( error as Error ).message, action: { label: t( 'Try again' ), run: () => void save() } } } );
		}
		return false;
	}
}

/** Brings another version of the document, which can be undone. */
export async function load( revision?: number ) {
	const document: Document = await run( 'document-get', { id: data.document.id, ...( revision ? { revision } : {} ) } );
	if ( ! revision ) {
		rev = document.rev;
	}
	const next = { nodes: document.nodes, settings: Array.isArray( document.settings ) ? {} : document.settings };
	change( revision ? next : { ...next, fields: fieldsOf( document ) }, '', { selected: [], conflict: null } );
	if ( ! revision ) {
		set( { saved: snapshot() } );
	}
}

/** Reads the shared design again, after an operation that changes it in the server. */
export async function refreshDesign() {
	const design = await run( 'design-get' );
	design.variables.forEach( ( item: Collection ) => revs.set( `variables:${ item.id }`, item.rev ) );
	design.classes.forEach( ( item: SharedClass ) => revs.set( `class:${ item.id }`, item.rev ) );
	set( { variables: design.variables, classes: design.classes, saved: { ...state.saved, variables: design.variables, classes: design.classes } } );
}
